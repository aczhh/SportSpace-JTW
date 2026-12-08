<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Court;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private const STATUSES = ['pending', 'confirmed', 'cancelled'];

    /**
     * GET /api/admin/dashboard
     */
    public function dashboard(): JsonResponse
    {
        $perStatus = Booking::selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->toArray();

        $recent = Booking::with(['user', 'court'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (Booking $b) => BookingController::format($b, true));

        return response()->json([
            'success' => true,
            'data'    => [
                'total_bookings'     => Booking::count(),
                'pending_bookings'   => (int) ($perStatus['pending'] ?? 0),
                'confirmed_bookings' => (int) ($perStatus['confirmed'] ?? 0),
                'cancelled_bookings' => (int) ($perStatus['cancelled'] ?? 0),
                'total_courts'       => Court::count(),
                'recent_bookings'    => $recent,
            ],
        ]);
    }

    /**
     * GET /api/admin/bookings
     * Seluruh booking. Filter opsional: ?status=pending|confirmed|cancelled
     */
    public function bookings(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));

        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => ['status' => ['Status harus salah satu dari: pending, confirmed, cancelled.']],
            ], 422);
        }

        $bookings = Booking::with(['user', 'court'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Booking $b) => BookingController::format($b, true));

        return response()->json([
            'success' => true,
            'data'    => $bookings,
        ]);
    }

    /**
     * GET /api/admin/bookings/{id}
     */
    public function showBooking(int $id): JsonResponse
    {
        $booking = Booking::with(['user', 'court'])->find($id);

        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => 'Booking tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => BookingController::format($booking, true),
        ]);
    }

    /**
     * PATCH /api/admin/bookings/{id}/status
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $booking = Booking::with(['user', 'court'])->find($id);

        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => 'Booking tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', 'string', Rule::in(self::STATUSES)],
        ], [
            'status.required' => 'Status wajib diisi.',
            'status.in'       => 'Status harus salah satu dari: pending, confirmed, cancelled.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $statusBaru = (string) $request->input('status');

        // Mengaktifkan kembali booking yang dibatalkan tidak boleh menabrak booking aktif lain.
        if (
            $booking->status === 'cancelled'
            && $statusBaru !== 'cancelled'
            && Booking::adaBentrok(
                (int) $booking->court_id,
                (string) $booking->booking_date,
                (string) $booking->start_time,
                (int) $booking->duration
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal booking ini sudah dipesan pihak lain, tidak dapat diaktifkan kembali.',
            ], 422);
        }

        $booking->status = $statusBaru;
        $booking->save();

        return response()->json([
            'success' => true,
            'message' => 'Status booking berhasil diubah.',
            'data'    => BookingController::format($booking, true),
        ]);
    }
}
