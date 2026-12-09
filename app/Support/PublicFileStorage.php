<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PublicFileStorage
{
    /**
     * Simpan file upload ke disk public. Melempar exception bila penulisan gagal.
     */
    public static function simpan(UploadedFile $file, string $dir): string
    {
        $path = Storage::disk('public')->putFile($dir, $file);

        if (!$path) {
            throw new RuntimeException('Gagal menyimpan file ke public storage.');
        }

        return $path;
    }

    /**
     * Hapus file dari disk public secara aman (mengabaikan default court.jpg dan path traversal).
     */
    public static function hapus(?string $path): void
    {
        if (empty($path) || $path === 'court.jpg') {
            return;
        }

        if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\')) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
