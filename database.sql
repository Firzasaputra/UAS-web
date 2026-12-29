CREATE DATABASE IF NOT EXISTS db_laporkampus
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_laporkampus;

-- 1. Tabel pengguna (admin & mahasiswa)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim VARCHAR(20) NULL UNIQUE,
    nama_lengkap VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'mahasiswa') NOT NULL DEFAULT 'mahasiswa',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabel kategori pengaduan
CREATE TABLE IF NOT EXISTS kategori (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(80) NOT NULL UNIQUE,
    deskripsi VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Tabel utama pengaduan
CREATE TABLE IF NOT EXISTS pengaduan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_tiket VARCHAR(20) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    kategori_id INT NOT NULL,
    judul VARCHAR(150) NOT NULL,
    isi_laporan TEXT NOT NULL,
    lokasi VARCHAR(120) NOT NULL,
    bukti_foto VARCHAR(255) NOT NULL,
    bukti_selesai VARCHAR(255) NULL,
    status ENUM('Pending', 'Diproses', 'Selesai') NOT NULL DEFAULT 'Pending',
    visibilitas ENUM('publik', 'privat') NOT NULL DEFAULT 'publik',
    is_anonim TINYINT(1) NOT NULL DEFAULT 0,
    prioritas ENUM('Rendah', 'Sedang', 'Tinggi') NOT NULL DEFAULT 'Sedang',
    tanggapan_admin TEXT NULL,
    diproses_at DATETIME NULL,
    selesai_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE RESTRICT,
    INDEX idx_status (status),
    INDEX idx_visibilitas (visibilitas)
) ENGINE=InnoDB;

-- 4. Tabel relasi dukungan / upvote ("Saya Juga Mengalami")
CREATE TABLE IF NOT EXISTS dukungan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pengaduan_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_dukungan (pengaduan_id, user_id),
    FOREIGN KEY (pengaduan_id) REFERENCES pengaduan(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Data awal kategori layanan
INSERT INTO kategori (nama_kategori, deskripsi) VALUES
('Fasilitas Kampus', 'Kerusakan kursi, AC, proyektor, listrik, atau ruang kelas'),
('Akademik & Layanan', 'Kendala KRS, nilai, surat keterangan, atau administrasi'),
('Kebersihan & Keamanan', 'Keluhan sampah, toilet, parkir, atau keamanan lingkungan'),
('IT & Jaringan', 'Gangguan Wi-Fi kampus, portal akademik, atau lab komputer');

-- Akun khusus Admin
-- admin          -> admin123
-- admin_sarpras  -> admin234
-- admin_akademik -> admin345
INSERT INTO users (nim, nama_lengkap, username, password, role) VALUES
(NULL, 'Administrator Kampus', 'admin', '$2y$10$2KtN2elHlI4C6zJJhhooq.aj6.hDM5ga8arQgzup4fveGL9jfqCRi', 'admin'),
(NULL, 'Admin Sarpras', 'admin_sarpras', '$2y$10$oeAqvqFODS3eJ6SSli.8ZuOCheB800hgYGnR/5aRqi27QgxcnV0zS', 'admin'),
(NULL, 'Admin Akademik', 'admin_akademik', '$2y$10$zvSLWWPirBVdsc1xoopYb.x/XE/WzQcJDeeeh9H0b98gHS035R9ha', 'admin');