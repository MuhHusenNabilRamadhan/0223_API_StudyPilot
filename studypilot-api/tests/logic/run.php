<?php

require __DIR__.'/bootstrap.php';

use App\Exceptions\AiUnavailableException;
use App\Http\Resources\SoalResource;
use App\Models\Aktivitas;
use App\Services\AdaptiveLearningService as Adaptif;
use App\Services\AiProviderService;
use App\Services\DocumentProcessingService;
use App\Services\FileStorageService;
use App\Services\QuestionGeneratorService as Soal;
use App\Services\RagService;
use App\Services\RuleEngineService as Aturan;
use App\Support\ApiResponse;
use App\Support\Format;

// ------------------------------------------------------------------ respons
bagian('ApiResponse & Format');
samaDengan(ApiResponse::bentukSukses(['a' => 1], 'ok'), ['success' => true, 'message' => 'ok', 'data' => ['a' => 1]], 'bentuk sukses');
samaDengan(ApiResponse::bentukGagal('x', ['f' => ['y']]), ['success' => false, 'message' => 'x', 'errors' => ['f' => ['y']]], 'bentuk gagal');
samaDengan(ApiResponse::bentukGagal('x'), ['success' => false, 'message' => 'x', 'errors' => null], 'gagal tanpa errors = null');
samaDengan(Format::like('50%_a'), '%50\\%\\_a%', 'LIKE meng-escape % dan _');
samaDengan(Format::persen(3, 4), 75.0, 'persen 3/4');
samaDengan(Format::persen(1, 0), 0.0, 'persen jumlah 0');
samaDengan(Format::ringkas('abc def', 50), 'abc def', 'ringkas pendek');
cek(mb_strlen(Format::ringkas(str_repeat('├⌐', 100), 10)) === 10, 'ringkas UTF-8 tepat 10 karakter');
samaDengan(Format::tanggal(null), null, 'tanggal null');
samaDengan(Format::tanggal(new DateTimeImmutable('2026-12-05 10:11:12')), '2026-12-05 10:11:12', 'tanggal format');

// ------------------------------------------------------------------ RAG
bagian('RagService');
samaDengan(RagService::pecahTeks('   ', 800, 100), [], 'teks kosong -> tanpa potongan');
$panjang = implode(' ', array_fill(0, 600, 'kata'));
$p = RagService::pecahTeks($panjang, 200, 40);
cek(count($p) > 3, 'teks panjang terpotong >3 bagian');
cek(max(array_map('strlen', $p)) <= 200, 'tiap potongan <= ukuran');
$campur = str_repeat('Pengertian basis data relasional. ', 30).str_repeat('Normalisasi memecah tabel agar tidak redundan. ', 30).str_repeat('Indeks mempercepat pencarian data. ', 30);
$pot = RagService::pecahTeks($campur, 300, 50);
$rank = RagService::peringkat($pot, 'apa itu normalisasi tabel', 2);
cek($rank !== [] && str_contains($rank[0]['teks'], 'Normalisasi'), 'peringkat BM25 memilih potongan relevan');
samaDengan(RagService::peringkat($pot, 'zzzxyz qqqwww', 2), [], 'kueri tak relevan -> kosong');
$ctx = RagService::bangunKonteksDariTeks($campur, 'normalisasi', 300, 50, 3, 5000);
cek($ctx['ditemukan'] && str_contains($ctx['konteks'], 'Normalisasi'), 'konteks ditemukan=true');
$ctx2 = RagService::bangunKonteksDariTeks($campur, 'zzzxyz', 300, 50, 3, 5000);
cek(! $ctx2['ditemukan'] && $ctx2['konteks'] !== '', 'konteks tak ditemukan -> awal materi, ditemukan=false');
cek(strlen(RagService::potongKarakter(str_repeat('├⌐', 100), 11)) <= 11, 'potongKarakter aman multibyte');
cek(mb_check_encoding(RagService::potongKarakter(str_repeat('├⌐', 100), 11), 'UTF-8'), 'hasil potong tetap UTF-8 valid');
cek(strlen(RagService::sampelKonteks($campur, 400, 300, 50, 1)) <= 400, 'sampelKonteks patuh batas');
cek(RagService::sampelGabungan(['', '  '], 400, 300, 50) === '', 'sampelGabungan semua kosong');
cek(str_contains(RagService::catatanTidakBersumber('Bab 1'), 'tidak bersumber langsung'), 'catatan tidak bersumber');

