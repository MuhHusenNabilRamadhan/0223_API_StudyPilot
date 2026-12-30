<?php

namespace App\Services;

use App\Models\Aktivitas;
use App\Models\Materi;
use App\Models\MataKuliah;
use App\Models\Percakapan;
use App\Models\Pesan;
use App\Models\Rekomendasi;
use App\Models\User;

/**
 * Rule-Based AI: jawaban disusun dari aturan kata kunci + data belajar mahasiswa. TIDAK memanggil Provider AI.
 */
class RuleEngineService
{
    public const INTENT_SAPAAN = 'sapaan';

    public const INTENT_PROGRES = 'progres';

    public const INTENT_LEMAH = 'lemah';

    public const INTENT_REKOMENDASI = 'rekomendasi';

    public const INTENT_MATERI = 'materi';

    public const INTENT_QUIZ = 'quiz';

    public const INTENT_PRACTICE = 'practice';

    public const INTENT_RIWAYAT = 'riwayat';

    public const INTENT_BANTUAN = 'bantuan';

    public const INTENT_TENTANG = 'tentang';

    public const INTENT_TIDAK_DIKENAL = 'tidak_dikenal';

    public function __construct(private readonly AdaptiveLearningService $adaptif)
    {
    }

    /** Urutan = prioritas (yang spesifik lebih dulu). */
    private const ATURAN = [
        self::INTENT_REKOMENDASI => ['rekomendasi', 'saran', 'belajar apa', 'sebaiknya'],
        self::INTENT_LEMAH => ['lemah', 'kurang', 'perlu', 'ulang'],
        self::INTENT_PROGRES => ['progres', 'progress', 'perkembangan', 'nilai', 'penguasaan'],
        self::INTENT_QUIZ => ['quiz', 'kuis'],
        self::INTENT_PRACTICE => ['practice', 'latihan'],
        self::INTENT_RIWAYAT => ['riwayat', 'terakhir', 'terbaru', 'history', 'aktivitas', 'update', 'baru'],
        self::INTENT_MATERI => ['materi', 'matkul', 'mata kuliah', 'topik', 'upload', 'unggah', 'daftar materi', 'apa saja'],
        self::INTENT_BANTUAN => ['cara', 'bagaimana', 'fitur', 'gimana', 'bantuan', 'help'],
        self::INTENT_TENTANG => [
            'aplikasi apa',
            'ini aplikasi',
            'aplikasi ini',
            'tentang aplikasi',
            'tentang studypilot',
            'apa itu studypilot',
            'studypilot itu apa',
            'fungsi aplikasi',
            'tujuan aplikasi',
            'kegunaan aplikasi',
            'siapa kamu',
            'kamu siapa',
            'siapa kau',
            'kau siapa',
            'kamu apa',
        ],
        self::INTENT_SAPAAN => ['halo', 'hai', 'hi', 'hello', 'selamat', 'pagi', 'siang', 'sore', 'malam', 'assalamualaikum'],
    ];

