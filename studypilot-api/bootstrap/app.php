<?php

use App\Exceptions\AiUnavailableException;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua error /api/* dibalas JSON dengan envelope seragam (tanpa detail internal).
        $exceptions->dontReport([AiUnavailableException::class]);

        $api = static fn (Request $r): bool => $r->is('api/*') || $r->expectsJson();

        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }
            $pesan = collect($e->errors())->flatten()->first() ?? 'Data yang dikirim tidak valid.';

            return ApiResponse::error((string) $pesan, 422, $e->errors());
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }

            return ApiResponse::error('Sesi berakhir. Silakan login kembali.', 401);
        });

        $exceptions->render(function (AiUnavailableException $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }

            return ApiResponse::error('Layanan AI sedang tidak dapat diakses. Silakan coba lagi.', 503);
        });

        // ModelNotFound & AuthorizationException sudah dikonversi Laravel menjadi HttpException 404/403.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }
            $status = $e->getStatusCode();
            $pesan = match ($status) {
                401 => 'Sesi berakhir. Silakan login kembali.',
                403, 404 => 'Data tidak ditemukan atau tidak dapat diakses.',
                405 => 'Metode permintaan tidak diizinkan.',
                413 => 'Ukuran data yang dikirim melebihi batas server.',
                419 => 'Permintaan kedaluwarsa. Silakan coba lagi.',
                429 => 'Terlalu banyak permintaan. Silakan coba lagi beberapa saat lagi.',
                default => $status >= 500 ? 'Terjadi kesalahan pada server. Silakan coba lagi.' : 'Permintaan tidak dapat diproses.',
            };
            if ($status === 403) {
                $status = 404;
            }

            return ApiResponse::error($pesan, $status);
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }

            // Detail ada di storage/logs (sudah dilaporkan Laravel); respons ke klien dibuat generik.
            return ApiResponse::error('Terjadi kesalahan pada server. Silakan coba lagi.', 500);
        });
    })->create();
