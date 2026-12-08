<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Court;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * Fondasi test Orang 2: user, lapangan, token JWT, dan helper booking.
 */
abstract class BookingTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $customer;
    protected User $other;
    protected User $admin;
    protected Court $court;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan secret JWT tersedia saat test (tanpa bergantung pada .env).
        config(['jwt.secret' => str_repeat('k', 64)]);

        Storage::fake('local');
        Storage::fake('public');

        $this->customer = User::create(['name' => 'Cust A', 'email' => 'a@test.com', 'password' => 'password123', 'role' => 'customer']);
        $this->other    = User::create(['name' => 'Cust B', 'email' => 'b@test.com', 'password' => 'password123', 'role' => 'customer']);
        $this->admin    = User::create(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password123', 'role' => 'admin']);

        $this->court = Court::create([
            'name' => 'Futsal 1', 'sport_type' => 'Futsal', 'price_per_hour' => 100000,
        ]);
    }

    protected function jwt(User $user): static
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    protected function besok(): string
    {
        return now()->addDay()->format('Y-m-d');
    }

    protected function payload(array $override = []): array
    {
        return array_merge([
            'court_id'     => $this->court->id,
            'booking_date' => $this->besok(),
            'start_time'   => '10:00',
            'duration'     => 2,
        ], $override);
    }

    protected function buatBooking(User $user, array $override = []): Booking
    {
        return Booking::create(array_merge([
            'user_id' => $user->id, 'court_id' => $this->court->id,
            'booking_date' => $this->besok(), 'start_time' => '10:00:00',
            'duration' => 2, 'total_price' => 200000, 'status' => 'pending',
        ], $override));
    }

    protected function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }
}
