<?php

namespace App\Models;

use App\Http\Controllers\Api\PaymentProofController;
use App\Support\PublicFileStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Court extends Model
{
    protected $fillable = [
        'name',
        'sport_type',
        'description',
        'facilities',
        'price_per_hour',
        'image',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): string
    {
        if (empty($this->image) || $this->image === 'court.jpg') {
            return '/images/court.jpg';
        }

        if (Storage::disk('public')->exists($this->image)) {
            return '/storage/' . ltrim($this->image, '/');
        }

        return '/images/' . ltrim($this->image, '/');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Hapus lapangan beserta gambar publiknya dan seluruh file bukti pembayaran
     * milik booking yang ikut terhapus oleh cascade.
     */
    public function hapusBersamaFile(): void
    {
        $imagePath  = $this->image;
        $proofPaths = $this->bookings()
            ->whereNotNull('payment_proof')
            ->pluck('payment_proof')
            ->all();

        $this->delete();

        PublicFileStorage::hapus($imagePath);
        foreach ($proofPaths as $proofPath) {
            PaymentProofController::hapusFile($proofPath);
        }
    }
}
