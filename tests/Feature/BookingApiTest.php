<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Booking customer: buat, bentrok, My Booking.
 */
class BookingApiTest extends BookingTestCase
{
    public function test_customer_dapat_membuat_booking_dan_total_harga_dihitung(): void
    {
        $res = $this->jwt($this->customer)->postJson('/api/bookings', $this->payload());

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_price', 200000);

        $this->assertDatabaseHas('bookings', [
            'user_id' => $this->customer->id, 'court_id' => $this->court->id, 'duration' => 2,
        ]);
    }

    public function test_user_id_diambil_dari_jwt_bukan_input(): void
    {
        $this->jwt($this->customer)->postJson('/api/bookings', $this->payload(['user_id' => $this->other->id]))
            ->assertStatus(201);

        $this->assertDatabaseHas('bookings', ['user_id' => $this->customer->id]);
        $this->assertDatabaseMissing('bookings', ['user_id' => $this->other->id]);
    }

    public function test_validasi_tanggal_durasi_dan_lapangan(): void
    {
        $c = $this->jwt($this->customer);

        $c->postJson('/api/bookings', $this->payload(['booking_date' => now()->subDay()->format('Y-m-d')]))
            ->assertStatus(422)->assertJsonValidationErrors('booking_date');
        $c->postJson('/api/bookings', $this->payload(['duration' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('duration');
        $c->postJson('/api/bookings', $this->payload(['duration' => 9]))
            ->assertStatus(422)->assertJsonValidationErrors('duration');
        $c->postJson('/api/bookings', $this->payload(['court_id' => 9999]))
            ->assertStatus(422)->assertJsonValidationErrors('court_id');
        $c->postJson('/api/bookings', $this->payload(['start_time' => '22:00', 'duration' => 4]))
            ->assertStatus(422)->assertJsonValidationErrors('duration');

        $this->assertSame(0, Booking::count());
    }

    public function test_jadwal_bentrok_ditolak(): void
    {
        $this->buatBooking($this->other); // 10:00-12:00

        $this->jwt($this->customer)->postJson('/api/bookings', $this->payload(['start_time' => '11:00']))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Jadwal lapangan sudah dipesan.');

        // beririsan dari depan
        $this->jwt($this->customer)->postJson('/api/bookings', $this->payload(['start_time' => '09:00', 'duration' => 2]))
            ->assertStatus(422);

        // berurutan (12:00 tepat setelah selesai) diperbolehkan
        $this->jwt($this->customer)->postJson('/api/bookings', $this->payload(['start_time' => '12:00']))
            ->assertStatus(201);
    }

    public function test_booking_cancelled_tidak_dihitung_dan_lapangan_berbeda_boleh(): void
    {
        $this->buatBooking($this->other, ['status' => 'cancelled']);

        $this->jwt($this->customer)->postJson('/api/bookings', $this->payload())->assertStatus(201);

        $court2 = Court::create(['name' => 'Futsal 2', 'sport_type' => 'Futsal', 'price_per_hour' => 50000]);
        $this->jwt($this->other)->postJson('/api/bookings', $this->payload(['court_id' => $court2->id]))
            ->assertStatus(201)->assertJsonPath('data.total_price', 100000);
    }

    public function test_my_booking_hanya_milik_sendiri(): void
    {
        $mine  = $this->buatBooking($this->customer);
        $their = $this->buatBooking($this->other, ['start_time' => '15:00:00']);

        $res = $this->jwt($this->customer)->getJson('/api/bookings')->assertOk();
        $ids = collect($res->json('data'))->pluck('id')->all();

        $this->assertSame([$mine->id], $ids);
        $res->assertJsonPath('data.0.court_name', 'Futsal 1')
            ->assertJsonPath('data.0.sport_type', 'Futsal')
            ->assertJsonPath('data.0.start_time', '10:00');

        $this->jwt($this->customer)->getJson('/api/bookings/' . $their->id)->assertStatus(403);
        $this->jwt($this->customer)->getJson('/api/bookings/' . $mine->id)->assertOk();
        $this->jwt($this->customer)->getJson('/api/bookings/99999')->assertStatus(404);
    }

    public function test_tanpa_jwt_endpoint_booking_ditolak(): void
    {
        $this->getJson('/api/bookings')->assertStatus(401);
        $this->postJson('/api/bookings', $this->payload())->assertStatus(401);
        $this->getJson('/api/bookings/1')->assertStatus(401);
    }
}
