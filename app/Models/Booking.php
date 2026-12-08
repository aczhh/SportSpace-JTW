<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = [
        'user_id',
        'court_id',
        'booking_date',
        'start_time',
        'duration',
        'total_price',
        'status',
        'payment_proof',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    /**
     * Cek apakah jadwal yang dipilih bentrok dengan booking aktif lain.
     *
     * Booking berstatus "cancelled" tidak dihitung. Perbandingan waktu dilakukan
     * di PHP (dalam satuan menit) agar jalan di MySQL maupun SQLite.
     */
    public static function adaBentrok(int $courtId, string $tanggal, string $jamMulai, int $durasi): bool
    {
        $mulai   = self::menitDariJam($jamMulai);
        $selesai = $mulai + ($durasi * 60);

        return self::where('court_id', $courtId)
            ->where('booking_date', $tanggal)
            ->where('status', '!=', 'cancelled')
            ->get(['start_time', 'duration'])
            ->contains(function (self $b) use ($mulai, $selesai) {
                $mulaiLain   = self::menitDariJam((string) $b->start_time);
                $selesaiLain = $mulaiLain + ((int) $b->duration * 60);

                return $mulaiLain < $selesai && $selesaiLain > $mulai;
            });
    }

    /**
     * Ubah "H:i" / "H:i:s" menjadi jumlah menit sejak 00:00.
     */
    public static function menitDariJam(string $jam): int
    {
        $bagian = explode(':', $jam);

        return ((int) ($bagian[0] ?? 0)) * 60 + (int) ($bagian[1] ?? 0);
    }
}
