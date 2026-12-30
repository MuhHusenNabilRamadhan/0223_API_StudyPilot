<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Envelope JSON seragam untuk semua endpoint:
 *   sukses : {"success":true,"message":"...","data":...}
 *   gagal  : {"success":false,"message":"...","errors":{...}|null}
 */
class ApiResponse
{
    /** @return array{success:true,message:string,data:mixed} */
    public static function bentukSukses(mixed $data, string $message): array
    {
        return ['success' => true, 'message' => $message, 'data' => $data];
    }

    /** @return array{success:false,message:string,errors:?array} */
    public static function bentukGagal(string $message, ?array $errors = null): array
    {
        return ['success' => false, 'message' => $message, 'errors' => $errors];
    }

    public static function ok(mixed $data = null, string $message = 'Berhasil.', int $status = 200): JsonResponse
    {
        return response()->json(self::bentukSukses($data, $message), $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function created(mixed $data, string $message = 'Berhasil dibuat.'): JsonResponse
    {
        return self::ok($data, $message, 201);
    }

    public static function error(string $message, int $status, ?array $errors = null): JsonResponse
    {
        return response()->json(self::bentukGagal($message, $errors), $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
