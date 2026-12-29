<?php
require_once __DIR__ . '/../config/koneksi.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$error    = '';
$username = '';
$login_as = $_POST['login_as'] ?? ($_GET['role'] ?? 'mahasiswa');
if (!in_array($login_as, ['mahasiswa', 'admin'], true)) {
    $login_as = 'mahasiswa';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token keamanan tidak valid.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $conn->prepare(
            'SELECT id, nama_lengkap, username, password, role FROM users WHERE username = ? LIMIT 1'
        );
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['role'] !== $login_as) {
                $error = $login_as === 'admin'
                    ? 'Akun ini bukan akun Admin. Silakan login lewat tab Mahasiswa.'
                    : 'Akun ini adalah akun Admin. Silakan login lewat tab Admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']      = (int) $user['id'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['role']         = $user['role'];

                set_flash('success', 'Selamat datang, ' . $user['nama_lengkap'] . '!');
                redirect('pages/dashboard.php');
            }
        } else {
            $error = 'Username atau password salah.';
        }
    }
}

$is_admin_tab = ($login_as === 'admin');
render_header($is_admin_tab ? 'Login Admin' : 'Login Mahasiswa');
?>

<section class="card auth-box">
    <h1 class="auth-title">Login LaporKampus</h1>
    <p class="form-hint auth-subtitle">Pilih peran Anda untuk masuk ke sistem</p>

    <div class="role-switch" role="tablist" aria-label="Pilih peran login">
        <a href="<?= e(BASE_URL) ?>/auth/login.php?role=mahasiswa"
           class="role-tab <?= !$is_admin_tab ? 'active' : '' ?>"
           role="tab" aria-selected="<?= !$is_admin_tab ? 'true' : 'false' ?>">Mahasiswa</a>
        <a href="<?= e(BASE_URL) ?>/auth/login.php?role=admin"
           class="role-tab <?= $is_admin_tab ? 'active' : '' ?>"
           role="tab" aria-selected="<?= $is_admin_tab ? 'true' : 'false' ?>">Admin</a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= e(BASE_URL) ?>/auth/login.php?role=<?= e($login_as) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="login_as" value="<?= e($login_as) ?>">

        <div class="form-group">
            <label for="username"><?= $is_admin_tab ? 'Username Admin' : 'Username Mahasiswa' ?></label>
            <input type="text" id="username" name="username" placeholder="Masukkan username" value="<?= e($username) ?>" required>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" placeholder="Masukkan password" required>
                <button type="button" class="toggle-password" data-target="password" aria-pressed="false">Lihat</button>
            </div>
        </div>

        <button type="submit" class="btn btn-full <?= $is_admin_tab ? 'btn-admin' : 'btn-primary' ?>">
            <?= $is_admin_tab ? 'Masuk sebagai Admin' : 'Masuk sebagai Mahasiswa' ?>
        </button>
    </form>

    <p class="form-hint auth-foot">
        <?php if (!$is_admin_tab): ?>
            Belum punya akun? <a href="<?= e(BASE_URL) ?>/auth/register.php">Daftar akun mahasiswa</a>
        <?php else: ?>
            Akses khusus pengelola / admin kampus.
        <?php endif; ?>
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