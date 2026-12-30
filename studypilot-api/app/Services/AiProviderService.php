<?php

namespace App\Services;

use App\Exceptions\AiUnavailableException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiProviderService
{
    public const PESAN_TIDAK_TERSEDIA =
        'Layanan AI sedang tidak dapat diakses. Silakan coba lagi.';

    /**
     * Memanggil Gemini Native API generateContent.
     *
     * @param array<int, array{role:string,content:string}> $messages
     * @param array<string, mixed> $opsi
     */
    public function chat(array $messages, array $opsi = []): string
    {
        $baseUrl = trim((string) config('studypilot.ai.base_url', ''));
        $apiKey = trim((string) config('studypilot.ai.api_key', ''));
        $model = trim((string) config('studypilot.ai.model', ''));

        if ($baseUrl === '' || $apiKey === '' || $model === '') {
            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        $hasilKonversi = self::konversiPesan($messages);

        if ($hasilKonversi['contents'] === []) {
            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        $payload = [
            'contents' => $hasilKonversi['contents'],
            'generationConfig' => [
                'temperature' => (float) (
                    $opsi['temperature']
                    ?? config('studypilot.ai.temperature', 0.3)
                ),
            ],
        ];

        if ($hasilKonversi['systemInstruction'] !== null) {
            $payload['systemInstruction'] =$hasilKonversi['systemInstruction'];
        }

        if (isset($opsi['max_tokens'])) {$payload['generationConfig']['maxOutputTokens'] =
                (int) $opsi['max_tokens'];
        }

        if (
            isset($opsi['response_format'])
            && is_array($opsi['response_format'])
        ) {
            $tipe =$opsi['response_format']['type'] ?? null;

            if ($tipe === 'json_object') {$payload['generationConfig']['responseMimeType'] =
                    'application/json';
            }
        }

        try {
            $respons = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(25)
                ->post(
                    self::bangunUrl($baseUrl, $model),$payload
                );
        } catch (\Throwable $e) {
            Log::warning(
                'Permintaan ke Gemini API gagal.',
                ['jenis' => get_class($e)]
            );

            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        if (! $respons->successful()) {
            Log::warning(
                'Gemini API mengembalikan status gagal.',
                [
                    'status' => $respons->status(),
                    'model' => $model,
                ]
            );

            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        $json =$respons->json();

        if (! is_array($json)) {
            Log::warning('Respons Gemini bukan JSON yang valid.');

            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        $teks = self::ambilTeksRespons($json);

        if ($teks === null) {
            Log::warning(
                'Respons Gemini tidak berisi teks jawaban.',
                [
                    'model' => $model,
                    'finish_reason' =>
                        $json['candidates'][0]['finishReason'] ?? null,
                ]
            );

            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        return $teks;
    }

    /**
     * Memanggil Gemini dan mengurai hasil JSON.
     *
     * @param array<int, array{role:string,content:string}> $messages
     * @return array<mixed>
     */
    public function chatJson(array $messages): array
    {
        $teks = $this->chat($messages, [
            'temperature' => 0.2,
            'response_format' => [
                'type' => 'json_object',
            ],
        ]);

        $hasil = self::ekstrakJson($teks);

        if ($hasil === null) {
            Log::warning(
                'Jawaban Gemini bukan JSON yang valid.'
            );

            throw new AiUnavailableException(
                self::PESAN_TIDAK_TERSEDIA
            );
        }

        return $hasil;
    }

    /**
     * Mengubah format pesan aplikasi menjadi format Gemini.
     *
     * system    -> systemInstruction
     * assistant -> model
     * user      -> user
     *
     * @param array<int, array{role:string,content:string}> $messages
     * @return array{
     *     systemInstruction: array|null,
     *     contents: array
     * }
     */
    public static function konversiPesan(array $messages): array
    {
        $instruksiSistem = [];$contents = [];

        foreach ($messages as $message) {$role = strtolower(
                trim((string) ($message['role'] ?? 'user'))
            );

            $content = trim(
                (string) ($message['content'] ?? '')
            );

            if ($content === '') {
                continue;
            }

            if ($role === 'system' || $role === 'developer') {$instruksiSistem[] = [
                    'text' => $content,
                ];

                continue;
            }

            $roleGemini = in_array($role,
                ['assistant', 'model', 'ai'],
                true
            ) ? 'model' : 'user';

            $bagian = [
                'text' => $content,
            ];

            $indeksTerakhir = count($contents) - 1;

            // Gabungkan pesan berurutan dengan role yang sama.
            if (
                $indeksTerakhir >= 0 &&$contents[$indeksTerakhir]['role'] ===$roleGemini
            ) {
                $contents[$indeksTerakhir]['parts'][] =$bagian;
            } else {
                $contents[] = [
                    'role' => $roleGemini,
                    'parts' => [$bagian],
                ];
            }
        }

        return [
            'systemInstruction' => $instruksiSistem === []
                ? null
                : ['parts' => $instruksiSistem],
            'contents' => $contents,
        ];
    }

    /**
     * Membentuk URL Gemini Native API.
     */
    public static function bangunUrl(
        string $baseUrl,
        string $model
    ): string {
        return rtrim(trim($baseUrl), '/')
            . '/models/'
            . rawurlencode(trim($model))
            . ':generateContent';
    }

    /**
     * Mengambil teks jawaban dari respons Gemini.
     */
    public static function ambilTeksRespons(array $json): ?string
    {
        $parts =$json['candidates'][0]['content']['parts'] ?? null;

        if (! is_array($parts)) {
            return null;
        }

        $teks = [];

        foreach ($parts as$part) {
            if (
                is_array($part)
                && isset($part['text'])
                && is_string($part['text'])
            ) {
                $teks[] =$part['text'];
            }
        }

        $hasil = trim(
            self::buangBlokPikiran(implode("\n", $teks))
        );

        return $hasil === '' ? null : $hasil;
    }

    /**
     * Menghapus blok pemikiran jika model menghasilkannya.
     */
    public static function buangBlokPikiran(string $teks): string
    {
        return (string) preg_replace(
            '#<think>.*?</think>#si',
            '',
            $teks
        );
    }

    /**
     * Mengambil JSON pertama yang valid dari teks.
     *
     * @return array<mixed>|null
     */
    public static function ekstrakJson(string $teks): ?array
    {
        $t = trim(self::buangBlokPikiran($teks));

        if ($t === '') {
            return null;
        }

        if (preg_match_all('/```[a-zA-Z]*\s*(.*?)```/s', $t,$cocok)) {
            foreach ($cocok[1] as$isiFence) {
                $hasil = self::parseDariPertama(trim($isiFence));

                if ($hasil !== null) {
                    return $hasil;
                }
            }
        }

        $t = (string) preg_replace(
            '/```[a-zA-Z]*/',
            '',
            $t
        );

        return self::parseDariPertama($t);
    }

    /**
     * Mencari objek atau array JSON dalam teks.
     *
     * @return array<mixed>|null
     */
    private static function parseDariPertama(string $teks): ?array
    {
        $panjang = strlen($teks);
        $pos = 0;

        while ($pos < $panjang) {
            $a = strpos($teks, '{', $pos);
            $b = strpos($teks, '[', $pos);

            if ($a === false && $b === false) {
                return null;
            }

            $mulai = $a === false
                ? $b
                : ($b === false ? $a : min($a, $b));

            $akhir = self::akhirSeimbang($teks, $mulai);

            if ($akhir !== null) {
                $dekode = json_decode(
                    substr($teks, $mulai, $akhir - $mulai + 1),
                    true
                );

                if (is_array($dekode)) {
                    return $dekode;
                }
            }

            $pos = $mulai + 1;
        }

        return null;
    }

    /**
     * Menentukan akhir objek atau array JSON.
     */
    private static function akhirSeimbang(
        string $teks,
        int $mulai
    ): ?int {
        $panjang = strlen($teks);
        $kedalaman = 0;
        $dalamString = false;
        $lolos = false;

        for ($i = $mulai; $i < $panjang; $i++) {
            $karakter = $teks[$i];

            if ($dalamString) {
                if ($lolos) {
                    $lolos = false;
                } elseif ($karakter === '\\') {
                    $lolos = true;
                } elseif ($karakter === '"') {
                    $dalamString = false;
                }

                continue;
            }

            if ($karakter === '"') {
                $dalamString = true;
            } elseif (
                $karakter === '{'
                || $karakter === '['
            ) {
                $kedalaman++;
            } elseif (
                $karakter === '}'
                || $karakter === ']'
            ) {
                $kedalaman--;

                if ($kedalaman === 0) {
                    return $i;
                }
            }
        }

        return null;
    }
}