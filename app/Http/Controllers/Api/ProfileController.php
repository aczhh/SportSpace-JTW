<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ProfileController extends Controller
{
    /**
     * GET /api/profile
     * Ambil profil user beserta URL avatar dari public storage.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'user'    => auth('api')->user(),
        ]);
    }

    /**
     * POST /api/profile
     * Update nama & upload/ganti avatar ke public storage (avatars/).
     */
    public function update(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'   => ['required', 'string', 'max:100'],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.max'      => 'Nama maksimal 100 karakter.',
            'avatar.image'  => 'File avatar harus berupa gambar yang valid.',
            'avatar.mimes'  => 'Format avatar harus jpg, jpeg, png, atau webp.',
            'avatar.max'    => 'Ukuran avatar maksimal 2MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = auth('api')->user();
        $data = ['name' => trim((string) $request->input('name'))];

        if ($request->hasFile('avatar')) {
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }

            $data['avatar'] = Storage::disk('public')->putFile('avatars', $request->file('avatar'));
        }

        $user->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'user'    => $user->fresh(),
        ]);
    }
}
