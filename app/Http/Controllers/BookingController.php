<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Court;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function tampilFormBooking(Request $request): View|RedirectResponse
    {
        $courtId  = (int) $request->query('court_id', 0);
        $lapangan = Court::find($courtId);

        if (!$lapangan) {
            return redirect('/courts');
        }

        return view('customer.booking', compact('lapangan'));
    }

    public function simpanBooking(Request $request): RedirectResponse
    {
        $userId   = (int) Auth::id();
        $courtId  = (int) $request->input('court_id', 0);
        $tanggal  = trim((string) $request->input('booking_date', ''));
        $jamMulai = trim((string) $request->input('start_time', ''));
        $durasi   = (int) $request->input('duration', 0);

        $error = $this->validasiInput($courtId, $tanggal, $jamMulai, $durasi);
        if ($error) {
            return redirect('/booking?court_id=' . $courtId)->with('error_booking', $error);
        }

        $hasil = DB::transaction(function () use ($userId, $courtId, $tanggal, $jamMulai, $durasi) {
            $lapangan = Court::whereKey($courtId)->lockForUpdate()->first();
            if (!$lapangan) {
                return 'NOT_FOUND';
            }

            if (Booking::adaBentrok($courtId, $tanggal, $jamMulai, $durasi)) {
                return 'CONFLICT';
            }

            Booking::create([
                'user_id'      => $userId,
                'court_id'     => $courtId,
                'booking_date' => $tanggal,
                'start_time'   => $jamMulai . ':00',
                'duration'     => $durasi,
                'total_price'  => $lapangan->price_per_hour * $durasi,
                'status'       => 'pending',
            ]);

            return 'OK';
        });

        if ($hasil === 'NOT_FOUND') {
            return redirect('/courts')->with('error_booking', 'Lapangan tidak ditemukan.');
        }

        if ($hasil === 'CONFLICT') {
            return redirect('/booking?court_id=' . $courtId)
                ->with('error_booking', 'Jadwal sudah dipesan. Silakan pilih waktu lain.');
        }

        return redirect('/my-bookings')
            ->with('sukses_booking', 'Booking berhasil! Pesananmu sudah tersimpan.');
    }

    public function tampilRiwayatBooking(): View
    {
        $daftarBooking = Booking::with('court')
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->get();

        return view('customer.my-bookings', compact('daftarBooking'));
    }

    private function validasiInput(int $courtId, string $tanggal, string $jamMulai, int $durasi): ?string
    {
        if ($courtId <= 0) {
            return 'Lapangan tidak valid.';
        }

        $validator = Validator::make([
            'booking_date' => $tanggal,
            'start_time'   => $jamMulai,
            'duration'     => $durasi,
        ], [
            'booking_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time'   => ['required', 'date_format:H:i'],
            'duration'     => ['required', 'integer', 'min:1', 'max:8'],
        ], [
            'booking_date.required'       => 'Tanggal main wajib diisi.',
            'booking_date.date_format'    => 'Format tanggal main tidak valid.',
            'booking_date.after_or_equal' => 'Tanggal tidak boleh di masa lalu.',
            'start_time.required'         => 'Jam mulai wajib diisi.',
            'start_time.date_format'      => 'Format jam mulai tidak valid.',
            'duration.min'                => 'Durasi harus 1–8 jam.',
            'duration.max'                => 'Durasi harus 1–8 jam.',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        if (Booking::menitDariJam($jamMulai) + ($durasi * 60) > 24 * 60) {
            return 'Booking tidak boleh melewati pukul 24:00.';
        }

        return null;
    }
}
