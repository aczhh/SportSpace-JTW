<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class JwtAuthController extends Controller
{
    /**
     * POST /api/register
     * Registrasi akun customer baru dan langsung kembalikan JWT token.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'     => ['required', 'string', 'max:100'],
            'email'    => ['required', 'email', 'max:100', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required'      => 'Nama wajib diisi.',
            'name.max'           => 'Nama maksimal 100 karakter.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'email.unique'       => 'Email sudah terdaftar.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = User::create([
            'name'     => trim((string) $request->input('name')),
            'email'    => trim((string) $request->input('email')),
            'password' => Hash::make((string) $request->input('password')),
            'role'     => 'customer',
        ]);

        $token = auth('api')->login($user);

        return $this->respondWithToken($token, 201, 'Registrasi berhasil.');
    }

    /**
     * POST /api/login
     * Login customer / user dan kembalikan JWT token.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $credentials = [
            'email'    => trim((string) $request->input('email')),
            'password' => (string) $request->input('password'),
        ];

        $token = auth('api')->attempt($credentials);

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        return $this->respondWithToken($token, 200, 'Login berhasil.');
    }

    /**
     * POST /api/admin/login
     * Login khusus admin dan kembalikan JWT token.
     */
    public function adminLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $credentials = [
            'email'    => trim((string) $request->input('email')),
            'password' => (string) $request->input('password'),
        ];

        $token = auth('api')->attempt($credentials);

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        $user = auth('api')->user();
        if (!$user || $user->role !== 'admin') {
            auth('api')->logout();

            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Akun ini bukan admin.',
            ], 403);
        }

        return $this->respondWithToken($token, 200, 'Login admin berhasil.');
    }

    /**
     * GET /api/me
     * Ambil data user yang sedang login dari JWT token.
     */
    public function me(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'user'    => auth('api')->user(),
        ]);
    }

    /**
     * POST /api/refresh
     * Perbarui JWT token yang masih aktif.
     */
    public function refresh(): JsonResponse
    {
        $newToken = auth('api')->refresh();

        return $this->respondWithToken($newToken, 200, 'Token berhasil diperbarui.');
    }

    /**
     * POST /api/logout
     * Nonaktifkan (blacklist) JWT token saat ini.
     */
    public function logout(): JsonResponse
    {
        auth('api')->logout();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil. Token telah dinonaktifkan.',
        ]);
    }

    protected function respondWithToken(string $token, int $status = 200, string $message = 'Berhasil'): JsonResponse
    {
        return response()->json([
            'success'      => true,
            'message'      => $message,
            'user'         => auth('api')->user(),
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => auth('api')->factory()->getTTL() * 60,
        ], $status);
    }
}