    public static function deteksiIntent(string $pesan): string
    {
        $teks = mb_strtolower(trim($pesan));
        if ($teks === '') {
            return self::INTENT_TIDAK_DIKENAL;
        }
        $kata = preg_split('/[^\p{L}\p{N}]+/u', $teks, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (self::ATURAN as $intent => $kunci) {
            foreach ($kunci as $k) {
                if (str_contains($k, ' ')) {
                    if (str_contains($teks, $k)) {
                        return $intent;
                    }
                } else {
                    if (in_array($k, $kata, true)) {
                        return $intent;
                    }
                    // Tangkap variasi imbuhan seperti "materinya", "kuisnya", "riwayatku"
                    foreach ($kata as $token) {
                        if (str_starts_with($token, $k) && strlen($k) >= 4) {
                            return $intent;
                        }
                    }
                }
            }
        }

        return self::INTENT_TIDAK_DIKENAL;
    }

    /** Angka satu desimal tanpa ".0" (80.0 -> "80"); null -> "-". */
    public static function angka(?float $n): string
    {
        if ($n === null) {
            return '-';
        }

        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    public static function menuBantuan(): string
    {
        return "Aku bisa membantu berdasarkan data belajarmu di StudyPilot. Coba tanyakan:\n"
            ."• \"Apa saja materinya?\"\n"
            ."• \"Bagaimana progres belajarku?\"\n"
            ."• \"Topik mana yang masih lemah?\"\n"
            ."• \"Apa rekomendasi belajarku?\"\n"
            ."• \"Bagaimana cara mengunggah materi?\"\n"
            ."• \"Apa itu Practice dan Quiz?\"\n"
            ."• \"Apa aktivitas terakhirku?\"";
    }

    /** Jawaban untuk pesan mahasiswa. */
    public function jawab(User $user, string $pesan): string
    {
        return match (self::deteksiIntent($pesan)) {
            self::INTENT_SAPAAN => "Halo, {$user->nama}! Aku asisten belajar StudyPilot.\n\n".self::menuBantuan(),
            self::INTENT_TENTANG => $this->jawabTentang(),
            self::INTENT_PROGRES => $this->jawabProgres($user),
            self::INTENT_LEMAH => $this->jawabLemah($user),
            self::INTENT_REKOMENDASI => $this->jawabRekomendasi($user),
            self::INTENT_MATERI => $this->jawabMateri($user),
            self::INTENT_QUIZ => $this->jawabQuiz($user),
            self::INTENT_PRACTICE => $this->jawabPractice($user),
            self::INTENT_RIWAYAT => $this->jawabRiwayat($user),
            self::INTENT_BANTUAN => $this->jawabCara()."\n\n".self::menuBantuan(),
            default => "Maaf, aku belum paham pertanyaan itu.\n\n".self::menuBantuan(),
        };
    }

    private function jawabTentang(): string
    {
        return "Ini adalah StudyPilot, aplikasi pendukung belajar untuk mahasiswa.\n"
            ."Di StudyPilot kamu bisa:\n"
            ."• Mengelola mata kuliah, topik/pertemuan, dan mengunggah materi (dokumen, gambar, atau teks).\n"
            ."• Bertanya ke AI Contextual langsung berdasarkan isi materi yang sudah siap.\n"
            ."• Berlatih lewat Practice, menguji pemahaman dengan Quiz, serta memantau progres dan rekomendasi belajar.\n"
            ."• Bertanya kepadaku (StudyPilot AI) soal progres, topik lemah, rekomendasi, dan panduan fitur.";
    }

    private function jawabProgres(User $user): string
    {
        $penguasaan = $this->adaptif->penguasaanTopikUser($user->id);
        if ($penguasaan === []) {
            return 'Kamu belum menyelesaikan Quiz, jadi progres belum bisa dihitung. Mulai satu Quiz dari materi yang berstatus siap untuk melihat penguasaan topikmu.';
        }
        $rata = self::angka(array_sum(array_column($penguasaan, 'tingkat_penguasaan')) / count($penguasaan));
        $baris = array_map(
            static fn (array $p) => '• '.$p['topik_nama'].': '.$p['tingkat_penguasaan'].' ('.str_replace('_', ' ', (string) $p['status_penguasaan']).')',
            array_slice($penguasaan, 0, 6)
        );

        return "Rata-rata penguasaan topikmu saat ini $rata.\n".implode("\n", $baris);
    }

    private function jawabLemah(User $user): string
    {
        $lemah = array_values(array_filter(
            $this->adaptif->penguasaanTopikUser($user->id),
            static fn (array $p) => $p['status_penguasaan'] !== 'dikuasai'
        ));
        if ($lemah === []) {
            $ada = $this->adaptif->penguasaanTopikUser($user->id) !== [];

            return $ada
                ? 'Semua topik yang sudah kamu kerjakan berstatus dikuasai. Pertahankan, dan coba tingkat kesulitan berikutnya.'
                : 'Belum ada data Quiz untuk menentukan topik yang lemah. Selesaikan satu Quiz terlebih dahulu.';
        }
        $baris = array_map(
            static fn (array $p) => '• '.$p['topik_nama'].' ('.$p['tingkat_penguasaan'].') - saran: Practice lalu Quiz tingkat '.$p['tingkat_kesulitan_berikutnya'],
            array_slice($lemah, 0, 6)
        );

        return "Topik yang perlu diperhatikan:\n".implode("\n", $baris);
    }

    private function jawabRekomendasi(User $user): string
    {
        $rek = Rekomendasi::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
        if ($rek->isEmpty()) {
            return 'Belum ada rekomendasi. Rekomendasi muncul setelah kamu menyelesaikan Quiz. Unggah materi, pelajari, lalu coba Quiz.';
        }

        return "Rekomendasi belajar untukmu:\n".$rek->map(static fn ($r) => '• '.$r->isi_rekomendasi)->implode("\n");
    }

    private function jawabMateri(User $user): string
    {
        $mk = MataKuliah::milikUser($user->id)->count();
        $total = Materi::milikUser($user->id)->count();
        $siap = Materi::milikUser($user->id)->where('status_pemrosesan', Materi::SIAP)->count();
        $gagal = Materi::milikUser($user->id)->where('status_pemrosesan', Materi::GAGAL)->count();

        if ($total === 0) {
            return 'Kamu belum punya materi. Buka tab Materi, tambahkan mata kuliah dan topik, lalu unggah dokumen (PDF, DOC, DOCX, PPT, PPTX), gambar (JPG, PNG), atau tulis teks langsung.';
        }

        $daftarMateri = Materi::milikUser($user->id)
            ->with('topik.mataKuliah')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $baris = $daftarMateri->map(static function (Materi $m): string {
            $topik = $m->topik?->nama_topik ?? 'tanpa topik';
            $mkNama = $m->topik?->mataKuliah?->nama_mk;
            $infoMk = $mkNama ? " ({$mkNama})" : '';
            $status = str_replace('_', ' ', (string) $m->status_pemrosesan);

            return "• {$m->judul_materi} — Topik: {$topik}{$infoMk} [{$status}]";
        });

        $teks = "Kamu punya $mk mata kuliah dan $total materi ($siap siap dipakai):\n".$baris->implode("\n");
        if ($gagal > 0) {
            $teks .= "\n\n$gagal materi gagal diproses — buka detail materi lalu pilih proses ulang.";
        }

        return $teks;
    }

    private function jawabQuiz(User $user): string
    {
        $selesai = Aktivitas::milikUser($user->id)->where('jenis_aktivitas', Aktivitas::QUIZ)->where('status', Aktivitas::SELESAI)->count();

        return "Quiz adalah evaluasi bernilai: semua soal dijawab dulu, baru dinilai, dan hasilnya memengaruhi penguasaan topik serta tingkat kesulitan berikutnya. Kamu sudah menyelesaikan $selesai Quiz.";
    }

    private function jawabPractice(User $user): string
    {
        $selesai = Aktivitas::milikUser($user->id)->where('jenis_aktivitas', Aktivitas::PRACTICE)->where('status', Aktivitas::SELESAI)->count();

        return "Practice adalah latihan santai: kamu langsung melihat benar/salah dan pembahasan setiap soal, tanpa memengaruhi penguasaan topik. Kamu sudah menyelesaikan $selesai Practice.";
    }

    private function jawabRiwayat(User $user): string
    {
        $akt = Aktivitas::milikUser($user->id)->with('topik')->orderByDesc('waktu_mulai')->orderByDesc('id')->limit(5)->get();
        if ($akt->isEmpty()) {
            return 'Belum ada aktivitas belajar. Mulai dengan Practice atau Quiz dari materi yang sudah siap.';
        }
        $baris = $akt->map(static function (Aktivitas $a): string {
            $nilai = $a->nilai !== null ? ', nilai '.round($a->nilai, 1) : '';

            return '• '.ucfirst($a->jenis_aktivitas).' - '.($a->topik?->nama_topik ?? 'tanpa topik').' ('.str_replace('_', ' ', $a->status).$nilai.')';
        });
        $teks = "Aktivitas terakhirmu:\n".$baris->implode("\n");

        // Ringkasan percakapan Contextual terbaru (FR-065)
        $ctx = Percakapan::where('user_id', $user->id)->where('jenis_ai', Percakapan::CONTEXTUAL)->with('materi')->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($ctx !== null) {
            $tanya = Pesan::where('percakapan_id', $ctx->id)->where('peran', 'mahasiswa')->orderByDesc('id')->value('isi');
            $teks .= "\n\nPercakapan AI Contextual terbaru: materi \"".($ctx->materi?->judul_materi ?? 'tanpa materi').'"'
                .($tanya ? ', terakhir kamu bertanya "'.\App\Support\Format::ringkas((string) $tanya, 80).'".' : '.');
        }

        return $teks;
    }

    private function jawabCara(): string
    {
        return "Alur belajar di StudyPilot:\n1. Tambahkan mata kuliah dan topik (tab Materi).\n2. Unggah materi, tunggu sampai berstatus siap.\n3. Tanya AI Contextual tentang isi materi.\n4. Latihan dengan Practice, lalu uji dengan Quiz.\n5. Lihat progres dan rekomendasi di Beranda.";
    }
}