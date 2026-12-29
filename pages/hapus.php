<?php
require_once __DIR__ . '/../config/koneksi.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Permintaan hapus tidak valid.');
    redirect('pages/dashboard.php');
}

$tipe = $_POST['tipe'] ?? 'pengaduan';
$id   = (int) ($_POST['id'] ?? 0);
$uid  = (int) $_SESSION['user_id'];

if ($id <= 0) {
    set_flash('error', 'ID data tidak valid.');
    redirect('pages/dashboard.php');
}

if ($tipe === 'kategori') {
    require_admin();
    try {
        $stmt = $conn->prepare('DELETE FROM kategori WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        set_flash('success', 'Kategori berhasil dihapus.');
    } catch (mysqli_sql_exception $ex) {
        set_flash('error', (int) $ex->getCode() === 1451
            ? 'Kategori tidak dapat dihapus karena masih digunakan oleh laporan.'
            : 'Gagal menghapus kategori.');
    }
    redirect('pages/dashboard.php?tab=kategori');
}

if (is_admin()) {
    $cek = $conn->prepare('SELECT bukti_foto, bukti_selesai FROM pengaduan WHERE id = ? LIMIT 1');
    $cek->bind_param('i', $id);
} else {
    $cek = $conn->prepare("SELECT bukti_foto, bukti_selesai FROM pengaduan WHERE id = ? AND user_id = ? AND status = 'Pending' LIMIT 1");
    $cek->bind_param('ii', $id, $uid);
}
$cek->execute();
$laporan = $cek->get_result()->fetch_assoc();
$cek->close();

if (!$laporan) {
    set_flash('error', 'Laporan tidak ditemukan atau tidak boleh dihapus.');
    redirect('pages/dashboard.php');
}

if (is_admin()) {
    $del = $conn->prepare('DELETE FROM pengaduan WHERE id = ?');
    $del->bind_param('i', $id);
} else {
    $del = $conn->prepare("DELETE FROM pengaduan WHERE id = ? AND user_id = ? AND status = 'Pending'");
    $del->bind_param('ii', $id, $uid);
}
$del->execute();
$affected = $del->affected_rows;
$del->close();

if ($affected > 0) {
    hapus_file_upload($laporan['bukti_foto']);
    hapus_file_upload($laporan['bukti_selesai']);
    set_flash('success', 'Laporan dan foto terkait berhasil dihapus.');
} else {
    set_flash('error', 'Laporan gagal dihapus.');
}

redirect('pages/dashboard.php');