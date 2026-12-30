<?php

namespace App\Services;

use App\Exceptions\AiUnavailableException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien Provider AI yang kompatibel dengan OpenAI: POST {base_url}/chat/completions.
 * API key hanya dibaca dari konfigurasi (.env) dan TIDAK PERNAH masuk log maupun pesan error.
 */
class AiProviderService
{
    public const PESAN_TIDAK_TERSEDIA = 'Layanan AI sedang tidak dapat diakses. Silakan coba lagi.';

    /**
     * @param  array<int, array{role:string,content:string}>  $messages
     * @param  array<string, mixed>  $opsi  temperature, max_tokens, response_format (opsional)
     */
    public function chat(array $messages, array $opsi = []): string
    {
        $baseUrl = trim((string) config('studypilot.ai.base_url', ''));
        $apiKey = trim((string) config('studypilot.ai.api_key', ''));
        $model = trim((string) config('studypilot.ai.model', ''));

        if ($baseUrl === '' || $apiKey === '' || $model === '') {
            throw new AiUnavailableException(self::PESAN_TIDAK_TERSEDIA);
        }

        $payload = [
            'model' => $model,
            'messages' => array_values($messages),
            'temperature' => (float) ($opsi['temperature'] ?? config('studypilot.ai.temperature', 0.3)),
        ];
        if (isset($opsi['max_tokens'])) {
            $payload['max_tokens'] = (int) $opsi['max_tokens'];
        }
        if (isset($opsi['response_format'])) {
            $payload['response_format'] = $opsi['response_format'];
        }

        try {
            $respons = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout((int) config('studypilot.ai.timeout', 60))
                ->post(self::bangunUrl($baseUrl), $payload);
        } catch (\Throwable $e) {
            // Hanya nama kelas yang dicatat; pesan eksepsi tidak dicatat agar tidak ada risiko kebocoran kredensial.
            Log::warning('Permintaan ke Provider AI gagal.', ['jenis' => get_class($e)]);
            throw new AiUnavailableException(self::PESAN_TIDAK_TERSEDIA);
        }

        if (! $respons->successful()) {
            Log::warning('Provider AI mengembalikan status gagal.', ['status' => $respons->status()]);
            throw new AiUnavailableException(self::PESAN_TIDAK_TERSEDIA);
        }

        $json = $respons->json();
        $teks = is_array($json) ? self::ambilTeksRespons($json) : null;
        if ($teks === null) {
            Log::warning('Respons Provider AI tidak berisi teks jawaban.');
            throw new AiUnavailableException(self::PESAN_TIDAK_TERSEDIA);
        }

        return $teks;
    }

    /**
     * Meminta jawaban lalu mengurai JSON-nya secara tahan banting.
     *
     * @param  array<int, array{role:string,content:string}>  $messages
     * @return array<mixed>
     */
    public function chatJson(array $messages): array
    {
        $teks = $this->chat($messages, ['temperature' => 0.2]);
        $hasil = self::ekstrakJson($teks);
        if ($hasil === null) {
            Log::warning('Jawaban Provider AI bukan JSON yang valid.');
            throw new AiUnavailableException(self::PESAN_TIDAK_TERSEDIA);
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ logika murni

    public static function bangunUrl(string $baseUrl): string
    {
        return rtrim(trim($baseUrl), '/').'/chat/completions';
    }

    /** Ambil teks jawaban dari respons gaya OpenAI; null bila tidak ada. */
    public static function ambilTeksRespons(array $json): ?string
    {
        $isi = $json['choices'][0]['message']['content'] ?? null;

        if (is_array($isi)) {
            $bagian = [];
            foreach ($isi as $b) {
                if (is_array($b) && isset($b['text']) && is_string($b['text'])) {
                    $bagian[] = $b['text'];
                } elseif (is_string($b)) {
                    $bagian[] = $b;
                }
            }
            $isi = implode('', $bagian);
        }

        if (! is_string($isi)) {
            return null;
        }

        $isi = trim(self::buangBlokPikiran($isi));

        return $isi === '' ? null : $isi;
    }

    /** Buang blok <think>...</think> milik model penalaran. */
    public static function buangBlokPikiran(string $teks): string
    {
        return (string) preg_replace('#<think>.*?</think>#si', '', $teks);
    }

    /**
     * Ambil objek/array JSON pertama yang valid dari teks bebas (code-fence, kata pengantar, dll.).
     *
     * @return array<mixed>|null
     */
    public static function ekstrakJson(string $teks): ?array
    {
        $t = trim(self::buangBlokPikiran($teks));
        if ($t === '') {
            return null;
        }

        if (preg_match_all('/```[a-zA-Z]*\s*(.*?)```/s', $t, $cocok)) {
            foreach ($cocok[1] as $isiFence) {
                $hasil = self::parseDariPertama(trim($isiFence));
                if ($hasil !== null) {
                    return $hasil;
                }
            }
        }

        // Fence pembuka tanpa penutup (jawaban terpotong) atau tanpa fence sama sekali.
        $t = (string) preg_replace('/```[a-zA-Z]*/', '', $t);

        return self::parseDariPertama($t);
    }

    /** @return array<mixed>|null */
    private static function parseDariPertama(string $s): ?array
    {
        $panjang = strlen($s);
        $pos = 0;
        while ($pos < $panjang) {
            $a = strpos($s, '{', $pos);
            $b = strpos($s, '[', $pos);
            if ($a === false && $b === false) {
                return null;
            }
            $mulai = $a === false ? $b : ($b === false ? $a : min($a, $b));

            $akhir = self::akhirSeimbang($s, $mulai);
            if ($akhir !== null) {
                $dekode = json_decode(substr($s, $mulai, $akhir - $mulai + 1), true);
                if (is_array($dekode)) {
                    return $dekode;
                }
            }
            $pos = $mulai + 1;
        }

        return null;
    }

    private static function akhirSeimbang(string $s, int $mulai): ?int
    {
        $panjang = strlen($s);
        $kedalaman = 0;
        $dalamString = false;
        $lolos = false;

        for ($i = $mulai; $i < $panjang; $i++) {
            $c = $s[$i];
            if ($dalamString) {
                if ($lolos) {
                    $lolos = false;
                } elseif ($c === '\\') {
                    $lolos = true;
                } elseif ($c === '"') {
                    $dalamString = false;
                }

                continue;
            }
            if ($c === '"') {
                $dalamString = true;
            } elseif ($c === '{' || $c === '[') {
                $kedalaman++;
            } elseif ($c === '}' || $c === ']') {
                $kedalaman--;
                if ($kedalaman === 0) {
                    return $i;
                }
            }
        }

        return null;
    }
}
