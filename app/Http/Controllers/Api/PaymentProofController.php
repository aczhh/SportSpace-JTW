<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Upload dan akses bukti pembayaran.
 *
 * File disimpan di Storage::disk('local') => storage/app/private/payment-proofs
 * (BUKAN storage/app/public). Satu-satunya jalan membukanya adalah endpoint di
 * controller ini, yang mengecek JWT dan kepemilikan booking.
 */
class PaymentProofController extends Controller
{
    public const DISK = 'local';
    public const DIR  = 'payment-proofs';

    /**
     * Aturan validasi payment_proof (dipakai juga oleh POST /api/bookings).
     */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'mimes:jpg,jpeg,png,pdf',
            'mimetypes:image/jpeg,image/png,application/pdf',
            'max:2048',
        ];
    }

    public static function messages(): array
    {
        return [
            'payment_proof.required'  => 'File bukti pembayaran wajib diunggah.',
            'payment_proof.file'      => 'Bukti pembayaran harus berupa file yang valid.',
            'payment_proof.uploaded'  => 'Upload bukti pembayaran gagal. Pastikan ukuran file maksimal 2 MB.',
            'payment_proof.mimes'     => 'Format bukti pembayaran harus jpg, jpeg, png, atau pdf.',
            'payment_proof.mimetypes' => 'Tipe file bukti pembayaran tidak valid.',
            'payment_proof.max'       => 'Ukuran bukti pembayaran maksimal 2 MB.',
        ];
    }

    /**
     * Simpan file ke disk private. Nama file di-generate acak oleh Laravel
     * (hash), sehingga nama dari pengguna tidak pernah dipakai di server.
     *
     * @throws RuntimeException jika gagal menulis file.
     */
    public static function simpanFile(UploadedFile $file): string
    {
        $path = Storage::disk(self::DISK)->putFile(self::DIR, $file);

        if (!$path) {
            throw new RuntimeException('Gagal menyimpan file bukti pembayaran.');
        }

        return $path;
    }

    /**
     * POST /api/bookings/{id}/payment-proof
     * Upload / upload ulang bukti pembayaran (form-data, field: payment_proof).
     */
    public function upload(Request $request, int $id): JsonResponse
    {
        $booking = Booking::with('court')->find($id);

        if (!$booking) {
            return $this->gagal('Booking tidak ditemukan.', 404);
        }

        if ((int) $booking->user_id !== (int) auth('api')->id()) {
            return $this->gagal('Anda tidak memiliki akses ke booking ini.', 403);
        }

        if ($booking->status === 'cancelled') {
            return $this->gagal('Booking yang sudah dibatalkan tidak dapat menerima bukti pembayaran.', 422);
        }

        $validator = Validator::make($request->all(), [
            'payment_proof' => self::rules(true),
        ], self::messages());

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $oldPath = $booking->payment_proof;
        $newPath = null;

        try {
            // 1) tulis file baru, 2) update DB, 3) baru hapus file lama.
            // Bila langkah 2 gagal, file baru dibuang dan data lama tetap utuh.
            $newPath = self::simpanFile($request->file('payment_proof'));

            $booking->payment_proof = $newPath;
            $booking->save();
        } catch (Throwable $e) {
            if ($newPath) {
                Storage::disk(self::DISK)->delete($newPath);
            }
            report($e);

            return $this->gagal('Upload bukti pembayaran gagal. Silakan coba lagi.', 500);
        }

        if ($oldPath && $oldPath !== $newPath) {
            self::hapusFile($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Bukti pembayaran berhasil diunggah.',
            'data'    => BookingController::format($booking->fresh('court')),
        ]);
    }

    /**
     * GET /api/bookings/{id}/payment-proof
     * Tampilkan file (inline) lewat controller.
     */
    public function show(int $id): Response|JsonResponse
    {
        return $this->kirim($id, false);
    }

    /**
     * GET /api/bookings/{id}/payment-proof/download
     * Unduh file lewat controller.
     */
    public function download(int $id): Response|JsonResponse
    {
        return $this->kirim($id, true);
    }

    private function kirim(int $id, bool $unduh): Response|JsonResponse
    {
        $booking = Booking::find($id);

        if (!$booking) {
            return $this->gagal('Booking tidak ditemukan.', 404);
        }

        $user = auth('api')->user();
        $boleh = $user && ($user->role === 'admin' || (int) $booking->user_id === (int) $user->id);

        if (!$boleh) {
            return $this->gagal('Anda tidak memiliki akses ke bukti pembayaran ini.', 403);
        }

        $path = $booking->payment_proof;

        // Path berasal dari DB (bukan input pengguna), tetap divalidasi berlapis.
        if (empty($path) || !self::pathAman($path) || !Storage::disk(self::DISK)->exists($path)) {
            return $this->gagal('File bukti pembayaran tidak ditemukan.', 404);
        }

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store, max-age=0',
        ];

        if ($unduh) {
            $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $nama = 'bukti-pembayaran-booking-' . $booking->id . ($ext !== '' ? '.' . $ext : '');

            return Storage::disk(self::DISK)->download($path, $nama, $headers);
        }

        return response()->file(Storage::disk(self::DISK)->path($path), $headers);
    }

    /**
     * Hapus file bukti pembayaran dari disk private secara aman.
     */
    public static function hapusFile(?string $path): void
    {
        if (empty($path) || !self::pathAman($path)) {
            return;
        }

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Pastikan path berada di dalam folder payment-proofs dan tidak memuat
     * traversal (../), karakter null, atau backslash.
     */
    private static function pathAman(string $path): bool
    {
        if (!str_starts_with($path, self::DIR . '/')) {
            return false;
        }

        if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }

        return true;
    }

    private function gagal(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
