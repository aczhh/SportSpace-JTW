<?php

namespace App\Models;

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
}
