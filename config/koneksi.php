<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Makassar');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$doc_root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$app_root = realpath(dirname(__DIR__));
$base_url = '/project-web';
if ($doc_root !== false && $app_root !== false) {
    $doc_norm = rtrim(str_replace('\\', '/', $doc_root), '/');
    $app_norm = rtrim(str_replace('\\', '/', $app_root), '/');
    if ($doc_norm !== '' && stripos($app_norm, $doc_norm) === 0) {
        $rel = substr($app_norm, strlen($doc_norm));
        if ($rel === '' || $rel[0] === '/') {
            $base_url = rtrim($rel, '/');
        }
    }
}
define('BASE_URL', $base_url);

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'db_laporkampus';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan MySQL aktif dan database.sql sudah diimpor.');
}

// ---------- Helper Keamanan & Session ----------

function e(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function is_admin(): bool
{
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Silakan login terlebih dahulu.');
        redirect('auth/login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        set_flash('error', 'Halaman ini khusus admin.');
        redirect('pages/dashboard.php');
    }
}

// ---------- Helper Bisnis & Utilitas ----------

function generate_kode_tiket(mysqli $conn): string
{
    $prefix = 'LPR-' . date('Y') . '-';
    $like   = $prefix . '%';

    $stmt = $conn->prepare(
        'SELECT kode_tiket FROM pengaduan WHERE kode_tiket LIKE ? ORDER BY kode_tiket DESC LIMIT 1'
    );
    $stmt->bind_param('s', $like);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $urutan = $row ? ((int) substr($row['kode_tiket'], -4)) + 1 : 1;
    return $prefix . str_pad((string) $urutan, 4, '0', STR_PAD_LEFT);
}

function samarkan_nama(string $nama, bool $is_anonim = false): string
{
    if ($is_anonim) {
        return 'Mahasiswa Anonim';
    }
    $kata  = preg_split('/\s+/', trim($nama));
    $hasil = [];
    foreach ($kata as $k) {
        if ($k === '') {
            continue;
        }
        $panjang = function_exists('mb_strlen') ? mb_strlen($k) : strlen($k);
        $awal    = function_exists('mb_substr') ? mb_substr($k, 0, 1) : substr($k, 0, 1);
        $hasil[] = $awal . str_repeat('*', max(1, min(3, $panjang - 1)));
    }
    return $hasil ? implode(' ', $hasil) : 'Mahasiswa';
}

function hitung_hari(string $datetime): int
{
    return (int) (new DateTime($datetime))->diff(new DateTime('now'))->days;
}

// Helper terpusat toggle dukungan/upvote
function toggle_dukungan(mysqli $conn, int $pengaduan_id, int $user_id): bool
{
    $cek = $conn->prepare("SELECT id FROM pengaduan WHERE id = ? AND visibilitas = 'publik' LIMIT 1");
    $cek->bind_param('i', $pengaduan_id);
    $cek->execute();
    $ada = $cek->get_result()->fetch_assoc();
    $cek->close();

    if (!$ada) {
        set_flash('error', 'Laporan publik tidak ditemukan.');
        return false;
    }

    $cek_d = $conn->prepare('SELECT id FROM dukungan WHERE pengaduan_id = ? AND user_id = ? LIMIT 1');
    $cek_d->bind_param('ii', $pengaduan_id, $user_id);
    $cek_d->execute();
    $sudah = $cek_d->get_result()->fetch_assoc();
    $cek_d->close();

    if ($sudah) {
        $del = $conn->prepare('DELETE FROM dukungan WHERE pengaduan_id = ? AND user_id = ?');
        $del->bind_param('ii', $pengaduan_id, $user_id);
        $del->execute();
        $del->close();
        set_flash('success', 'Dukungan dibatalkan.');
    } else {
        $ins = $conn->prepare('INSERT INTO dukungan (pengaduan_id, user_id) VALUES (?, ?)');
        $ins->bind_param('ii', $pengaduan_id, $user_id);
        $ins->execute();
        $ins->close();
        set_flash('success', 'Dukungan tercatat. Terima kasih!');
    }
    return true;
}

// ---------- Helper Upload & Hapus File Gambar ----------

function upload_gambar(array $file, string $prefix = 'awal'): array
{
    $err_code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err_code === UPLOAD_ERR_INI_SIZE || $err_code === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'filename' => null, 'error' => 'Ukuran file melebihi batas server (maks. 2 MB).'];
    }
    if ($err_code !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'filename' => null, 'error' => 'File gambar gagal diunggah atau belum dipilih.'];
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'filename' => null, 'error' => 'Sumber file unggahan tidak valid.'];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'filename' => null, 'error' => 'Ukuran gambar maksimal 2 MB.'];
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        return ['ok' => false, 'filename' => null, 'error' => 'Format gambar wajib JPG, JPEG, atau PNG.'];
    }

    $img_info = @getimagesize($file['tmp_name']);
    if ($img_info === false) {
        return ['ok' => false, 'filename' => null, 'error' => 'File yang diunggah bukan gambar valid.'];
    }

    $mime = class_exists('finfo')
        ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
        : ($img_info['mime'] ?? '');

    $allowed_mime = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
    if (!isset($allowed_mime[$mime])) {
        return ['ok' => false, 'filename' => null, 'error' => 'Tipe MIME gambar wajib JPEG atau PNG.'];
    }

    $upload_dir = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $allowed_mime[$mime];
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . '/' . $filename)) {
        return ['ok' => false, 'filename' => null, 'error' => 'Gagal menyimpan file gambar ke server.'];
    }

    return ['ok' => true, 'filename' => $filename, 'error' => null];
}

