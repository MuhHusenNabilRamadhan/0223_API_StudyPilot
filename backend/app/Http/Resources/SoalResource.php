<?php

namespace App\Http\Resources;

use App\Models\Aktivitas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Soal. Kunci & pembahasan HANYA dibuka bila:
 *   - Practice : soal itu sudah dijawab
 *   - Quiz     : aktivitas sudah selesai
 * Resource ini membaca relasi 'aktivitas' dan 'jawaban' (eager-load di controller agar tanpa N+1).
 *
 * @mixin \App\Models\Soal
 */
class SoalResource extends JsonResource
{
    /** Aturan murni pembukaan kunci (diuji di tests/logic). */
    public static function bukaKunci(?string $jenisAktivitas, ?string $statusAktivitas, bool $sudahDijawab): bool
    {
        if ($jenisAktivitas === Aktivitas::PRACTICE) {
            return $sudahDijawab;
        }

        return $jenisAktivitas === Aktivitas::QUIZ && $statusAktivitas === Aktivitas::SELESAI;
    }

    public function toArray(Request $request): array
    {
        $aktivitas = $this->aktivitas;
        $jawaban = $this->jawaban;
        $buka = self::bukaKunci($aktivitas?->jenis_aktivitas, $aktivitas?->status, $jawaban !== null);

        return [
            'id' => (int) $this->id,
            'nomor_urut' => (int) $this->nomor_urut,
            'teks_soal' => $this->teks_soal,
            'opsi_jawaban' => array_values((array) ($this->opsi_jawaban ?? [])),
            'tingkat_kesulitan' => $this->tingkat_kesulitan,
            'jawaban_mahasiswa' => $jawaban?->jawaban_mahasiswa,
            'benar' => $jawaban === null ? null : (bool) $jawaban->benar,
            'feedback' => $jawaban?->feedback,
            'kunci_jawaban' => $buka ? $this->kunci_jawaban : null,
            'pembahasan' => $buka ? $this->pembahasan : null,
        ];
    }
}
