<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Court;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class CourtController extends Controller
{
    /**
     * GET /api/courts
     * Daftar lapangan dengan filter opsional ?sport=&q=
     */
    public function index(Request $request): JsonResponse
    {
        $filterSport = trim((string) $request->query('sport', ''));
        $filterNama  = trim((string) $request->query('q', ''));

        $courts = Court::query()
            ->when($filterSport !== '', fn ($q) => $q->where('sport_type', $filterSport))
            ->when($filterNama !== '', fn ($q) => $q->where('name', 'LIKE', '%' . $filterNama . '%'))
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $courts,
        ]);
    }

    /**
     * GET /api/courts/{id}
     * Detail satu lapangan.
     */
    public function show(int $id): JsonResponse
    {
        $court = Court::find($id);

        if (!$court) {
            return response()->json([
                'success' => false,
                'message' => 'Lapangan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $court,
        ]);
    }

    /**
     * POST /api/admin/courts
     * Tambah lapangan baru + upload gambar ke public storage (courts/).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'           => ['required', 'string', 'max:100'],
            'sport_type'     => ['required', 'string', 'max:50'],
            'description'    => ['nullable', 'string'],
            'facilities'     => ['nullable', 'string'],
            'price_per_hour' => ['required', 'numeric', 'gt:0'],
            'image'          => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'name.required'           => 'Nama lapangan wajib diisi.',
            'sport_type.required'     => 'Jenis olahraga wajib diisi.',
            'price_per_hour.required' => 'Harga per jam wajib diisi.',
            'price_per_hour.numeric'  => 'Harga per jam harus berupa angka.',
            'price_per_hour.gt'       => 'Harga per jam harus lebih dari 0.',
            'image.image'             => 'File gambar tidak valid.',
            'image.mimes'             => 'Format gambar harus jpg, jpeg, png, atau webp.',
            'image.max'               => 'Ukuran gambar maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $imagePath = 'court.jpg';
        if ($request->hasFile('image')) {
            $imagePath = Storage::disk('public')->putFile('courts', $request->file('image'));
        }

        $court = Court::create([
            'name'           => trim((string) $request->input('name')),
            'sport_type'     => trim((string) $request->input('sport_type')),
            'description'    => trim((string) $request->input('description', '')),
            'facilities'     => trim((string) $request->input('facilities', '')),
            'price_per_hour' => (float) $request->input('price_per_hour'),
            'image'          => $imagePath,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lapangan berhasil ditambahkan.',
            'data'    => $court,
        ], 201);
    }

    /**
     * POST / PUT /api/admin/courts/{id}
     * Update lapangan + ganti gambar di public storage & hapus gambar lama.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $court = Court::find($id);
        if (!$court) {
            return response()->json([
                'success' => false,
                'message' => 'Lapangan tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'           => ['required', 'string', 'max:100'],
            'sport_type'     => ['required', 'string', 'max:50'],
            'description'    => ['nullable', 'string'],
            'facilities'     => ['nullable', 'string'],
            'price_per_hour' => ['required', 'numeric', 'gt:0'],
            'image'          => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'name.required'           => 'Nama lapangan wajib diisi.',
            'sport_type.required'     => 'Jenis olahraga wajib diisi.',
            'price_per_hour.required' => 'Harga per jam wajib diisi.',
            'price_per_hour.numeric'  => 'Harga per jam harus berupa angka.',
            'price_per_hour.gt'       => 'Harga per jam harus lebih dari 0.',
            'image.image'             => 'File gambar tidak valid.',
            'image.mimes'             => 'Format gambar harus jpg, jpeg, png, atau webp.',
            'image.max'               => 'Ukuran gambar maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $imagePath = $court->image ?: 'court.jpg';
        if ($request->hasFile('image')) {
            if ($court->image && Storage::disk('public')->exists($court->image)) {
                Storage::disk('public')->delete($court->image);
            }
            $imagePath = Storage::disk('public')->putFile('courts', $request->file('image'));
        }

        $court->update([
            'name'           => trim((string) $request->input('name')),
            'sport_type'     => trim((string) $request->input('sport_type')),
            'description'    => trim((string) $request->input('description', '')),
            'facilities'     => trim((string) $request->input('facilities', '')),
            'price_per_hour' => (float) $request->input('price_per_hour'),
            'image'          => $imagePath,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lapangan berhasil diperbarui.',
            'data'    => $court->fresh(),
        ]);
    }

    /**
     * DELETE /api/admin/courts/{id}
     * Hapus lapangan beserta gambarnya di public storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $court = Court::find($id);
        if (!$court) {
            return response()->json([
                'success' => false,
                'message' => 'Lapangan tidak ditemukan.',
            ], 404);
        }

        if ($court->image && Storage::disk('public')->exists($court->image)) {
            Storage::disk('public')->delete($court->image);
        }

        $court->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lapangan berhasil dihapus.',
        ]);
    }
}