function hapus_file_upload(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $path = dirname(__DIR__) . '/assets/uploads/' . basename($filename);
    if (is_file($path)) {
        unlink($path);
    }
}

// ---------- Komponen Tampilan HTML5 Semantik ----------

function render_header(string $title = 'LaporKampus'): void
{
    $flash = get_flash();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | LaporKampus</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body>
<header class="site-header no-print">
    <div class="container nav-wrap">
        <a href="<?= e(BASE_URL) ?>/index.php" class="brand">Lapor<span>Kampus</span></a>
        <nav class="site-nav" aria-label="Navigasi utama">
            <a href="<?= e(BASE_URL) ?>/index.php">Beranda &amp; Feed</a>
            <?php if (is_logged_in()): ?>
                <a href="<?= e(BASE_URL) ?>/pages/dashboard.php">Dashboard</a>
                <?php if (!is_admin()): ?>
                    <a href="<?= e(BASE_URL) ?>/pages/tambah.php">+ Laporan</a>
                <?php endif; ?>
                <?php if (is_admin()): ?>
                    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=kategori">Kategori</a>
                <?php endif; ?>
                <a href="<?= e(BASE_URL) ?>/auth/logout.php" class="btn btn-outline btn-sm">Logout</a>
            <?php else: ?>
                <a href="<?= e(BASE_URL) ?>/auth/login.php">Login</a>
                <a href="<?= e(BASE_URL) ?>/auth/register.php" class="btn btn-primary btn-sm">Daftar</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="container main-content">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> no-print" role="alert">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
</main>
<footer class="site-footer no-print">
    <div class="container">
        <p>&copy; <?= date('Y') ?> LaporKampus &mdash; Sistem Pengaduan &amp; Layanan Mahasiswa</p>
    </div>
</footer>
</body>
</html>
    <?php
}

function render_timeline(array $laporan): void
{
    $diproses = in_array($laporan['status'], ['Diproses', 'Selesai'], true);
    $selesai  = $laporan['status'] === 'Selesai';
    ?>
    <ol class="timeline">
        <li class="done">
            <strong>Terkirim</strong>
            <span><?= e(date('d M Y, H:i', strtotime($laporan['created_at']))) ?></span>
        </li>
        <li class="<?= $diproses ? 'done' : '' ?>">
            <strong>Diproses</strong>
            <span><?= $laporan['diproses_at'] ? e(date('d M Y, H:i', strtotime($laporan['diproses_at']))) : 'Menunggu' ?></span>
        </li>
        <li class="<?= $selesai ? 'done' : '' ?>">
            <strong>Selesai</strong>
            <span><?= $laporan['selesai_at'] ? e(date('d M Y, H:i', strtotime($laporan['selesai_at']))) : 'Menunggu' ?></span>
        </li>
    </ol>
    <?php
}

// Komponen ulang pakai: Foto Before vs After (index.php & pages/edit.php)
function render_before_after(array $laporan): void
{
    ?>
    <div class="before-after-grid">
        <figure class="photo-card">
            <figcaption>Bukti Awal (Before)</figcaption>
            <img src="<?= e(BASE_URL) ?>/assets/uploads/<?= e($laporan['bukti_foto']) ?>" alt="Bukti awal laporan">
        </figure>
        <figure class="photo-card">
            <figcaption>Bukti Penyelesaian (After)</figcaption>
            <?php if (!empty($laporan['bukti_selesai'])): ?>
                <img src="<?= e(BASE_URL) ?>/assets/uploads/<?= e($laporan['bukti_selesai']) ?>" alt="Bukti penyelesaian laporan">
            <?php else: ?>
                <div class="photo-empty">Belum ada foto penyelesaian dari admin.</div>
            <?php endif; ?>
        </figure>
    </div>
    <?php
}