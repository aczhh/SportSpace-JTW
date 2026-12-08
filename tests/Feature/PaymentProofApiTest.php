<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Upload bukti pembayaran & akses private.
 */
class PaymentProofApiTest extends BookingTestCase
{
    public function test_upload_bukti_tersimpan_di_private_storage(): void
    {
        $b = $this->buatBooking($this->customer);

        $res = $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json']);

        $res->assertOk()->assertJsonPath('data.has_payment_proof', true);

        $path = $b->fresh()->payment_proof;
        $this->assertStringStartsWith('payment-proofs/', $path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);

        // path internal tidak bocor ke response
        $this->assertStringNotContainsString($path, $res->getContent());
    }

    public function test_upload_menerima_jpg_dan_png(): void
    {
        $b = $this->buatBooking($this->customer);

        foreach (['a.jpg', 'a.jpeg', 'a.png'] as $nama) {
            $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
                'payment_proof' => UploadedFile::fake()->image($nama, 100, 100),
            ], ['Accept' => 'application/json'])->assertOk();
        }
    }

    public function test_upload_format_tidak_diizinkan_ditolak(): void
    {
        $b = $this->buatBooking($this->customer);

        foreach ([
            UploadedFile::fake()->create('script.php', 10, 'application/x-php'),
            UploadedFile::fake()->create('doc.docx', 10),
            UploadedFile::fake()->image('anim.gif'),
            UploadedFile::fake()->create('fake.pdf.exe', 10),
        ] as $file) {
            $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
                'payment_proof' => $file,
            ], ['Accept' => 'application/json'])->assertStatus(422);
        }

        $this->assertNull($b->fresh()->payment_proof);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_melebihi_2mb_ditolak(): void
    {
        $b = $this->buatBooking($this->customer);

        $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
            'payment_proof' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('payment_proof');

        $this->assertNull($b->fresh()->payment_proof);
    }

    public function test_upload_tanpa_file_ditolak(): void
    {
        $b = $this->buatBooking($this->customer);

        $this->jwt($this->customer)->postJson("/api/bookings/{$b->id}/payment-proof", [])
            ->assertStatus(422)->assertJsonValidationErrors('payment_proof');
    }

    public function test_customer_tidak_bisa_upload_ke_booking_orang_lain_atau_yang_tidak_ada(): void
    {
        $their = $this->buatBooking($this->other);

        $this->jwt($this->customer)->post("/api/bookings/{$their->id}/payment-proof", [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertStatus(403);
        $this->assertNull($their->fresh()->payment_proof);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->jwt($this->customer)->post('/api/bookings/99999/payment-proof', [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertStatus(404);
    }

    public function test_upload_ulang_menghapus_file_lama(): void
    {
        $b = $this->buatBooking($this->customer);
        $up = fn () => $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertOk();

        $up();
        $lama = $b->fresh()->payment_proof;
        $up();
        $baru = $b->fresh()->payment_proof;

        $this->assertNotSame($lama, $baru);
        Storage::disk('local')->assertMissing($lama);
        Storage::disk('local')->assertExists($baru);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_upload_ke_booking_cancelled_ditolak(): void
    {
        $b = $this->buatBooking($this->customer, ['status' => 'cancelled']);

        $this->jwt($this->customer)->post("/api/bookings/{$b->id}/payment-proof", [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_booking_dapat_dibuat_sekaligus_dengan_bukti(): void
    {
        $res = $this->jwt($this->customer)->post('/api/bookings', $this->payload() + [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $b = Booking::find($res->json('data.id'));
        Storage::disk('local')->assertExists($b->payment_proof);
    }

    public function test_booking_bentrok_tidak_meninggalkan_file_yatim(): void
    {
        $this->buatBooking($this->other);

        $this->jwt($this->customer)->post('/api/bookings', $this->payload() + [
            'payment_proof' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pemilik_dan_admin_dapat_melihat_dan_mengunduh_bukti(): void
    {
        $b = $this->bookingDenganBukti($this->customer);

        foreach ([$this->customer, $this->admin] as $user) {
            $this->jwt($user)->get("/api/bookings/{$b->id}/payment-proof")
                ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

            $this->jwt($user)->get("/api/bookings/{$b->id}/payment-proof/download")
                ->assertOk()->assertDownload("bukti-pembayaran-booking-{$b->id}.pdf");
        }
    }

    public function test_customer_lain_tidak_bisa_melihat_atau_mengunduh_bukti(): void
    {
        $b = $this->bookingDenganBukti($this->customer);

        $this->jwt($this->other)->get("/api/bookings/{$b->id}/payment-proof", ['Accept' => 'application/json'])
            ->assertStatus(403);
        $this->jwt($this->other)->get("/api/bookings/{$b->id}/payment-proof/download", ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_bukti_404_jika_booking_atau_file_tidak_ada(): void
    {
        $this->jwt($this->admin)->getJson('/api/bookings/99999/payment-proof')->assertStatus(404);

        // booking ada tapi belum punya bukti
        $kosong = $this->buatBooking($this->customer);
        $this->jwt($this->customer)->getJson("/api/bookings/{$kosong->id}/payment-proof")->assertStatus(404);

        // kolom terisi tapi file fisik hilang
        $hilang = $this->buatBooking($this->customer, ['start_time' => '15:00:00', 'payment_proof' => 'payment-proofs/tidak-ada.pdf']);
        $this->jwt($this->customer)->getJson("/api/bookings/{$hilang->id}/payment-proof")->assertStatus(404);
    }

    public function test_path_traversal_di_kolom_payment_proof_ditolak(): void
    {
        $b = $this->buatBooking($this->customer, ['payment_proof' => 'payment-proofs/../../.env']);
        $this->jwt($this->customer)->getJson("/api/bookings/{$b->id}/payment-proof")->assertStatus(404);

        $b2 = $this->buatBooking($this->customer, ['start_time' => '15:00:00', 'payment_proof' => '../.env']);
        $this->jwt($this->customer)->getJson("/api/bookings/{$b2->id}/payment-proof")->assertStatus(404);
    }

    private function bookingDenganBukti(User $owner): Booking
    {
        $b = $this->buatBooking($owner);
        $path = Storage::disk('local')->putFile('payment-proofs', $this->pdf());
        $b->update(['payment_proof' => $path]);

        return $b->fresh();
    }

    public function test_tanpa_jwt_endpoint_bukti_pembayaran_ditolak(): void
    {
        $this->postJson('/api/bookings/1/payment-proof')->assertStatus(401);
        $this->getJson('/api/bookings/1/payment-proof')->assertStatus(401);
        $this->getJson('/api/bookings/1/payment-proof/download')->assertStatus(401);
    }
}