// ------------------------------------------------------------------ AI provider (Gemini Native API)
bagian('AiProviderService (Gemini parsing)');

samaDengan(
    AiProviderService::bangunUrl(
        ' https://generativelanguage.googleapis.com/v1beta/ ',
        ' gemini-3.5-flash-lite '
    ),
    'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent',
    'bangun URL Gemini'
);

samaDengan(
    AiProviderService::ambilTeksRespons([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => ' Halo '],
                    ],
                ],
            ],
        ],
    ]),
    'Halo',
    'ambil teks respons Gemini'
);

samaDengan(
    AiProviderService::ambilTeksRespons([
        'candidates' => [],
    ]),
    null,
    'respons Gemini kosong -> null'
);

samaDengan(
    AiProviderService::ambilTeksRespons([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => '<think>x</think>Jawab'],
                    ],
                ],
            ],
        ],
    ]),
    'Jawab',
    'buang think dari respons Gemini'
);

samaDengan(
    AiProviderService::ekstrakJson("Berikut:\n```json\n{\"a\":1}\n```"),
    ['a' => 1],
    'JSON dalam code-fence'
);

samaDengan(
    AiProviderService::ekstrakJson('Hasil {"a":{"b":"}"}} selesai'),
    ['a' => ['b' => '}']],
    'JSON dengan kurung di dalam string'
);

samaDengan(
    AiProviderService::ekstrakJson('tidak ada json'),
    null,
    'bukan JSON -> null'
);

samaDengan(
    AiProviderService::ekstrakJson(''),
    null,
    'JSON kosong -> null'
);

// ------------------------------------------------------------------ adaptif
bagian('AdaptiveLearningService');
samaDengan(Adaptif::hitungPenguasaan([]), null, 'tanpa nilai -> null');
samaDengan(Adaptif::hitungPenguasaan([80]), 80.0, 'satu nilai');
samaDengan(Adaptif::hitungPenguasaan([10, 60, 70, 80]), 70.0, 'rata-rata 3 terakhir');
samaDengan(Adaptif::hitungPenguasaan(['50', '75']), 62.5, 'nilai string dikonversi');
samaDengan(Adaptif::statusPenguasaan(null), null, 'status null');
samaDengan(Adaptif::statusPenguasaan(75.0), 'dikuasai', 'status 75 = dikuasai');
samaDengan(Adaptif::statusPenguasaan(74.99), 'cukup', 'status 74.99 = cukup');
samaDengan(Adaptif::statusPenguasaan(60.0), 'cukup', 'status 60 = cukup');
samaDengan(Adaptif::statusPenguasaan(49.99), 'perlu_perhatian', 'status 49.99 = perlu perhatian');
samaDengan(Adaptif::levelBerikutnya(null, null, 75), 'mudah', 'tanpa riwayat -> mudah');
samaDengan(Adaptif::levelBerikutnya('mudah', 80, 75), 'sedang', 'mudah + 80 -> sedang');
samaDengan(Adaptif::levelBerikutnya('sedang', 75, 75), 'sulit', 'sedang + 75 -> sulit');
samaDengan(Adaptif::levelBerikutnya('sulit', 100, 75), 'sulit', 'sulit tetap sulit');
samaDengan(Adaptif::levelBerikutnya('sedang', 10, 75), 'sedang', 'nilai rendah: level TIDAK turun');
samaDengan(Adaptif::levelBerikutnya('aneh', 90, 75), 'mudah', 'level tak dikenal -> mudah');
cek(str_contains(Adaptif::isiRekomendasi('Normalisasi', 49.0, 'mudah', 'Bab 2'), 'Ulangi materi "Bab 2"'), 'rekomendasi lemah');
cek(str_contains(Adaptif::isiRekomendasi('Normalisasi', 65.0, 'mudah'), 'Practice tambahan'), 'rekomendasi cukup');
cek(str_contains(Adaptif::isiRekomendasi('Normalisasi', 90.0, 'sedang'), 'tingkat sedang'), 'rekomendasi kuat menyebut level berikut');
cek(str_contains(Adaptif::susunAnalisis(80.0, 8, 10, 80.0, 'sedang', 'ERD'), '8 dari 10'), 'analisis memuat skor');

