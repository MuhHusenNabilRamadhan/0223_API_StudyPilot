# StudyPilot — Backend (Laravel + MySQL XAMPP)

Folder ini adalah **overlay** (hanya kode StudyPilot) yang ditempelkan ke proyek Laravel baru oleh `setup.ps1` / `setup.sh`.
Server berjalan di **port 8000** (`php artisan serve`), database memakai **MySQL bawaan XAMPP**.

## 1. Prasyarat
- XAMPP (modul **MySQL** di-Start). PHP ≥ 8.2 dan Composer ada di PATH (`C:\xampp\php`).
- Ekstensi PHP aktif di `php.ini`: `zip`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`.
- Unggah materi sampai 20 MB: di `php.ini` set `upload_max_filesize = 25M`, `post_max_size = 30M`
  (server `artisan serve` memakai php.ini CLI — cek dengan `php --ini`).
- (Opsional) OCR untuk gambar/PDF hasil scan: **Tesseract OCR** (+ paket bahasa `ind`) dan **Poppler** (`pdftoppm`).
  Tanpa OCR, file berteks tetap diproses; gambar/scan akan berstatus `gagal` dengan catatan yang jelas.

## 2. Pemasangan cepat (Windows)
```powershell
cd backend
powershell -ExecutionPolicy Bypass -File .\setup.ps1 -ImportSql
```
`-ImportSql` mengimpor `database\studypilot.sql` (**menghapus database `studypilot` lama**).
Tanpa opsi itu, impor lewat phpMyAdmin → tab *Import* → pilih `database/studypilot.sql`.
Linux/macOS/WSL: `IMPORT_SQL=1 bash setup.sh`.

## 3. Pemasangan manual (yang dilakukan skrip)
1. `composer create-project laravel/laravel studypilot-api`
2. `composer require laravel/sanctum smalot/pdfparser`
3. Hapus `database/migrations/0001_01_01_*`, `database/factories/UserFactory.php`, `app/Models/User.php`
4. Salin `app/ bootstrap/ config/ database/ routes/ tests/` dari folder ini (timpa), salin `.env.studypilot` → `.env`
5. `mkdir storage/app/private/materials` · `php artisan key:generate`
6. **Jangan** `php artisan migrate` — tabel dibuat oleh `studypilot.sql` (termasuk `personal_access_tokens`).

## 4. Menjalankan
```bash
php artisan serve --host=0.0.0.0 --port=8000
```
| Klien | BASE_URL |
|---|---|
| Emulator Android | `http://10.0.2.2:8000/api/v1/` |
| HP asli (satu Wi-Fi) | `http://IP-LAPTOP:8000/api/v1/` (izinkan port 8000 di Windows Firewall) |

Cek cepat: `curl http://localhost:8000/up` → 200.
Registrasi uji: `POST /api/v1/auth/register` JSON `{nama,program_studi,email,password,password_confirmation}`.

> Catatan: `artisan serve` memproses materi **setelah** respons dikirim, tetapi server bawaan PHP baru melepas koneksi saat selesai,
> jadi unggah dokumen besar/OCR bisa terasa lama. Aplikasi Android memakai timeout baca yang longgar untuk itu.

## 5. Provider AI (Contextual AI, Practice, Quiz)
Isi di `.env` (kompatibel OpenAI — OpenAI, Groq, OpenRouter, Ollama, dll.):
```
AI_BASE_URL=https://api.openai.com/v1
AI_API_KEY=sk-...
AI_MODEL=gpt-4o-mini
```
Kosong → endpoint terkait membalas **503** *"Layanan AI sedang tidak dapat diakses."*; **Rule-Based AI tetap jalan** (tanpa AI).
Key hanya di backend, tidak pernah dikirim ke Android dan tidak dicatat di log.

## 6. Struktur
```
app/Http/Controllers/Api/V1   Auth, Profile, Course, Topic, Material, Processing, Dashboard,
                              RuleBasedChat, ContextualChat, Conversation, Practice, Quiz, Evaluation
app/Http/Requests             validasi (pesan Bahasa Indonesia)
app/Http/Resources            bentuk JSON (teks_hasil & lokasi_file tidak pernah dikirim)
app/Models                    10 tabel RAT
app/Services                  AiProvider, Rag (BM25), DocumentProcessing, FileStorage,
                              RuleEngine, QuestionGenerator, AdaptiveLearning
app/Jobs/ProcessMaterialJob   menunggu → diproses → siap | gagal
app/Support                   ApiResponse (envelope), Format
bootstrap/app.php             penanganan error JSON seragam (401/404/422/503/500)
config/studypilot.php         batas unggah, AI, OCR, RAG, aturan adaptif (nilai ISS dapat diubah di sini)
database/studypilot.sql       skema 10 tabel + personal_access_tokens
routes/api.php                semua endpoint /api/v1
tests/logic                   uji logika murni:  php tests/logic/run.php
```

## 7. Format respons
Sukses `{"success":true,"message":"…","data":…}` · Gagal `{"success":false,"message":"…","errors":{…}|null}`.
Data milik pengguna lain selalu dijawab **404** *"Data tidak ditemukan atau tidak dapat diakses."*.

## 8. Perbedaan dari RAT awal
`users.nama` 30→100; kolom baru `materi.catatan_pemrosesan`, `pesan.bersumber_materi`, `aktivitas.analisis`;
`percakapan/aktivitas/rekomendasi` → `materi/topik` memakai `ON DELETE SET NULL` (riwayat tidak hilang saat materi dihapus);
tabel tambahan `personal_access_tokens` (Sanctum). Endpoint tambahan: `GET topics`, `GET materials`,
`DELETE conversations/{id}`, `POST quiz/{id}/abort`.
