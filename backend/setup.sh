#!/usr/bin/env bash
# StudyPilot - setup backend Laravel (Linux/macOS/WSL, atau XAMPP Linux)
#
#   bash setup.sh [folder-tujuan]           (bawaan: ../studypilot-api)
#   IMPORT_SQL=1 MYSQL_USER=root bash setup.sh   -> juga mengimpor database/studypilot.sql (MENGHAPUS database lama!)
#
# Prasyarat: PHP >= 8.2 (ext: zip fileinfo mbstring openssl pdo_mysql), Composer, MySQL/MariaDB berjalan.
set -euo pipefail

SUMBER="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TARGET="${1:-$SUMBER/../studypilot-api}"

langkah() { printf '\n==> %s\n' "$1"; }
pastikan() { command -v "$1" >/dev/null 2>&1 || { echo "Perintah '$1' tidak ditemukan." >&2; exit 1; }; }

pastikan php
pastikan composer

if [ "$(php -r 'echo PHP_VERSION_ID;')" -lt 80200 ]; then
  echo "PHP minimal 8.2 (terpasang: $(php -r 'echo PHP_VERSION;'))." >&2
  exit 1
fi
for ext in zip fileinfo mbstring openssl pdo_mysql; do
  php -m | grep -qi "^$ext$" || echo "PERINGATAN: ekstensi PHP '$ext' belum aktif."
done

if [ -e "$TARGET" ]; then
  echo "Folder $TARGET sudah ada. Hapus atau pilih folder lain." >&2
  exit 1
fi

langkah "Membuat proyek Laravel di $TARGET"
composer create-project "laravel/laravel:^12.0" "$TARGET" --prefer-dist --no-interaction
cd "$TARGET"

langkah "Memasang paket: laravel/sanctum, smalot/pdfparser"
composer require "laravel/sanctum:^4.0" smalot/pdfparser --no-interaction

langkah "Menghapus migrasi & factory bawaan (database dikelola lewat database/studypilot.sql)"
rm -f database/migrations/0001_01_01_*.php database/factories/UserFactory.php app/Models/User.php

langkah "Menyalin kode StudyPilot"
for d in app bootstrap config database routes tests; do
  cp -R "$SUMBER/$d" .
done
cp "$SUMBER/.env.studypilot" .env

langkah "Menyiapkan folder file materi (privat) & kunci aplikasi"
mkdir -p storage/app/private/materials
php artisan key:generate --force
composer dump-autoload

if [ "${IMPORT_SQL:-0}" = "1" ]; then
  langkah "Mengimpor database/studypilot.sql"
  mysql -u "${MYSQL_USER:-root}" ${MYSQL_PWD:+-p"$MYSQL_PWD"} < database/studypilot.sql
else
  echo
  echo "Lewati impor SQL. Impor lewat phpMyAdmin atau jalankan ulang dengan IMPORT_SQL=1."
fi

langkah "Selesai"
cat <<EOF
Proyek Laravel: $TARGET
  1. Pastikan MySQL aktif & database/studypilot.sql sudah diimpor.
  2. (Opsional) isi AI_BASE_URL, AI_API_KEY, AI_MODEL di .env.
  3. php artisan serve --host=0.0.0.0 --port=8000
  4. Emulator Android: http://10.0.2.2:8000/api/v1/
  5. Uji logika murni: php tests/logic/run.php
JANGAN menjalankan 'php artisan migrate'.
EOF
