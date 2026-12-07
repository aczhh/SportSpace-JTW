<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Court;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        $lapangan = Court::find($courtId);
        if (!$lapangan) {
            return redirect('/courts')->with('error_booking', 'Lapangan tidak ditemukan.');
        }

        $totalHarga = $lapangan->price_per_hour * $durasi;

        if (Booking::adaBentrok($courtId, $tanggal, $jamMulai, $durasi)) {
            return redirect('/booking?court_id=' . $courtId)
                ->with('error_booking', 'Jadwal sudah dipesan. Silakan pilih waktu lain.');
        }

        Booking::create([
            'user_id'      => $userId,
            'court_id'     => $courtId,
            'booking_date' => $tanggal,
            'start_time'   => $jamMulai,
            'duration'     => $durasi,
            'total_price'  => $totalHarga,
            'status'       => 'pending',
        ]);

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
        if ($courtId <= 0)             return 'Lapangan tidak valid.';
        if (empty($tanggal))           return 'Tanggal main wajib diisi.';
        if ($tanggal < date('Y-m-d'))  return 'Tanggal tidak boleh di masa lalu.';
        if (empty($jamMulai))          return 'Jam mulai wajib diisi.';
        if ($durasi < 1 || $durasi > 8) return 'Durasi harus 1–8 jam.';
        return null;
    }
}
