# LaporKampus — Sistem Pengaduan & Layanan Mahasiswa

**LaporKampus** adalah aplikasi web pengaduan fasilitas dan layanan kampus berbasis **HTML5, CSS3, PHP Native (`mysqli`), dan MySQL** tanpa framework eksternal. Aplikasi ini mendukung pemantauan laporan secara transparan oleh publik maupun pengelolaan pengaduan berbasis peran (**Mahasiswa** dan **Admin**).

---

## Fitur Utama

* **Lacak Tiket Publik:** Pantau progres pengaduan tanpa login menggunakan kode tiket (contoh: `LPR-2026-0001`).
* **Feed Pengaduan Publik:** Daftar laporan publik lengkap dengan pencarian, filter kategori, pengurutan, dan tombol dukungan (*upvote* **"Saya Juga Mengalami"**).
* **Pemisahan Peran (Role-Based Access):**
  * **Mahasiswa:** Mendaftar akun secara mandiri, membuat laporan baru (dukungan unggah foto bukti awal, pilihan visibilitas publik/privat, dan opsi anonim), mengedit/menghapus laporan yang masih *Pending*, serta melihat tanggapan admin.
  * **Admin:** Mengelola kategori layanan, memantau statistik & grafik distribusi laporan, menanggapi dan memperbarui status laporan (*Pending* → *Diproses* → *Selesai*), mengunggah foto penyelesaian (*After*), serta menghapus laporan. *(Admin tidak memiliki akses untuk membuat laporan baru.)*
* **Keamanan & UI/UX:** Enkripsi password *bcrypt* (`password_hash`/`password_verify`), *Prepared Statements*, proteksi CSRF token, validasi unggahan gambar (`JPG`/`JPEG`/`PNG`, maks. 2 MB), fitur **Lihat/Sembunyi password**, serta desain responsif (Desktop, Tablet, Mobile, dan mode cetak).

---

## Cara Instalasi di Localhost (XAMPP)

### 1. Pindahkan Folder Proyek
* **XAMPP:** Salin folder **`LaporKampus`** ke dalam direktori `C:\xampp\htdocs\`.

### 2. Jalankan Server Lokal
* Buka **XAMPP Control Panel** atau **Laragon**, lalu jalankan layanan **Apache** dan **MySQL**.

### 3. Impor Database
1. Buka browser dan akses **`http://localhost/phpmyadmin`**.
2. Buat atau langsung impor file **`LaporKampus/database.sql`** melalui tab **Import** → pilih file **`database.sql`** → klik **Go / Import**.
3. Pastikan database **`db_laporkampus`** berhasil dibuat dengan tabel `users`, `kategori`, `pengaduan`, dan `dukungan`.

### 4. Cek Koneksi & Folder Upload
* Pengaturan database bawaan berada di **`config/koneksi.php`** (`host: localhost`, `user: root`, `pass: ""`, `db: db_laporkampus`). Sesuaikan jika konfigurasi MySQL di komputermu berbeda.
* Pastikan folder **`assets/uploads/`** tersedia agar unggahan foto bukti laporan dapat tersimpan.

### 5. Akses Aplikasi
Buka browser dan kunjungi:
* **`http://localhost/LaporKampus/`**

*(Jika nama folder diubah selain `LaporKampus`, sesuaikan alamat URL di browser—`BASE_URL` di `config/koneksi.php` akan otomatis menyesuaikan.)*

---

## Akun Demo

### Akun Admin (Sudah Tersedia di `database.sql`)
Login melalui halaman **`auth/login.php`** lalu pilih tab **Admin**:

| Nama Lengkap | Username | Password |
| :--- | :--- | :--- |
| Administrator Kampus | `admin` | `admin123` |
| Admin Sarpras | `admin_sarpras` | `admin234` |
| Admin Akademik | `admin_akademik` | `admin345` |

### Akun Mahasiswa
Membuat akun mahasiswa baru atau sudah ada membuat akun melalui halaman **`auth/register.php`**, lalu login melalui tab **Mahasiswa** di **`auth/login php`**.