// ------------------------------------------------------------------ rule engine
bagian('RuleEngineService (intent)');
$kasus = [
    'Halo' => Aturan::INTENT_SAPAAN,
    'selamat pagi' => Aturan::INTENT_SAPAAN,
    'Bagaimana progres belajar saya?' => Aturan::INTENT_PROGRES,
    'berapa nilai saya' => Aturan::INTENT_PROGRES,
    'topik apa yang masih lemah' => Aturan::INTENT_LEMAH,
    'Berikan rekomendasi belajar' => Aturan::INTENT_REKOMENDASI,
    'saya harus belajar apa' => Aturan::INTENT_REKOMENDASI,
    'berapa materi yang sudah saya unggah' => Aturan::INTENT_MATERI,
    'mau kuis' => Aturan::INTENT_QUIZ,
    'ada latihan?' => Aturan::INTENT_PRACTICE,
    'riwayat saya' => Aturan::INTENT_RIWAYAT,
    'cara membuat quiz' => Aturan::INTENT_BANTUAN,
    'apa fitur aplikasi ini' => Aturan::INTENT_BANTUAN,
    'xyz' => Aturan::INTENT_TIDAK_DIKENAL,
    '   ' => Aturan::INTENT_TIDAK_DIKENAL,
];

foreach ($kasus as $teks => $intent) {
    samaDengan(Aturan::deteksiIntent($teks), $intent, '"'.trim($teks).'" -> '.$intent);
}

samaDengan(Aturan::angka(null), '-', 'angka null');
samaDengan(Aturan::angka(80.0), '80', 'angka bulat tanpa .0');
samaDengan(Aturan::angka(72.55), '72.6', 'angka satu desimal');

// ------------------------------------------------------------------ generator soal
bagian('QuestionGeneratorService');
$valid = [
    'pertanyaan' => 'Apa itu basis data?',
    'opsi' => ['A. Kumpulan data terstruktur', 'B) Sistem operasi', 'Bahasa pemrograman', 'Perangkat keras'],
    'jawaban_benar' => 'A',
    'pembahasan' => 'Basis data = kumpulan data terstruktur.',
];

$v = Soal::validasi(['soal' => [$valid]], 'mudah');
samaDengan(count($v), 1, 'soal valid diterima');
samaDengan($v[0]['opsi_jawaban'][0], 'Kumpulan data terstruktur', 'awalan "A." dibuang');
samaDengan($v[0]['opsi_jawaban'][1], 'Sistem operasi', 'awalan "B)" dibuang');
samaDengan($v[0]['kunci_jawaban'], 'A', 'kunci A');
samaDengan($v[0]['tingkat_kesulitan'], 'mudah', 'level terbawa');

$rusak = [
    ['pertanyaan' => 'x?', 'opsi' => ['a', 'b', 'c'], 'jawaban_benar' => 'A'],
    ['pertanyaan' => 'x?', 'opsi' => ['a', 'a', 'c', 'd'], 'jawaban_benar' => 'A'],
    ['pertanyaan' => '', 'opsi' => ['a', 'b', 'c', 'd'], 'jawaban_benar' => 'A'],
    ['pertanyaan' => 'x?', 'opsi' => ['a', 'b', 'c', 'd'], 'jawaban_benar' => 'Z'],
    ['pertanyaan' => 'x?', 'opsi' => ['a', '', 'c', 'd'], 'jawaban_benar' => 'A'],
    'bukan array',
];

