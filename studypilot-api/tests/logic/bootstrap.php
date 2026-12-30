<?php

/*
| Harness uji logika MURNI (tanpa Laravel/DB/jaringan).
| Menjalankan:  php tests/logic/run.php
| Berisi stub kecil agar kelas aplikasi yang hanya memakai tipe Laravel bisa dimuat.
*/

namespace Illuminate\Database\Eloquent {
    class Model
    {
    }
}

namespace Illuminate\Http\Resources\Json {
    class JsonResource
    {
    }
}

namespace {
    define('BASE', dirname(__DIR__, 2));

    spl_autoload_register(static function (string $kelas): void {
        if (str_starts_with($kelas, 'App\\')) {
            $file = BASE.'/app/'.str_replace('\\', '/', substr($kelas, 4)).'.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });

    /** Stub env(): hanya mengembalikan nilai bawaan. */
    function env(string $kunci, mixed $default = null): mixed
    {
        return $default;
    }

    $GLOBALS['__cfg'] = require BASE.'/config/studypilot.php';

    /** Stub config('a.b.c', default). */
    function config(string $kunci, mixed $default = null): mixed
    {
        $nilai = ['studypilot' => $GLOBALS['__cfg']];
        foreach (explode('.', $kunci) as $bagian) {
            if (is_array($nilai) && array_key_exists($bagian, $nilai)) {
                $nilai = $nilai[$bagian];
            } else {
                return $default;
            }
        }

        return $nilai;
    }

    $GLOBALS['__lulus'] = 0;
    $GLOBALS['__gagal'] = [];
    $GLOBALS['__bagian'] = '';

    function bagian(string $nama): void
    {
        $GLOBALS['__bagian'] = $nama;
        echo "\n# $nama\n";
    }

    function cek(bool $kondisi, string $nama): void
    {
        if ($kondisi) {
            $GLOBALS['__lulus']++;
            echo "  ok   $nama\n";
        } else {
            $GLOBALS['__gagal'][] = $GLOBALS['__bagian'].' :: '.$nama;
            echo "  GAGAL $nama\n";
        }
    }

    function samaDengan(mixed $aktual, mixed $harapan, string $nama): void
    {
        $ok = $aktual === $harapan;
        cek($ok, $nama);
        if (! $ok) {
            echo '       aktual  : '.json_encode($aktual, JSON_UNESCAPED_UNICODE)."\n";
            echo '       harapan : '.json_encode($harapan, JSON_UNESCAPED_UNICODE)."\n";
        }
    }

    function melempar(callable $fn, string $kelas, string $nama): void
    {
        try {
            $fn();
            cek(false, $nama.' (tidak melempar)');
        } catch (Throwable $e) {
            cek($e instanceof $kelas, $nama);
        }
    }
}
