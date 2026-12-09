<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Court;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class BookingController extends Controller
{
    /**
     * POST /api/bookings
     * Customer membuat booking. user_id selalu diambil dari JWT.
     * payment_proof bersifat opsional (bisa juga diunggah belakangan).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'court_id'      => ['required', 'integer', 'exists:courts,id'],
            'booking_date'  => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time'    => ['required', 'date_format:H:i'],
            'duration'      => ['required', 'integer', 'min:1', 'max:8'],
            'payment_proof' => PaymentProofController::rules(false),
        ], array_merge([
            'court_id.required'         => 'Lapangan wajib dipilih.',
            'court_id.exists'           => 'Lapangan tidak ditemukan.',
            'booking_date.required'     => 'Tanggal booking wajib diisi.',
            'booking_date.date_format'  => 'Format tanggal harus YYYY-MM-DD.',
            'booking_date.after_or_equal' => 'Tanggal booking tidak boleh di masa lalu.',
            'start_time.required'       => 'Jam mulai wajib diisi.',
            'start_time.date_format'    => 'Format jam mulai harus HH:MM.',
            'duration.required'         => 'Durasi wajib diisi.',
            'duration.integer'          => 'Durasi harus berupa angka bulat.',
            'duration.min'              => 'Durasi minimal 1 jam.',
            'duration.max'              => 'Durasi maksimal 8 jam.',
        ], PaymentProofController::messages()));

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $courtId  = (int) $request->input('court_id');
        $tanggal  = (string) $request->input('booking_date');
        $jamMulai = (string) $request->input('start_time');
        $durasi   = (int) $request->input('duration');

        // Booking tidak boleh melewati tengah malam.
        if (Booking::menitDariJam($jamMulai) + ($durasi * 60) > 24 * 60) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => ['duration' => ['Booking tidak boleh melewati pukul 24:00.']],
            ], 422);
        }

        $newProofPath = null;

        try {
            $booking = DB::transaction(function () use ($request, $courtId, $tanggal, $jamMulai, $durasi, &$newProofPath) {
                // Kunci baris lapangan agar dua request bersamaan tidak lolos cek bentrok.
                $court = Court::whereKey($courtId)->lockForUpdate()->firstOrFail();

                if (Booking::adaBentrok($courtId, $tanggal, $jamMulai, $durasi)) {
                    return null;
                }

                if ($request->hasFile('payment_proof')) {
                    $newProofPath = PaymentProofController::simpanFile($request->file('payment_proof'));
                }

                return Booking::create([
                    'user_id'       => (int) auth('api')->id(),
                    'court_id'      => $court->id,
                    'booking_date'  => $tanggal,
                    'start_time'    => $jamMulai . ':00',
                    'duration'      => $durasi,
                    'total_price'   => $court->price_per_hour * $durasi,
                    'status'        => 'pending',
                    'payment_proof' => $newProofPath,
                ]);
            });
        } catch (Throwable $e) {
            // Transaksi sudah di-rollback; buang file yatim bila sempat tersimpan.
            if ($newProofPath) {
                Storage::disk('local')->delete($newProofPath);
            }
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat booking. Silakan coba lagi.',
            ], 500);
        }

        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal lapangan sudah dipesan.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking berhasil dibuat.',
            'data'    => self::format($booking->load('court')),
        ], 201);
    }

    /**
     * GET /api/bookings
     * My Booking: hanya milik user yang login.
     */
    public function index(): JsonResponse
    {
        $bookings = Booking::with('court')
            ->where('user_id', auth('api')->id())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Booking $b) => self::format($b));

        return response()->json([
            'success' => true,
            'data'    => $bookings,
        ]);
    }

    /**
     * GET /api/bookings/{id}
     * Detail booking milik sendiri.
     */
    public function show(int $id): JsonResponse
    {
        $booking = Booking::with('court')->find($id);

        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => 'Booking tidak ditemukan.',
            ], 404);
        }

        if ((int) $booking->user_id !== (int) auth('api')->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke booking ini.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data'    => self::format($booking),
        ]);
    }

    /**
     * Bentuk data booking untuk response. Path file asli TIDAK pernah dikirim;
     * hanya penanda ada/tidaknya bukti dan endpoint (ber-JWT) untuk mengaksesnya.
     */
    public static function format(Booking $booking, bool $withUser = false): array
    {
        $hasProof = !empty($booking->payment_proof);

        $data = [
            'id'                  => $booking->id,
            'user_id'             => $booking->user_id,
            'court_id'            => $booking->court_id,
            'court_name'          => $booking->court?->name,
            'sport_type'          => $booking->court?->sport_type,
            'booking_date'        => (string) $booking->booking_date,
            'start_time'          => substr((string) $booking->start_time, 0, 5),
            'duration'            => (int) $booking->duration,
            'total_price'         => (float) $booking->total_price,
            'status'              => $booking->status,
            'has_payment_proof'   => $hasProof,
            'payment_proof_url'   => $hasProof ? url('/api/bookings/' . $booking->id . '/payment-proof') : null,
            'created_at'          => $booking->created_at,
        ];

        if ($withUser) {
            $data['customer'] = $booking->user ? [
                'id'    => $booking->user->id,
                'name'  => $booking->user->name,
                'email' => $booking->user->email,
            ] : null;

            $data['court'] = $booking->court ? [
                'id'             => $booking->court->id,
                'name'           => $booking->court->name,
                'sport_type'     => $booking->court->sport_type,
                'price_per_hour' => (float) $booking->court->price_per_hour,
            ] : null;
        }

        return $data;
    }
}
