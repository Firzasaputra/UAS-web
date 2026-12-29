<?php
require_once __DIR__ . '/../config/koneksi.php';
require_login();

$id  = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];

$stmt = $conn->prepare(
    'SELECT p.*, k.nama_kategori, u.nama_lengkap, u.nim,
            (SELECT COUNT(*) FROM dukungan d WHERE d.pengaduan_id = p.id) AS total_dukungan,
            (SELECT COUNT(*) FROM dukungan d WHERE d.pengaduan_id = p.id AND d.user_id = ?) AS sudah_dukung
     FROM pengaduan p
     JOIN kategori k ON k.id = p.kategori_id
     JOIN users u ON u.id = p.user_id
     WHERE p.id = ? LIMIT 1'
);
$stmt->bind_param('ii', $uid, $id);
$stmt->execute();
$laporan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$laporan) {
    set_flash('error', 'Laporan tidak ditemukan.');
    redirect('pages/dashboard.php');
}

$is_owner  = ((int) $laporan['user_id'] === $uid);
$can_view  = is_admin() || $is_owner || $laporan['visibilitas'] === 'publik';
$can_edit  = $is_owner && $laporan['status'] === 'Pending';
$can_admin = is_admin();

if (!$can_view) {
    set_flash('error', 'Anda tidak memiliki izin melihat laporan privat ini.');
    redirect('pages/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('pages/edit.php?id=' . $id);
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'upvote' && $laporan['visibilitas'] === 'publik') {
        toggle_dukungan($conn, $id, $uid);
        redirect('pages/edit.php?id=' . $id);
    }

    if ($aksi === 'tanggapi' && $can_admin) {
        $status_baru = $_POST['status'] ?? 'Pending';
        $tanggapan   = trim($_POST['tanggapan_admin'] ?? '');
        if (!in_array($status_baru, ['Pending', 'Diproses', 'Selesai'], true)) {
            $status_baru = 'Pending';
        }

        $now         = date('Y-m-d H:i:s');
        $diproses_at = ($status_baru === 'Pending') ? null : ($laporan['diproses_at'] ?: $now);
        $selesai_at  = ($status_baru === 'Selesai') ? ($laporan['selesai_at'] ?: $now) : null;

        $bukti_selesai = $laporan['bukti_selesai'];
        if (isset($_FILES['bukti_selesai']) && ($_FILES['bukti_selesai']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = upload_gambar($_FILES['bukti_selesai'], 'selesai');
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('pages/edit.php?id=' . $id);
            }
            hapus_file_upload($bukti_selesai);
            $bukti_selesai = $up['filename'];
        }

        $upd = $conn->prepare(
            'UPDATE pengaduan
             SET status = ?, tanggapan_admin = ?, bukti_selesai = ?, diproses_at = ?, selesai_at = ?
             WHERE id = ?'
        );
        $upd->bind_param('sssssi', $status_baru, $tanggapan, $bukti_selesai, $diproses_at, $selesai_at, $id);
        $upd->execute();
        $upd->close();

        set_flash('success', 'Status & tanggapan laporan berhasil diperbarui.');
        redirect('pages/edit.php?id=' . $id);
    }

    if ($aksi === 'edit_laporan' && $can_edit) {
        $kategori_id = (int) ($_POST['kategori_id'] ?? 0);
        $judul       = trim($_POST['judul'] ?? '');
        $lokasi      = trim($_POST['lokasi'] ?? '');
        $prioritas   = $_POST['prioritas'] ?? 'Sedang';
        $visibilitas = $_POST['visibilitas'] ?? 'publik';
        $is_anonim   = isset($_POST['is_anonim']) ? 1 : 0;
        $isi_laporan = trim($_POST['isi_laporan'] ?? '');

        if ($judul === '' || $kategori_id <= 0 || $lokasi === '' || $isi_laporan === '') {
            set_flash('error', 'Semua kolom utama wajib diisi.');
            redirect('pages/edit.php?id=' . $id);
        }
        if (!in_array($prioritas, ['Rendah', 'Sedang', 'Tinggi'], true) || !in_array($visibilitas, ['publik', 'privat'], true)) {
            set_flash('error', 'Pilihan prioritas atau visibilitas tidak valid.');
            redirect('pages/edit.php?id=' . $id);
        }

        $cek_k = $conn->prepare('SELECT id FROM kategori WHERE id = ? LIMIT 1');
        $cek_k->bind_param('i', $kategori_id);
        $cek_k->execute();
        $kat_ok = $cek_k->get_result()->fetch_assoc();
        $cek_k->close();

        if (!$kat_ok) {
            set_flash('error', 'Kategori tidak ditemukan.');
            redirect('pages/edit.php?id=' . $id);
        }

        $bukti_foto = $laporan['bukti_foto'];
        if (isset($_FILES['bukti_foto']) && ($_FILES['bukti_foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = upload_gambar($_FILES['bukti_foto'], 'awal');
            if (!$up['ok']) {
                set_flash('error', $up['error']);
                redirect('pages/edit.php?id=' . $id);
            }
            hapus_file_upload($bukti_foto);
            $bukti_foto = $up['filename'];
        }

        $upd = $conn->prepare(
            "UPDATE pengaduan
             SET kategori_id = ?, judul = ?, isi_laporan = ?, lokasi = ?, bukti_foto = ?,
                 visibilitas = ?, is_anonim = ?, prioritas = ?
             WHERE id = ? AND user_id = ? AND status = 'Pending'"
        );
        $upd->bind_param(
            'isssssisii',
            $kategori_id,
            $judul,
            $isi_laporan,
            $lokasi,
            $bukti_foto,
            $visibilitas,
            $is_anonim,
            $prioritas,
            $id,
            $uid
        );
        $upd->execute();
        $upd->close();

        set_flash('success', 'Laporan berhasil diperbarui.');
        redirect('pages/edit.php?id=' . $id);
    }
}

$daftar_kategori = $can_edit
    ? $conn->query('SELECT id, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetch_all(MYSQLI_ASSOC)
    : [];

$umur        = hitung_hari($laporan['created_at']);
$nama_tampil = (is_admin() || $is_owner)
    ? $laporan['nama_lengkap'] . ($laporan['nim'] ? ' (' . $laporan['nim'] . ')' : '')
    : samarkan_nama($laporan['nama_lengkap'], (bool) $laporan['is_anonim']);

render_header('Detail ' . $laporan['kode_tiket']);
?>

<section class="section-head no-print">
    <div>
        <h1 style="margin-bottom: 4px;"><?= e($laporan['kode_tiket']) ?></h1>
        <span class="form-hint">Diajukan <?= e(date('d M Y, H:i', strtotime($laporan['created_at']))) ?></span>
    </div>
    <div class="aksi-inline">
        <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Cetak Tiket</button>
        <a href="<?= e(BASE_URL) ?>/pages/dashboard.php" class="btn btn-outline btn-sm">Dashboard</a>
    </div>
</section>

<section class="card">
    <div class="badges" style="margin-bottom: 10px;">
        <span class="badge badge-<?= strtolower(e($laporan['status'])) ?>"><?= e($laporan['status']) ?></span>
        <span class="badge badge-priv"><?= e($laporan['nama_kategori']) ?></span>
        <span class="badge badge-priv">Prioritas: <?= e($laporan['prioritas']) ?></span>
        <span class="badge badge-priv"><?= $laporan['visibilitas'] === 'privat' ? 'Privat' : 'Publik' ?></span>
        <span class="badge <?= ($laporan['status'] === 'Pending' && $umur >= 3) ? 'badge-sla' : 'badge-umur' ?>">
            <?= $umur === 0 ? 'Hari ini' : 'Umur ' . $umur . ' hari' ?>
        </span>
    </div>

    <h2 style="margin: 6px 0;"><?= e($laporan['judul']) ?></h2>
    <p class="feed-meta" style="margin-bottom: 12px;">
        Lokasi: <strong><?= e($laporan['lokasi']) ?></strong> &bull; Pelapor: <strong><?= e($nama_tampil) ?></strong>
    </p>
    <p><?= nl2br(e($laporan['isi_laporan'])) ?></p>

    <?php if ($laporan['visibilitas'] === 'publik'): ?>
        <form method="POST" action="" class="no-print" style="margin-top: 12px;">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="upvote">
            <button type="submit" class="btn-upvote <?= (int) $laporan['sudah_dukung'] === 1 ? 'active' : '' ?>">
                &#9650; Saya Juga Mengalami (<?= (int) $laporan['total_dukungan'] ?>)
            </button>
        </form>
    <?php endif; ?>

    <?php render_timeline($laporan); ?>
    <?php render_before_after($laporan); ?>

    <div class="card sub-card">
        <strong>Tanggapan Admin:</strong>
        <p><?= $laporan['tanggapan_admin'] ? nl2br(e($laporan['tanggapan_admin'])) : '<span class="form-hint">Belum ada tanggapan dari admin.</span>' ?></p>
    </div>
</section>

<?php if ($can_admin): ?>
<section class="card no-print">
    <h2>Tindak Lanjut Admin</h2>
    <form method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="tanggapi">
        <div class="form-grid">
            <div class="form-group">
                <label for="status">Ubah Status</label>
                <select id="status" name="status">
                    <option value="Pending" <?= $laporan['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Diproses" <?= $laporan['status'] === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                    <option value="Selesai" <?= $laporan['status'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                </select>
            </div>
            <div class="form-group">
                <label for="bukti_selesai">Upload Bukti Penyelesaian / After (opsional, JPG/PNG maks. 2 MB)</label>
                <input type="file" id="bukti_selesai" name="bukti_selesai" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                <img id="preview-selesai" class="preview-img" alt="Pratinjau foto penyelesaian">
            </div>
            <div class="form-group full">
                <label for="tanggapan_admin">Tanggapan Admin</label>
                <textarea id="tanggapan_admin" name="tanggapan_admin" placeholder="Tuliskan progres penanganan atau hasil perbaikan..."><?= e($laporan['tanggapan_admin']) ?></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Tindak Lanjut</button>
    </form>
</section>
<?php endif; ?>

<?php if ($can_edit): ?>
<section class="card no-print">
    <h2>Edit Laporan (Masih Pending)</h2>
    <form method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="aksi" value="edit_laporan">
        <div class="form-grid">
            <div class="form-group full">
                <label for="judul">Judul Laporan</label>
                <input type="text" id="judul" name="judul" maxlength="150" value="<?= e($laporan['judul']) ?>" required>
            </div>
            <div class="form-group">
                <label for="kategori_id">Kategori</label>
                <select id="kategori_id" name="kategori_id" required>
                    <?php foreach ($daftar_kategori as $kat): ?>
                        <option value="<?= (int) $kat['id'] ?>" <?= (int) $laporan['kategori_id'] === (int) $kat['id'] ? 'selected' : '' ?>>
                            <?= e($kat['nama_kategori']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="lokasi">Lokasi</label>
                <input type="text" id="lokasi" name="lokasi" maxlength="120" value="<?= e($laporan['lokasi']) ?>" required>
            </div>
            <div class="form-group">
                <label for="prioritas">Prioritas</label>
                <select id="prioritas" name="prioritas">
                    <option value="Rendah" <?= $laporan['prioritas'] === 'Rendah' ? 'selected' : '' ?>>Rendah</option>
                    <option value="Sedang" <?= $laporan['prioritas'] === 'Sedang' ? 'selected' : '' ?>>Sedang</option>
                    <option value="Tinggi" <?= $laporan['prioritas'] === 'Tinggi' ? 'selected' : '' ?>>Tinggi</option>
                </select>
            </div>
            <div class="form-group">
                <label for="visibilitas">Visibilitas</label>
                <select id="visibilitas" name="visibilitas">
                    <option value="publik" <?= $laporan['visibilitas'] === 'publik' ? 'selected' : '' ?>>Publik</option>
                    <option value="privat" <?= $laporan['visibilitas'] === 'privat' ? 'selected' : '' ?>>Privat</option>
                </select>
            </div>
            <div class="form-group full">
                <label for="isi_laporan">Deskripsi Keluhan</label>
                <textarea id="isi_laporan" name="isi_laporan" required><?= e($laporan['isi_laporan']) ?></textarea>
            </div>
            <div class="form-group full">
                <label for="bukti_foto">Ganti Foto Before (opsional, biarkan kosong jika tidak berubah)</label>
                <input type="file" id="bukti_foto" name="bukti_foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                <img id="preview-before" class="preview-img" alt="Pratinjau foto baru">
            </div>
            <div class="form-group full">
                <label class="checkbox-inline">
                    <input type="checkbox" name="is_anonim" value="1" <?= (int) $laporan['is_anonim'] === 1 ? 'checked' : '' ?>>
                    Sembunyikan nama saya di halaman publik (Anonim)
                </label>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </form>
</section>
<?php elseif ($is_owner && !is_admin()): ?>
    <p class="form-hint no-print">Laporan sudah berstatus <strong><?= e($laporan['status']) ?></strong> sehingga tidak dapat diubah lagi oleh pelapor.</p>
<?php endif; ?>

<?php if ($can_admin || $can_edit): ?>
<section class="no-print" style="margin-top: 12px;">
    <form method="POST" action="<?= e(BASE_URL) ?>/pages/hapus.php" onsubmit="return confirm('Yakin ingin menghapus laporan ini beserta fotonya?');">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="tipe" value="pengaduan">
        <input type="hidden" name="id" value="<?= (int) $laporan['id'] ?>">
        <button type="submit" class="btn btn-danger btn-sm">Hapus Laporan</button>
    </form>
</section>
<?php endif; ?>

<script>
function bindPreview(inputId, imgId) {
    const input = document.getElementById(inputId);
    const img = document.getElementById(imgId);
    if (!input || !img) return;
    input.addEventListener('change', function () {
        const file = this.files[0];
        if (file && file.type.startsWith('image/')) {
            img.src = URL.createObjectURL(file);
            img.style.display = 'block';
        } else {
            img.style.display = 'none';
        }
    });
}
bindPreview('bukti_selesai', 'preview-selesai');
bindPreview('bukti_foto', 'preview-before');
</script>

<?php render_footer(); ?>