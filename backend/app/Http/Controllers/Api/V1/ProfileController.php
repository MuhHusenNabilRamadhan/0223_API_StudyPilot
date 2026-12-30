<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::ok(UserResource::make($request->user())->resolve(), 'Profil dimuat.');
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validated();

        $user->nama = $v['nama'];
        $user->program_studi = $v['program_studi'];
        if (isset($v['email'])) {
            $user->email = $v['email'];
        }
        if (! empty($v['password'])) {
            $user->password_hash = $v['password'];   // di-hash oleh cast
        }
        $user->save();

        return ApiResponse::ok(UserResource::make($user->fresh())->resolve(), 'Profil berhasil diperbarui.');
    }
}
