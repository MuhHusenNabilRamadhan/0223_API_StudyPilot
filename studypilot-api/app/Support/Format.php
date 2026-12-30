<?php

namespace App\Support;

/** Fungsi bantu murni (tanpa framework) yang dipakai Resource & Controller. */
class Format
{
    /** "Y-m-d H:i:s" (zona waktu aplikasi) atau null. */
    public static function tanggal(?\DateTimeInterface $waktu): ?string
    {
        return $waktu?->format('Y-m-d H:i:s');
    }

    /** Escape %, _ dan \ agar aman dipakai di LIKE; hasil sudah dibungkus %...%. */
    public static function like(string $kata): string
    {
        $kata = trim($kata);
        $kata = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $kata);

        return '%'.$kata.'%';
    }

    /** Potong teks pada batas karakter (UTF-8) dan beri elipsis. */
    public static function ringkas(string $teks, int $maks): string
    {
        $teks = trim((string) preg_replace('/\s+/u', ' ', $teks));
        if (mb_strlen($teks) <= $maks) {
            return $teks;
        }

        return rtrim(mb_substr($teks, 0, max(1, $maks - 1))).'…';
    }

    /** Nilai persen 0..100 dengan 2 desimal. */
    public static function persen(int $benar, int $jumlah): float
    {
        if ($jumlah <= 0) {
            return 0.0;
        }

        return round(100 * $benar / $jumlah, 2);
    }
}