samaDengan(Soal::validasi(['soal' => $rusak], null), [], 'semua soal rusak dibuang');
samaDengan(count(Soal::validasi(['soal' => array_merge($rusak, [$valid])], null)), 1, 'soal rusak dibuang, valid tetap');
samaDengan(Soal::indeksKunci('c', ['p', 'q', 'r', 's']), 2, 'kunci huruf kecil');
samaDengan(Soal::indeksKunci('B. teks', ['p', 'q', 'r', 's']), 1, 'kunci "B. teks"');
samaDengan(Soal::indeksKunci('Z', ['p', 'q', 'r', 's']), null, 'huruf luar A-D ditolak');
samaDengan(Soal::indeksKunci('s', ['p', 'q', 'r', 's']), 3, 'kunci berupa teks opsi');
samaDengan(Soal::indeksKunci(2, ['p', 'q', 'r', 's']), 2, 'kunci berupa indeks');

$s = [
    'teks_soal' => 'T',
    'opsi_jawaban' => ['p', 'q', 'r', 's'],
    'kunci_jawaban' => 'B',
    'pembahasan' => '',
    'tingkat_kesulitan' => null,
];

$balik = Soal::acakOpsi($s, static fn (array $i): array => array_reverse($i));
samaDengan($balik['opsi_jawaban'], ['s', 'r', 'q', 'p'], 'pengacak balik urutan opsi');
samaDengan($balik['kunci_jawaban'], 'C', 'kunci dipetakan ulang (q kini di C)');

$semuaCocok = true;

for ($i = 0; $i < 200; $i++) {
    $a = Soal::acakOpsi($s);
    $idx = array_search($a['kunci_jawaban'], Soal::HURUF, true);

    $semuaCocok = $semuaCocok
        && $a['opsi_jawaban'][$idx] === 'q'
        && count(array_unique($a['opsi_jawaban'])) === 4;
}

cek($semuaCocok, 'acak acak 200x: kunci selalu menunjuk opsi benar');

$pesan = Soal::susunPesan('isi materi', 5, 'sulit', 'Bab 1');
cek(count($pesan) === 2 && str_contains($pesan[1]['content'], 'isi materi') && str_contains($pesan[1]['content'], '5 soal'), 'prompt memuat materi & jumlah');

// ------------------------------------------------------------------ kunci soal
bagian('Aturan pembukaan kunci (SoalResource)');
cek(! SoalResource::bukaKunci(Aktivitas::PRACTICE, Aktivitas::BERLANGSUNG, false), 'practice belum dijawab: tertutup');
cek(SoalResource::bukaKunci(Aktivitas::PRACTICE, Aktivitas::BERLANGSUNG, true), 'practice sudah dijawab: terbuka');
cek(! SoalResource::bukaKunci(Aktivitas::QUIZ, Aktivitas::BERLANGSUNG, false), 'quiz berlangsung: tertutup');
cek(! SoalResource::bukaKunci(Aktivitas::QUIZ, Aktivitas::TIDAK_DIHITUNG, true), 'quiz dibatalkan: tertutup');
cek(SoalResource::bukaKunci(Aktivitas::QUIZ, Aktivitas::SELESAI, true), 'quiz selesai: terbuka');
cek(! SoalResource::bukaKunci(null, null, true), 'jenis tak dikenal: tertutup');

// ------------------------------------------------------------------ dokumen
bagian('DocumentProcessingService & FileStorageService');

$tmp = sys_get_temp_dir().'/sp_test_'.bin2hex(random_bytes(4));
mkdir($tmp);

$docx = $tmp.'/a.docx';
$z = new ZipArchive();
$z->open($docx, ZipArchive::CREATE);
$z->addFromString(
    'word/document.xml',
    '<w:document><w:body><w:p><w:r><w:t>Halo &amp; selamat</w:t></w:r></w:p><w:p><w:r><w:t>Baris dua</w:t></w:r><w:tab/><w:r><w:t>tab</w:t></w:r></w:p></w:body></w:document>'
);
$z->close();

