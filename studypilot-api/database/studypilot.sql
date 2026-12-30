-- =====================================================================
--  StudyPilot — database untuk XAMPP (MariaDB/MySQL)
--  Sesuai RAT (10 tabel) + personal_access_tokens (Laravel Sanctum)
--
--  PERINGATAN: file ini MENGHAPUS database `studypilot` lama lalu membuatnya
--  ulang dari nol. Jangan diimpor ulang kalau sudah ada data yang ingin disimpan.
--
--  Perbaikan terhadap RAT awal (catat di SRS / ERD / RAT):
--   1. users.nama           VARCHAR(30) -> VARCHAR(100)
--   2. materi.catatan_pemrosesan TEXT NULL     (FR-052: info materi gagal diproses)
--   3. pesan.bersumber_materi    TINYINT(1) NULL (FR-066 / NFR-008: penanda jawaban
--                                                 yang tidak bersumber dari materi)
--   4. aktivitas.analisis        TEXT NULL     (FR-081: analisis hasil pengerjaan)
--
--  Cara pakai: phpMyAdmin > tab SQL > tempel seluruh isi > Kirim,
--  atau tab Import > pilih file ini.
-- =====================================================================

DROP DATABASE IF EXISTS studypilot;
CREATE DATABASE studypilot
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE studypilot;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. users
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT          NOT NULL AUTO_INCREMENT,
  nama          VARCHAR(100) NOT NULL,
  program_studi VARCHAR(50)  NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NULL     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. mata_kuliah
