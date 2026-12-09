<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Court;
use App\Support\PublicFileStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Throwable;

class AdminController extends Controller
{
    public function tampilDashboard(): View
    {
        $jumlahLapangan = Court::count();
        $jumlahBooking  = Booking::count();

        $rows = Booking::selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->toArray();

        $bookingPerStatus = [
            'pending'   => (int) ($rows['pending'] ?? 0),
            'confirmed' => (int) ($rows['confirmed'] ?? 0),
            'cancelled' => (int) ($rows['cancelled'] ?? 0),
        ];

        $lapanganTerbaru = Court::orderByDesc('created_at')->get();
        $bookingTerbaru  = Booking::with(['user', 'court'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        return view('admin.dashboard', compact(
            'jumlahLapangan',
            'jumlahBooking',
            'bookingPerStatus',
            'lapanganTerbaru',
            'bookingTerbaru'
        ));
    }

    public function tampilKelolaBooking(): View
    {
        $daftarBooking = Booking::with(['user', 'court'])
            ->orderByDesc('created_at')
            ->get();

        return view('admin.bookings', compact('daftarBooking'));
    }

    public function updateStatusBooking(Request $request): RedirectResponse
    {
        $bookingId   = (int) $request->input('booking_id', 0);
        $status      = trim((string) $request->input('status', ''));
        $statusValid = ['pending', 'confirmed', 'cancelled'];

        $booking = Booking::find($bookingId);
        if (!$booking) {
            return redirect('/admin/bookings')->with('error_admin', 'Booking tidak ditemukan.');
        }

        if (!in_array($status, $statusValid, true)) {
            return redirect('/admin/bookings')->with('error_admin', 'Status booking tidak valid.');
        }

        if (
            $booking->status === 'cancelled'
            && $status !== 'cancelled'
            && Booking::adaBentrok(
                (int) $booking->court_id,
                (string) $booking->booking_date,
                (string) $booking->start_time,
                (int) $booking->duration
            )
        ) {
            return redirect('/admin/bookings')
                ->with('error_admin', 'Jadwal booking #' . $bookingId . ' sudah dipesan pihak lain, tidak dapat diaktifkan kembali.');
        }

        $booking->status = $status;
        $booking->save();

        return redirect('/admin/bookings')
            ->with('sukses_admin', 'Status booking #' . $bookingId . ' berhasil diubah ke "' . $status . '".');
    }

    public function tampilKelolaLapangan(): View
    {
        $daftarLapangan = Court::orderByDesc('created_at')->get();

        return view('admin.courts', compact('daftarLapangan'));
    }

    public function simpanLapangan(Request $request): RedirectResponse
    {
        $name         = trim((string) $request->input('name', ''));
        $sportType    = trim((string) $request->input('sport_type', ''));
        $description  = trim((string) $request->input('description', ''));
        $facilities   = trim((string) $request->input('facilities', ''));
        $pricePerHour = trim((string) $request->input('price_per_hour', ''));

        $error = $this->validasiInputLapangan($name, $sportType, $pricePerHour);
        if ($error) {
            return redirect('/admin/courts')
                ->with('error_admin', $error)
                ->with('form_lapangan', $request->all());
        }

        $namaFile = $this->prosesUploadGambar($request);
        if (is_string($namaFile) && str_starts_with($namaFile, 'ERROR:')) {
            return redirect('/admin/courts')->with('error_admin', substr($namaFile, 6));
        }

        $image = $namaFile ?: 'court.jpg';

        try {
            Court::create([
                'name'           => $name,
                'sport_type'     => $sportType,
                'description'    => $description,
                'facilities'     => $facilities,
                'price_per_hour' => (float) $pricePerHour,
                'image'          => $image,
            ]);
        } catch (Throwable $e) {
            PublicFileStorage::hapus($namaFile);
            report($e);

            return redirect('/admin/courts')->with('error_admin', 'Gagal menyimpan lapangan. Silakan coba lagi.');
        }

        return redirect('/admin/courts')
            ->with('sukses_admin', 'Lapangan "' . $name . '" berhasil ditambahkan.');
    }

    public function updateLapangan(Request $request): RedirectResponse
    {
        $id           = (int) $request->input('id', 0);
        $name         = trim((string) $request->input('name', ''));
        $sportType    = trim((string) $request->input('sport_type', ''));
        $description  = trim((string) $request->input('description', ''));
        $facilities   = trim((string) $request->input('facilities', ''));
        $pricePerHour = trim((string) $request->input('price_per_hour', ''));

        $court = Court::find($id);
        if (!$court) {
            return redirect('/admin/courts')->with('error_admin', 'Lapangan tidak ditemukan.');
        }

        $error = $this->validasiInputLapangan($name, $sportType, $pricePerHour);
        if ($error) {
            return redirect('/admin/courts')->with('error_admin', $error);
        }

        $namaFile = $this->prosesUploadGambar($request);
        if (is_string($namaFile) && str_starts_with($namaFile, 'ERROR:')) {
            return redirect('/admin/courts')->with('error_admin', substr($namaFile, 6));
        }

        $oldImage = $court->image;
        $image    = $namaFile ?: ($oldImage ?: 'court.jpg');

        try {
            $court->update([
                'name'           => $name,
                'sport_type'     => $sportType,
                'description'    => $description,
                'facilities'     => $facilities,
                'price_per_hour' => (float) $pricePerHour,
                'image'          => $image,
            ]);
        } catch (Throwable $e) {
            PublicFileStorage::hapus($namaFile);
            report($e);

            return redirect('/admin/courts')->with('error_admin', 'Gagal memperbarui lapangan. Silakan coba lagi.');
        }

        if ($namaFile && $oldImage && $oldImage !== $namaFile) {
            PublicFileStorage::hapus($oldImage);
        }

        return redirect('/admin/courts')
            ->with('sukses_admin', 'Lapangan "' . $name . '" berhasil diperbarui.');
    }

    public function hapusLapangan(Request $request): RedirectResponse
    {
        $id = (int) $request->input('id', 0);

        $court = Court::find($id);
        if (!$court) {
            return redirect('/admin/courts')->with('error_admin', 'Lapangan tidak ditemukan.');
        }

        $court->hapusBersamaFile();

        return redirect('/admin/courts')->with('sukses_admin', 'Lapangan berhasil dihapus.');
    }

    private function validasiInputLapangan(string $name, string $sportType, string $pricePerHour): ?string
    {
        if (empty($name))                 return 'Nama lapangan wajib diisi.';
        if (empty($sportType))            return 'Jenis olahraga wajib dipilih.';
        if (!is_numeric($pricePerHour))   return 'Harga per jam harus berupa angka.';
        if ((float) $pricePerHour <= 0)   return 'Harga per jam harus lebih dari 0.';
        return null;
    }

    private function prosesUploadGambar(Request $request): ?string
    {
        if (!$request->hasFile('image')) {
            return null;
        }

        $validator = Validator::make($request->only('image'), [
            'image' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'image.image' => 'File harus berupa gambar yang valid.',
            'image.mimes' => 'Format gambar tidak valid. Gunakan jpg, jpeg, png, atau webp.',
            'image.max'   => 'Ukuran gambar maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return 'ERROR:' . $validator->errors()->first('image');
        }

        try {
            return PublicFileStorage::simpan($request->file('image'), 'courts');
        } catch (Throwable $e) {
            report($e);
            return 'ERROR:Gagal menyimpan file gambar.';
        }
    }
}