samaDengan(
    DocumentProcessingService::bersihkanTeks(
        DocumentProcessingService::dariDocx($docx)
    ),
    "Halo & selamat\nBaris dua tab",
    'ekstrak DOCX'
);

$pptx = $tmp.'/a.pptx';
$z = new ZipArchive();
$z->open($pptx, ZipArchive::CREATE);
$z->addFromString(
    'ppt/slides/slide2.xml',
    '<p:sld><a:p><a:r><a:t>Dua</a:t></a:r></a:p></p:sld>'
);
$z->addFromString(
    'ppt/slides/slide1.xml',
    '<p:sld><a:p><a:r><a:t>Satu</a:t></a:r></a:p></p:sld>'
);
$z->close();

samaDengan(
    DocumentProcessingService::dariPptx($pptx),
    "Slide 1\nSatu\n\nSlide 2\nDua",
    'ekstrak PPTX urut slide'
);

file_put_contents($tmp.'/rusak.docx', 'bukan zip');

melempar(
    static fn () => DocumentProcessingService::dariDocx($tmp.'/rusak.docx'),
    RuntimeException::class,
    'DOCX rusak -> RuntimeException'
);

melempar(
    static fn () => DocumentProcessingService::dariPptx($tmp.'/rusak.docx'),
    RuntimeException::class,
    'PPTX rusak -> RuntimeException'
);

file_put_contents(
    $tmp.'/lama.doc',
    str_repeat("\x00\x01", 50)
        . mb_convert_encoding(
            'Teks dokumen Word lama yang cukup panjang',
            'UTF-16LE',
            'UTF-8'
        )
        . str_repeat("\x00", 20)
);

cek(
    str_contains(
        DocumentProcessingService::dariBiner($tmp.'/lama.doc'),
        'Teks dokumen Word lama'
    ),
    'DOC lama: ambil untaian UTF-16'
);

file_put_contents($tmp.'/kosong.doc', str_repeat("\x00", 200));

melempar(
    static fn () => DocumentProcessingService::dariBiner($tmp.'/kosong.doc'),
    RuntimeException::class,
    'DOC tanpa teks -> RuntimeException'
);

samaDengan(
    DocumentProcessingService::bersihkanTeks("a  b\r\n\r\n\r\n\r\nc \t d\x07"),
    "a b\n\nc d",
    'bersihkanTeks'
);

samaDengan(
    DocumentProcessingService::normalisasi("\xEF\xBB\xBFhalo"),
    'halo',
    'BOM dibuang'
);

cek(
    mb_check_encoding(
        DocumentProcessingService::normalisasi("caf\xE9"),
        'UTF-8'
    ),
    'Latin-1 dikonversi ke UTF-8'
);

samaDengan(
    FileStorageService::bersihkanNama('../../etc/passwd'),
    '....etcpasswd',
    'nama file: path traversal dibuang'
);

samaDengan(
    FileStorageService::bersihkanNama(''),
    'materi',
    'nama file kosong'
);

cek(
    mb_strlen(FileStorageService::bersihkanNama(str_repeat('a', 300).'.pdf')) <= 150,
    'nama file dipotong <=150'
);

cek(
    str_ends_with(FileStorageService::bersihkanNama(str_repeat('a', 300).'.pdf'), '.pdf'),
    'ekstensi nama panjang tetap ada'
);

cek(
    preg_match('#^materials/7/[0-9a-f-]{36}\.pdf$#', FileStorageService::bangunLokasi(7, 'PDF')) === 1,
    'lokasi: materials/{user}/{uuid}.ext'
);

foreach (glob($tmp.'/*') as $f) {
    unlink($f);
}

rmdir($tmp);

// ------------------------------------------------------------------ hasil
echo "\n====================\n";
echo 'Lulus : '.$GLOBALS['__lulus']."\n";
echo 'Gagal : '.count($GLOBALS['__gagal'])."\n";

foreach ($GLOBALS['__gagal'] as $g) {
    echo "  - $g\n";
}

exit($GLOBALS['__gagal'] === [] ? 0 : 1);