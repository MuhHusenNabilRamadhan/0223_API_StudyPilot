<?php

namespace App\Http\Resources;

use App\Models\Aktivitas;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Aktivitas (sesi Practice/Quiz). 'soal' terisi hanya bila relasi 'soal' sudah di-load.
 * Untuk daftar, gunakan Aktivitas::denganHitungan() agar jumlah soal/dijawab/benar tanpa N+1.
 *
 * @mixin \App\Models\Aktivitas
 */
class AktivitasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Aktivitas $a */
        $a = $this->resource;
        $atribut = $a->getAttributes();
        $soalDimuat = $a->relationLoaded('soal');

        $soal = null;
        if ($soalDimuat) {
            $soal = $a->soal->map(static function (Soal $s) use ($a): array {
                $s->setRelation('aktivitas', $a);

                return SoalResource::make($s)->resolve();
            })->values()->all();
        }

        if (array_key_exists('jumlah_soal', $atribut)) {
            $jumlahSoal = (int) $atribut['jumlah_soal'];
        } else {
            $jumlahSoal = $soalDimuat ? $a->soal->count() : (int) Soal::where('aktivitas_id', $a->id)->count();
        }

        if (array_key_exists('jumlah_dijawab', $atribut)) {
            $jumlahDijawab = (int) $atribut['jumlah_dijawab'];
        } else {
            $jumlahDijawab = (int) Jawaban::whereIn('soal_id', Soal::where('aktivitas_id', $a->id)->select('id'))->count();
        }

        if (array_key_exists('jumlah_benar', $atribut)) {
            $jumlahBenar = (int) $atribut['jumlah_benar'];
        } else {
            $jumlahBenar = (int) Jawaban::whereIn('soal_id', Soal::where('aktivitas_id', $a->id)->select('id'))
                ->where('benar', true)->count();
        }

        return [
            'id' => (int) $a->id,
            'jenis_aktivitas' => $a->jenis_aktivitas,
            'tingkat_kesulitan' => $a->tingkat_kesulitan,
            'status' => $a->status,
            'nilai' => $a->nilai === null ? null : (float) $a->nilai,
            'analisis' => $a->getAttribute('analisis'),
            'topik_id' => $a->topik_id === null ? null : (int) $a->topik_id,
            'topik_nama' => $a->topik?->nama_topik,
            'materi_id' => $a->materi_id === null ? null : (int) $a->materi_id,
            'materi_judul' => $a->materi?->judul_materi,
            'mata_kuliah_nama' => $a->topik?->mataKuliah?->nama_mk,
            'jumlah_soal' => $jumlahSoal,
            'jumlah_dijawab' => $jumlahDijawab,
            'jumlah_benar' => $jumlahBenar,
            'waktu_mulai' => Format::tanggal($a->waktu_mulai),
            'waktu_selesai' => Format::tanggal($a->waktu_selesai),
            'soal' => $soal,
        ];
    }
}
