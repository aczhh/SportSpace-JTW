<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Admin: dashboard, kelola booking, proteksi role.
 */
class AdminApiTest extends BookingTestCase
{
    public function test_admin_dashboard_menampilkan_statistik(): void
    {
        $this->buatBooking($this->customer, ['status' => 'pending']);
        $this->buatBooking($this->customer, ['status' => 'confirmed', 'start_time' => '13:00:00']);
        $this->buatBooking($this->customer, ['status' => 'cancelled', 'start_time' => '16:00:00']);

        $this->jwt($this->admin)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_bookings', 3)
            ->assertJsonPath('data.pending_bookings', 1)
            ->assertJsonPath('data.confirmed_bookings', 1)
            ->assertJsonPath('data.cancelled_bookings', 1)
            ->assertJsonPath('data.total_courts', 1)
            ->assertJsonCount(3, 'data.recent_bookings');
    }

    public function test_admin_melihat_semua_booking_dan_detail(): void
    {
        $b = $this->buatBooking($this->customer);
        $this->buatBooking($this->other, ['start_time' => '15:00:00']);

        $this->jwt($this->admin)->getJson('/api/admin/bookings')->assertOk()->assertJsonCount(2, 'data');
        $this->jwt($this->admin)->getJson('/api/admin/bookings/' . $b->id)
            ->assertOk()
            ->assertJsonPath('data.customer.email', 'a@test.com')
            ->assertJsonPath('data.court.name', 'Futsal 1');
        $this->jwt($this->admin)->getJson('/api/admin/bookings/99999')->assertStatus(404);
    }

    public function test_admin_mengubah_status_dan_validasi_status(): void
    {
        $b = $this->buatBooking($this->customer);

        $this->jwt($this->admin)->patchJson("/api/admin/bookings/{$b->id}/status", ['status' => 'confirmed'])
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertDatabaseHas('bookings', ['id' => $b->id, 'status' => 'confirmed']);

        $this->jwt($this->admin)->patchJson("/api/admin/bookings/{$b->id}/status", ['status' => 'selesai'])
            ->assertStatus(422);
        $this->jwt($this->admin)->patchJson('/api/admin/bookings/99999/status', ['status' => 'confirmed'])
            ->assertStatus(404);
    }

    public function test_reaktivasi_booking_cancelled_yang_bentrok_ditolak(): void
    {
        $lama = $this->buatBooking($this->customer, ['status' => 'cancelled']);
        $this->buatBooking($this->other); // menempati slot yang sama

        $this->jwt($this->admin)->patchJson("/api/admin/bookings/{$lama->id}/status", ['status' => 'pending'])
            ->assertStatus(422);
    }

    public function test_customer_tidak_bisa_akses_endpoint_admin(): void
    {
        $b = $this->buatBooking($this->customer);

        $this->jwt($this->customer)->getJson('/api/admin/dashboard')->assertStatus(403);
        $this->jwt($this->customer)->getJson('/api/admin/bookings')->assertStatus(403);
        $this->jwt($this->customer)->getJson('/api/admin/bookings/' . $b->id)->assertStatus(403);
        $this->jwt($this->customer)->patchJson("/api/admin/bookings/{$b->id}/status", ['status' => 'confirmed'])
            ->assertStatus(403);
        $this->assertDatabaseHas('bookings', ['id' => $b->id, 'status' => 'pending']);
    }

    public function test_tanpa_jwt_endpoint_admin_ditolak(): void
    {
        $this->getJson('/api/admin/dashboard')->assertStatus(401);
        $this->getJson('/api/admin/bookings')->assertStatus(401);
        $this->getJson('/api/admin/bookings/1')->assertStatus(401);
        $this->patchJson('/api/admin/bookings/1/status', ['status' => 'confirmed'])->assertStatus(401);
    }
}
