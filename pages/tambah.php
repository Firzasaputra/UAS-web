<?php
require_once __DIR__ . '/../config/koneksi.php';
require_login();
if (is_admin()) {
    set_flash('error', 'Admin tidak dapat membuat laporan pengaduan.');
    redirect('pages/dashboard.php');
}

$daftar_kategori = $conn->query('SELECT id, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetch_all(MYSQLI_ASSOC);
$error           = '';

$judul       = $lokasi = $isi_laporan = '';
$kategori_id = 0;
$prioritas   = 'Sedang';
$visibilitas = 'publik';
$is_anonim   = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $judul       = trim($_POST['judul'] ?? '');
    $kategori_id = (int) ($_POST['kategori_id'] ?? 0);
    $lokasi      = trim($_POST['lokasi'] ?? '');
    $prioritas   = $_POST['prioritas'] ?? 'Sedang';
    $visibilitas = $_POST['visibilitas'] ?? 'publik';
    $is_anonim   = isset($_POST['is_anonim']) ? 1 : 0;
    $isi_laporan = trim($_POST['isi_laporan'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid.';
    } elseif ($judul === '' || $kategori_id <= 0 || $lokasi === '' || $isi_laporan === '') {
        $error = 'Judul, kategori, lokasi, dan isi laporan wajib diisi.';
    } elseif (!in_array($prioritas, ['Rendah', 'Sedang', 'Tinggi'], true) || !in_array($visibilitas, ['publik', 'privat'], true)) {
        $error = 'Pilihan prioritas atau visibilitas tidak valid.';
    } else {
        $cek_k = $conn->prepare('SELECT id FROM kategori WHERE id = ? LIMIT 1');
        $cek_k->bind_param('i', $kategori_id);
        $cek_k->execute();
        $kat_ok = $cek_k->get_result()->fetch_assoc();
        $cek_k->close();

        if (!$kat_ok) {
            $error = 'Kategori tidak ditemukan.';
        } else {
            $upload = upload_gambar($_FILES['bukti_foto'] ?? [], 'awal');
            if (!$upload['ok']) {
                $error = $upload['error'];
            } else {
                $kode_tiket = generate_kode_tiket($conn);
                $user_id    = (int) $_SESSION['user_id'];
                $bukti_foto = $upload['filename'];

                $stmt = $conn->prepare(
                    'INSERT INTO pengaduan
                     (kode_tiket, user_id, kategori_id, judul, isi_laporan, lokasi, bukti_foto, visibilitas, is_anonim, prioritas)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'siisssssis',
                    $kode_tiket,
                    $user_id,
                    $kategori_id,
                    $judul,
                    $isi_laporan,
                    $lokasi,
                    $bukti_foto,
                    $visibilitas,
                    $is_anonim,
                    $prioritas
                );
                $stmt->execute();
                $new_id = (int) $stmt->insert_id;
                $stmt->close();

                set_flash('success', 'Laporan terkirim! Kode tiket Anda: ' . $kode_tiket);
                redirect('pages/edit.php?id=' . $new_id);
            }
        }
    }
}

render_header('Buat Laporan Baru');
?>

<section class="section-head">
    <h1>Ajukan Pengaduan Baru</h1>
    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php" class="btn btn-outline">Kembali</a>
</section>

<section class="card">
    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$daftar_kategori): ?>
        <p class="empty-state">Belum ada kategori layanan. Admin perlu menambahkan kategori terlebih dahulu.</p>
    <?php else: ?>
        <form method="POST" action="" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="form-grid">
                <div class="form-group full">
                    <label for="judul">Judul Laporan</label>
                    <input type="text" id="judul" name="judul" maxlength="150" placeholder="Contoh: AC Ruang Lab B201 tidak dingin" value="<?= e($judul) ?>" required>
                </div>
                <div class="form-group">
                    <label for="kategori_id">Kategori</label>
                    <select id="kategori_id" name="kategori_id" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($daftar_kategori as $kat): ?>
                            <option value="<?= (int) $kat['id'] ?>" <?= $kategori_id === (int) $kat['id'] ? 'selected' : '' ?>>
                                <?= e($kat['nama_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="lokasi">Lokasi Kejadian</label>
                    <input type="text" id="lokasi" name="lokasi" maxlength="120" placeholder="Contoh: Gedung B Lantai 2" value="<?= e($lokasi) ?>" required>
                </div>
                <div class="form-group">
                    <label for="prioritas">Tingkat Prioritas</label>
                    <select id="prioritas" name="prioritas">
                        <option value="Rendah" <?= $prioritas === 'Rendah' ? 'selected' : '' ?>>Rendah</option>
                        <option value="Sedang" <?= $prioritas === 'Sedang' ? 'selected' : '' ?>>Sedang</option>
                        <option value="Tinggi" <?= $prioritas === 'Tinggi' ? 'selected' : '' ?>>Tinggi</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="visibilitas">Visibilitas Laporan</label>
                    <select id="visibilitas" name="visibilitas">
                        <option value="publik" <?= $visibilitas === 'publik' ? 'selected' : '' ?>>Publik (muncul di Feed &amp; bisa di-upvote)</option>
                        <option value="privat" <?= $visibilitas === 'privat' ? 'selected' : '' ?>>Privat (hanya Anda &amp; admin)</option>
                    </select>
                </div>
                <div class="form-group full">
                    <label for="isi_laporan">Deskripsi / Detail Keluhan</label>
                    <textarea id="isi_laporan" name="isi_laporan" required placeholder="Jelaskan kronologi atau kondisi saat ini..."><?= e($isi_laporan) ?></textarea>
                </div>
                <div class="form-group full">
                    <label for="bukti_foto">Upload Bukti Foto Awal / Before (JPG/PNG, maks. 2 MB)</label>
                    <input type="file" id="bukti_foto" name="bukti_foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required>
                    <img id="preview-foto" class="preview-img" alt="Pratinjau foto bukti">
                </div>
                <div class="form-group full">
                    <label class="checkbox-inline">
                        <input type="checkbox" name="is_anonim" value="1" <?= $is_anonim ? 'checked' : '' ?>>
                        Sembunyikan nama saya di halaman publik (tampil sebagai <em>Mahasiswa Anonim</em>)
                    </label>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Kirim Laporan</button>
        </form>
    <?php endif; ?>
</section>

<script>
const inputFoto = document.getElementById('bukti_foto');
const previewImg = document.getElementById('preview-foto');
if (inputFoto && previewImg) {
    inputFoto.addEventListener('change', function () {
        const file = this.files[0];
        if (file && file.type.startsWith('image/')) {
            previewImg.src = URL.createObjectURL(file);
            previewImg.style.display = 'block';
        } else {
            previewImg.style.display = 'none';
        }
    });
}
</script>

<?php render_footer(); ?>