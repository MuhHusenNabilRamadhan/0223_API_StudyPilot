<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $v = $request->validated();

        $user = User::create([
            'nama' => $v['nama'],
            'program_studi' => $v['program_studi'],
            'email' => $v['email'],
            'password_hash' => $v['password'],   // di-hash otomatis oleh cast 'hashed'
        ]);

        return ApiResponse::created(UserResource::make($user)->resolve(), 'Registrasi berhasil. Silakan masuk.');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        // Pesan sama untuk email tidak ada / password salah (tidak membocorkan keberadaan akun).
        if ($user === null || ! Hash::check($request->validated('password'), (string) $user->password_hash)) {
            return ApiResponse::error('Email atau password tidak sesuai.', 401);
        }

        $token = $user->createToken('android')->plainTextToken;

        return ApiResponse::ok([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => UserResource::make($user)->resolve(),
        ], 'Berhasil masuk.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(null, 'Berhasil keluar.');
    }
}
