<#
  StudyPilot - setup backend Laravel (Windows + XAMPP)

  Jalankan dari folder ini (folder "backend" berisi app, bootstrap, config, database, routes, tests):
      powershell -ExecutionPolicy Bypass -File .\setup.ps1
  Opsi:
      -Target    folder proyek Laravel yang akan dibuat   (bawaan: ..\studypilot-api)
      -ImportSql impor database\studypilot.sql ke MySQL XAMPP (MENGHAPUS database studypilot lama!)
      -MysqlBin  lokasi mysql.exe XAMPP                   (bawaan: C:\xampp\mysql\bin\mysql.exe)

  Prasyarat: PHP >= 8.2 (dari XAMPP: aktifkan ekstensi zip, fileinfo, mbstring, openssl, pdo_mysql) dan Composer.
#>
param(
    [string]$Target = (Join-Path (Split-Path -Parent $PSScriptRoot) 'studypilot-api'),
    [switch]$ImportSql,
    [string]$MysqlBin = 'C:\xampp\mysql\bin\mysql.exe'
)

$ErrorActionPreference = 'Stop'
$Sumber = $PSScriptRoot

function Langkah($teks) { Write-Host "`n==> $teks" -ForegroundColor Cyan }
function Pastikan($perintah) {
    if (-not (Get-Command $perintah -ErrorAction SilentlyContinue)) {
        throw "Perintah '$perintah' tidak ditemukan. Pasang dulu / tambahkan ke PATH (XAMPP: C:\xampp\php)."
    }
}

Pastikan 'php'
Pastikan 'composer'

$v = (php -r 'echo PHP_VERSION_ID;')
if ([int]$v -lt 80200) { throw "PHP minimal 8.2 (terpasang: $(php -r 'echo PHP_VERSION;'))." }

foreach ($ext in 'zip', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql') {
    if (-not ((php -m) -contains $ext)) {
        Write-Warning "Ekstensi PHP '$ext' belum aktif. Buka C:\xampp\php\php.ini, hapus tanda ';' pada extension=$ext, lalu jalankan ulang."
    }
}

if (Test-Path $Target) { throw "Folder $Target sudah ada. Hapus atau pilih -Target lain." }

Langkah "Membuat proyek Laravel di $Target"
composer create-project "laravel/laravel:^12.0" $Target --prefer-dist --no-interaction
Set-Location $Target

Langkah 'Memasang paket: laravel/sanctum, smalot/pdfparser'
composer require "laravel/sanctum:^4.0" smalot/pdfparser --no-interaction

Langkah 'Menghapus migrasi & factory bawaan (database dikelola lewat database/studypilot.sql)'
Get-ChildItem database\migrations -Filter '0001_01_01_*' -ErrorAction SilentlyContinue | Remove-Item -Force
if (Test-Path database\factories\UserFactory.php) { Remove-Item database\factories\UserFactory.php -Force }
if (Test-Path app\Models\User.php) { Remove-Item app\Models\User.php -Force }

Langkah 'Menyalin kode StudyPilot (app, bootstrap, config, database, routes, tests)'
foreach ($d in 'app', 'bootstrap', 'config', 'database', 'routes', 'tests') {
    Copy-Item (Join-Path $Sumber $d) -Destination . -Recurse -Force
}
Copy-Item (Join-Path $Sumber '.env.studypilot') -Destination .env -Force

Langkah 'Menyiapkan folder file materi (privat) & kunci aplikasi'
New-Item -ItemType Directory -Force -Path storage\app\private\materials | Out-Null
php artisan key:generate --force
composer dump-autoload

if ($ImportSql) {
    Langkah 'Mengimpor database\studypilot.sql ke MySQL XAMPP'
    if (-not (Test-Path $MysqlBin)) { throw "mysql.exe tidak ditemukan di $MysqlBin. Pastikan MySQL XAMPP aktif, atau impor lewat phpMyAdmin." }
    cmd /c "`"$MysqlBin`" -u root < database\studypilot.sql"
    if ($LASTEXITCODE -ne 0) { throw 'Impor SQL gagal. Pastikan modul MySQL di XAMPP sudah Start.' }
}
else {
    Write-Host "`nLewati impor SQL. Impor manual lewat phpMyAdmin (tab Import > database\studypilot.sql) atau jalankan ulang dengan -ImportSql." -ForegroundColor Yellow
}

Langkah 'Selesai'
Write-Host @"
Proyek Laravel: $Target

Langkah berikutnya:
  1. Start MySQL di XAMPP Control Panel, impor database\studypilot.sql bila belum.
  2. (Opsional) isi AI_BASE_URL, AI_API_KEY, AI_MODEL di .env untuk Contextual AI / Practice / Quiz.
  3. Jalankan server:   php artisan serve --host=0.0.0.0 --port=8000
  4. Emulator Android memakai  http://10.0.2.2:8000/api/v1/   |  HP asli: http://IP-LAPTOP:8000/api/v1/
  5. Uji logika murni:  php tests\logic\run.php

Catatan: JANGAN menjalankan 'php artisan migrate' (tabel dibuat oleh studypilot.sql).
"@
