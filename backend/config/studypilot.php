<?php

/*
| Konfigurasi khusus StudyPilot. Dibaca lewat config('studypilot.xxx').
| Nilai bertanda (ISS-xxx) masih "dalam perancangan" di SRS, jadi dibuat mudah diubah di sini.
*/

return [

    // Teks tetap yang ikut di setiap jawaban AI (SRS: label bantuan belajar).
    'disclaimer' => 'Jawaban AI adalah bantuan belajar dan dapat diperiksa kembali pada materi.',

    // Aturan unggah (SRS 6.1). Ukuran dalam KB.
    'upload' => [
        'disk'               => env('MATERIAL_DISK', 'local'),   // disk PRIVAT, file tidak bisa diakses lewat URL publik
        'path'               => 'materials',                     // {disk}/materials/{user_id}/{uuid}.{ext}
        'document_ext'       => ['pdf', 'doc', 'docx', 'ppt', 'pptx'],
        'image_ext'          => ['jpg', 'jpeg', 'png'],
        'max_document_kb'    => 20 * 1024,   // 20 MB per dokumen, 1 dokumen per unggah
        'max_image_kb'       => 5 * 1024,    // 5 MB per gambar
        'max_images'         => 5,           // maks 5 gambar per unggah
        'max_total_image_kb' => 25 * 1024,   // total gambar 25 MB per unggah
        'max_text_chars'     => 200000,      // materi berupa teks langsung
    ],

    // Provider AI kompatibel OpenAI (OpenAI, Groq, Ollama, OpenRouter, dll.). Key HANYA di backend.
    'ai' => [
        'base_url'          => env('AI_BASE_URL'),
        'api_key'           => env('AI_API_KEY'),
        'model'             => env('AI_MODEL'),
        'timeout'           => (int) env('AI_TIMEOUT', 60),
        'temperature'       => (float) env('AI_TEMPERATURE', 0.3),
        'max_context_chars' => 12000,
    ],

    // OCR (ISS-005: pustaka masih ditentukan). Default memakai Tesseract + Poppler (pdftoppm) bila terpasang.
    'ocr' => [
        'tesseract_path' => env('TESSERACT_PATH', 'tesseract'),
        'pdftoppm_path'  => env('PDFTOPPM_PATH', 'pdftoppm'),
        'lang'           => env('OCR_LANG', 'ind+eng'),
        'max_pdf_pages'  => 30,
    ],

    // RAG sederhana (ISS-004): potong teks materi lalu peringkat BM25, tanpa vektor/DB tambahan.
    'rag' => [
        'chunk_size'    => 800,
        'chunk_overlap' => 100,
        'top_k'         => 4,
    ],

    'practice' => [
        'default_count' => 5,
        'min_count'     => 3,
        'max_count'     => 10,
    ],

    'quiz' => [
        'default_count' => 10,
        'min_count'     => 5,
        'max_count'     => 20,
        'levels'        => ['mudah', 'sedang', 'sulit'],
        'default_level' => 'mudah',
    ],

    // Adaptive Learning (ISS-010). Level TIDAK turun; naik bila nilai Quiz terakhir >= promote_threshold.
    'adaptive' => [
        'promote_threshold' => 75,
        'weak_below'        => 60,
        'strong_from'       => 75,
        'last_n'            => 3,
    ],
];
