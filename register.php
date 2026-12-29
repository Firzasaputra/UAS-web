<?php
require_once __DIR__ . '/../config/koneksi.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$error = '';
$nim = $nama_lengkap = $username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nim          = trim($_POST['nim'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $password     = $_POST['password'] ?? '';
    $konfirmasi   = $_POST['konfirmasi'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid.';
    } elseif ($nim === '' || $nama_lengkap === '' || $username === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{4,30}$/', $username)) {
        $error = 'Username 4-30 karakter (huruf, angka, atau underscore).';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $cek = $conn->prepare('SELECT id FROM users WHERE username = ? OR nim = ? LIMIT 1');
        $cek->bind_param('ss', $username, $nim);
        $cek->execute();
        $duplikat = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($duplikat) {
            $error = 'Username atau NIM sudah terdaftar.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins  = $conn->prepare(
                "INSERT INTO users (nim, nama_lengkap, username, password, role) VALUES (?, ?, ?, ?, 'mahasiswa')"
            );
            $ins->bind_param('ssss', $nim, $nama_lengkap, $username, $hash);
            $ins->execute();
            $ins->close();

            set_flash('success', 'Registrasi berhasil! Silakan login.');
            redirect('auth/login.php?role=mahasiswa');
        }
    }
}

render_header('Daftar Akun');
?>

<section class="card auth-box">
    <h1 class="auth-title">Registrasi Mahasiswa</h1>
    <p class="form-hint auth-subtitle">Buat akun untuk mengirim laporan pengaduan</p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-group">
            <label for="nim">NIM</label>
            <input type="text" id="nim" name="nim" value="<?= e($nim) ?>" required>
        </div>
        <div class="form-group">
            <label for="nama_lengkap">Nama Lengkap</label>
            <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?= e($nama_lengkap) ?>" required>
        </div>
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" minlength="6" required>
                <button type="button" class="toggle-password" data-target="password" aria-pressed="false">Lihat</button>
            </div>
        </div>
        <div class="form-group">
            <label for="konfirmasi">Konfirmasi Password</label>
            <div class="password-wrap">
                <input type="password" id="konfirmasi" name="konfirmasi" minlength="6" required>
                <button type="button" class="toggle-password" data-target="konfirmasi" aria-pressed="false">Lihat</button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-full">Daftar</button>
    </form>
    <p class="form-hint auth-foot">
        Sudah punya akun? <a href="<?= e(BASE_URL) ?>/auth/login.php">Login di sini</a>
    </p>
</section>

<script>
document.querySelectorAll('.toggle-password').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const input = document.getElementById(btn.dataset.target);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Sembunyi' : 'Lihat';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
});
</script>

<?php render_footer(); ?>