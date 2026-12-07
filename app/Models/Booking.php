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
     */
    public static function adaBentrok(int $courtId, string $tanggal, string $jamMulai, int $durasi): bool
    {
        $jamSelesai = date('H:i:s', strtotime($jamMulai) + ($durasi * 3600));

        return self::where('court_id', $courtId)
            ->where('booking_date', $tanggal)
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '<', $jamSelesai)
            ->whereRaw('ADDTIME(start_time, SEC_TO_TIME(duration * 3600)) > ?', [$jamMulai])
            ->exists();
    }
}