-- ---------------------------------------------------------------------
CREATE TABLE mata_kuliah (
  id         INT          NOT NULL AUTO_INCREMENT,
  user_id    INT          NOT NULL,
  kode_mk    VARCHAR(20)  NULL,
  nama_mk    VARCHAR(150) NOT NULL,
  deskripsi  TEXT         NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NULL     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mk_user (user_id),
  CONSTRAINT fk_mk_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. topik (Pertemuan/Topik)
-- ---------------------------------------------------------------------
CREATE TABLE topik (
  id             INT          NOT NULL AUTO_INCREMENT,
  mata_kuliah_id INT          NOT NULL,
  nama_topik     VARCHAR(150) NOT NULL,
  pertemuan_ke   INT          NULL,
  deskripsi      TEXT         NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NULL     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_topik_mk (mata_kuliah_id),
  CONSTRAINT fk_topik_mk FOREIGN KEY (mata_kuliah_id)
    REFERENCES mata_kuliah (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. materi
-- ---------------------------------------------------------------------
CREATE TABLE materi (
  id                 INT          NOT NULL AUTO_INCREMENT,
  topik_id           INT          NOT NULL,
  judul_materi       VARCHAR(150) NOT NULL,
  nama_file          VARCHAR(255) NOT NULL,
  format_file        VARCHAR(10)  NOT NULL,
  ukuran_file        BIGINT       NOT NULL,
  lokasi_file        VARCHAR(500) NOT NULL,
  status_pemrosesan  ENUM('menunggu','diproses','siap','gagal') NOT NULL DEFAULT 'menunggu',
  catatan_pemrosesan TEXT         NULL,
  teks_hasil         LONGTEXT     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NULL     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_materi_lokasi (lokasi_file),
  KEY idx_materi_topik (topik_id),
  KEY idx_materi_status (status_pemrosesan),
  CONSTRAINT fk_materi_topik FOREIGN KEY (topik_id)
    REFERENCES topik (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. percakapan (riwayat Rule-Based AI & Contextual AI)
--    materi_id NULL untuk Rule-Based AI; SET NULL agar riwayat tidak hilang
-- ---------------------------------------------------------------------
CREATE TABLE percakapan (
  id         INT          NOT NULL AUTO_INCREMENT,
  user_id    INT          NOT NULL,
  materi_id  INT          NULL,
  jenis_ai   ENUM('rule_based','contextual') NOT NULL,
  judul      VARCHAR(150) NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_perc_user (user_id),
  KEY idx_perc_materi (materi_id),
  CONSTRAINT fk_perc_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_perc_materi FOREIGN KEY (materi_id)
    REFERENCES materi (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. pesan
-- ---------------------------------------------------------------------
CREATE TABLE pesan (
  id               INT        NOT NULL AUTO_INCREMENT,
  percakapan_id    INT        NOT NULL,
  peran            ENUM('mahasiswa','ai') NOT NULL,
  isi              TEXT       NOT NULL,
  bersumber_materi TINYINT(1) NULL,
  created_at       DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pesan_perc (percakapan_id),
  CONSTRAINT fk_pesan_perc FOREIGN KEY (percakapan_id)
    REFERENCES percakapan (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. aktivitas (sesi Practice / Quiz = riwayat + evaluasi)
--    topik_id / materi_id NULL + SET NULL agar riwayat evaluasi tetap ada
-- ---------------------------------------------------------------------
CREATE TABLE aktivitas (
  id                INT          NOT NULL AUTO_INCREMENT,
  user_id           INT          NOT NULL,
  topik_id          INT          NULL,
  materi_id         INT          NULL,
  jenis_aktivitas   ENUM('practice','quiz') NOT NULL,
  tingkat_kesulitan ENUM('mudah','sedang','sulit') NULL,
  status            ENUM('berlangsung','selesai','gagal','tidak_dihitung') NOT NULL DEFAULT 'berlangsung',
  nilai             DECIMAL(5,2) NULL,
  analisis          TEXT         NULL,
  waktu_mulai       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  waktu_selesai     DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_akt_user (user_id),
  KEY idx_akt_topik (topik_id),
  KEY idx_akt_materi (materi_id),
  KEY idx_akt_riwayat (user_id, jenis_aktivitas, waktu_mulai),
  CONSTRAINT fk_akt_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_akt_topik FOREIGN KEY (topik_id)
    REFERENCES topik (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_akt_materi FOREIGN KEY (materi_id)
    REFERENCES materi (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. soal
-- ---------------------------------------------------------------------
CREATE TABLE soal (
  id                INT          NOT NULL AUTO_INCREMENT,
  aktivitas_id      INT          NOT NULL,
  nomor_urut        INT          NOT NULL,
  teks_soal         TEXT         NOT NULL,
  opsi_jawaban      JSON         NULL,
  kunci_jawaban     VARCHAR(255) NOT NULL,
  pembahasan        TEXT         NULL,
  tingkat_kesulitan ENUM('mudah','sedang','sulit') NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_soal_urut (aktivitas_id, nomor_urut),
  CONSTRAINT fk_soal_akt FOREIGN KEY (aktivitas_id)
    REFERENCES aktivitas (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. jawaban (satu jawaban per soal)
-- ---------------------------------------------------------------------
CREATE TABLE jawaban (
  id                INT          NOT NULL AUTO_INCREMENT,
  soal_id           INT          NOT NULL,
  jawaban_mahasiswa VARCHAR(255) NOT NULL,
  benar             TINYINT(1)   NOT NULL,
  feedback          TEXT         NULL,
  dijawab_pada      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_jawaban_soal (soal_id),
  CONSTRAINT fk_jawaban_soal FOREIGN KEY (soal_id)
    REFERENCES soal (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. rekomendasi
-- ---------------------------------------------------------------------
CREATE TABLE rekomendasi (
  id                      INT          NOT NULL AUTO_INCREMENT,
  user_id                 INT          NOT NULL,
  topik_id                INT          NULL,
  materi_id               INT          NULL,
  isi_rekomendasi         TEXT         NOT NULL,
  tingkat_kesulitan_saran ENUM('mudah','sedang','sulit') NULL,
  tingkat_penguasaan      DECIMAL(5,2) NULL,
  created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rek_user (user_id),
  KEY idx_rek_topik (topik_id),
  KEY idx_rek_materi (materi_id),
  CONSTRAINT fk_rek_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rek_topik FOREIGN KEY (topik_id)
    REFERENCES topik (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rek_materi FOREIGN KEY (materi_id)
    REFERENCES materi (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabel token Laravel Sanctum (login Bearer token) — bukan bagian RAT
-- ---------------------------------------------------------------------
CREATE TABLE personal_access_tokens (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tokenable_type VARCHAR(255)    NOT NULL,
  tokenable_id   BIGINT UNSIGNED NOT NULL,
  name           TEXT            NOT NULL,
  token          VARCHAR(64)     NOT NULL,
  abilities      TEXT            NULL,
  last_used_at   TIMESTAMP       NULL DEFAULT NULL,
  expires_at     TIMESTAMP       NULL DEFAULT NULL,
  created_at     TIMESTAMP       NULL DEFAULT NULL,
  updated_at     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY personal_access_tokens_token_unique (token),
  KEY personal_access_tokens_tokenable_type_tokenable_id_index (tokenable_type, tokenable_id),
  KEY personal_access_tokens_expires_at_index (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- DATA CONTOH (opsional, untuk tes login)
-- email: mahasiswa@studypilot.test   password: password123
-- ---------------------------------------------------------------------
INSERT INTO users (nama, program_studi, email, password_hash) VALUES
('Mahasiswa Uji', 'Informatika', 'mahasiswa@studypilot.test',
 '$2y$12$50qnzbdpUuuTqxupr3Tj9uhQUUpE3X/hB2Bwp9cNf5gcZp7m/5QB.');

INSERT INTO mata_kuliah (user_id, kode_mk, nama_mk, deskripsi) VALUES
(1, 'IF101', 'Pemrograman Mobile', 'Android native dengan Kotlin dan Jetpack Compose');

INSERT INTO topik (mata_kuliah_id, nama_topik, pertemuan_ke, deskripsi) VALUES
(1, 'Pengantar Jetpack Compose', 1, 'Composable, state, dan layout dasar');
