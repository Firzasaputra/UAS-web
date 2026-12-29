<?php
require_once __DIR__ . '/../config/koneksi.php';
require_login();

$uid = (int) $_SESSION['user_id'];
$tab = ($_GET['tab'] ?? 'laporan') === 'kategori' && is_admin() ? 'kategori' : 'laporan';

// Simpan / Update Kategori (Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_kategori') {
    require_admin();
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('pages/dashboard.php?tab=kategori');
    }

    $kat_id        = (int) ($_POST['kategori_id'] ?? 0);
    $nama_kategori = trim($_POST['nama_kategori'] ?? '');
    $deskripsi     = trim($_POST['deskripsi'] ?? '');

    if ($nama_kategori === '') {
        set_flash('error', 'Nama kategori wajib diisi.');
        redirect('pages/dashboard.php?tab=kategori');
    }

    try {
        if ($kat_id > 0) {
            $stmt = $conn->prepare('UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id = ?');
            $stmt->bind_param('ssi', $nama_kategori, $deskripsi, $kat_id);
            $msg = 'Kategori berhasil diperbarui.';
        } else {
            $stmt = $conn->prepare('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)');
            $stmt->bind_param('ss', $nama_kategori, $deskripsi);
            $msg = 'Kategori baru berhasil ditambahkan.';
        }
        $stmt->execute();
        $stmt->close();
        set_flash('success', $msg);
    } catch (mysqli_sql_exception $ex) {
        set_flash('error', (int) $ex->getCode() === 1062 ? 'Nama kategori sudah ada.' : 'Gagal menyimpan kategori.');
    }
    redirect('pages/dashboard.php?tab=kategori');
}

$daftar_kategori = $conn->query(
    'SELECT k.id, k.nama_kategori, k.deskripsi, COUNT(p.id) AS total_laporan
     FROM kategori k
     LEFT JOIN pengaduan p ON p.kategori_id = k.id
     GROUP BY k.id, k.nama_kategori, k.deskripsi
     ORDER BY k.nama_kategori ASC'
)->fetch_all(MYSQLI_ASSOC);

$edit_kat = null;
if ($tab === 'kategori' && isset($_GET['edit_kat'])) {
    $ek_id = (int) $_GET['edit_kat'];
    $stmt  = $conn->prepare('SELECT id, nama_kategori, deskripsi FROM kategori WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $ek_id);
    $stmt->execute();
    $edit_kat = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (is_admin()) {
    $stats = $conn->query(
        "SELECT COUNT(*) AS total,
                SUM(status = 'Pending') AS pending,
                SUM(status = 'Diproses') AS diproses,
                SUM(status = 'Selesai') AS selesai
         FROM pengaduan"
    )->fetch_assoc();

    $chart_kat = $conn->query(
        'SELECT k.nama_kategori, COUNT(p.id) AS jumlah
         FROM kategori k
         LEFT JOIN pengaduan p ON p.kategori_id = k.id
         GROUP BY k.id, k.nama_kategori
         ORDER BY jumlah DESC'
    )->fetch_all(MYSQLI_ASSOC);
} else {
    $stmt_s = $conn->prepare(
        "SELECT COUNT(*) AS total,
                SUM(status = 'Pending') AS pending,
                SUM(status = 'Diproses') AS diproses,
                SUM(status = 'Selesai') AS selesai
         FROM pengaduan WHERE user_id = ?"
    );
    $stmt_s->bind_param('i', $uid);
    $stmt_s->execute();
    $stats = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();

    $stmt_c = $conn->prepare(
        'SELECT k.nama_kategori, COUNT(p.id) AS jumlah
         FROM kategori k
         LEFT JOIN pengaduan p ON p.kategori_id = k.id AND p.user_id = ?
         GROUP BY k.id, k.nama_kategori
         ORDER BY jumlah DESC'
    );
    $stmt_c->bind_param('i', $uid);
    $stmt_c->execute();
    $chart_kat = $stmt_c->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_c->close();
}

$total_chart = array_sum(array_column($chart_kat, 'jumlah'));

// Daftar Laporan + Pencarian & Filter
$keyword     = trim($_GET['q'] ?? '');
$kategori_id = (int) ($_GET['kategori'] ?? 0);
$status      = $_GET['status'] ?? '';
$sort        = $_GET['sort'] ?? 'terbaru';

$where  = [];
$types  = '';
$params = [];

if (!is_admin()) {
    $where[]  = 'p.user_id = ?';
    $types   .= 'i';
    $params[] = $uid;
}
if ($keyword !== '') {
    $where[]  = '(p.judul LIKE ? OR p.kode_tiket LIKE ? OR p.lokasi LIKE ? OR u.nama_lengkap LIKE ?)';
    $types   .= 'ssss';
    $like     = "%{$keyword}%";
    array_push($params, $like, $like, $like, $like);
}
if ($kategori_id > 0) {
    $where[]  = 'p.kategori_id = ?';
    $types   .= 'i';
    $params[] = $kategori_id;
}
if (in_array($status, ['Pending', 'Diproses', 'Selesai'], true)) {
    $where[]  = 'p.status = ?';
    $types   .= 's';
    $params[] = $status;
}

switch ($sort) {
    case 'dukungan':
        $order_by = 'total_dukungan DESC, p.created_at DESC';
        break;
    case 'terlama':
        $order_by = 'p.created_at ASC';
        break;
    default:
        $order_by = 'p.created_at DESC';
        break;
}

$sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt_l    = $conn->prepare(
    "SELECT p.id, p.kode_tiket, p.judul, p.lokasi, p.status, p.prioritas,
            p.visibilitas, p.is_anonim, p.created_at, k.nama_kategori, u.nama_lengkap,
            (SELECT COUNT(*) FROM dukungan d WHERE d.pengaduan_id = p.id) AS total_dukungan
     FROM pengaduan p
     JOIN kategori k ON k.id = p.kategori_id
     JOIN users u ON u.id = p.user_id
     {$sql_where}
     ORDER BY {$order_by}"
);
if ($types !== '') {
    $stmt_l->bind_param($types, ...$params);
}
$stmt_l->execute();
$daftar_laporan = $stmt_l->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_l->close();

render_header('Dashboard');
?>

<section class="section-head">
    <div>
        <h1>Dashboard <?= is_admin() ? 'Admin' : 'Mahasiswa' ?></h1>
        <p class="form-hint" style="margin: 2px 0 0;">Halo, <strong><?= e($_SESSION['nama_lengkap']) ?></strong>.</p>
    </div>
    <?php if (!is_admin()): ?>
        <a href="<?= e(BASE_URL) ?>/pages/tambah.php" class="btn btn-primary">+ Buat Laporan</a>
    <?php endif; ?>
</section>

<?php if (is_admin()): ?>
<nav class="tabs" aria-label="Menu dashboard">
    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=laporan" class="tab-link <?= $tab === 'laporan' ? 'active' : '' ?>">Daftar Laporan</a>
    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=kategori" class="tab-link <?= $tab === 'kategori' ? 'active' : '' ?>">Kelola Kategori</a>
</nav>
<?php endif; ?>

<?php if ($tab === 'kategori' && is_admin()): ?>
    <section class="card">
        <h2><?= $edit_kat ? 'Edit Kategori' : 'Tambah Kategori Baru' ?></h2>
        <form method="POST" action="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=kategori">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="aksi" value="simpan_kategori">
            <input type="hidden" name="kategori_id" value="<?= $edit_kat ? (int) $edit_kat['id'] : 0 ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label for="nama_kategori">Nama Kategori</label>
                    <input type="text" id="nama_kategori" name="nama_kategori" value="<?= e($edit_kat['nama_kategori'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="deskripsi">Deskripsi Singkat</label>
                    <input type="text" id="deskripsi" name="deskripsi" value="<?= e($edit_kat['deskripsi'] ?? '') ?>">
                </div>
            </div>
            <div class="aksi-inline">
                <button type="submit" class="btn btn-primary"><?= $edit_kat ? 'Simpan Perubahan' : 'Tambah Kategori' ?></button>
                <?php if ($edit_kat): ?>
                    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=kategori" class="btn btn-outline">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Daftar Kategori Layanan</h2>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th>Jumlah Laporan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar_kategori as $kat): ?>
                        <tr>
                            <td><strong><?= e($kat['nama_kategori']) ?></strong></td>
                            <td><?= e($kat['deskripsi'] ?: '-') ?></td>
                            <td><?= (int) $kat['total_laporan'] ?></td>
                            <td>
                                <div class="aksi-inline">
                                    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php?tab=kategori&edit_kat=<?= (int) $kat['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="POST" action="<?= e(BASE_URL) ?>/pages/hapus.php" class="inline-form" onsubmit="return confirm('Hapus kategori ini?');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="tipe" value="kategori">
                                        <input type="hidden" name="id" value="<?= (int) $kat['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Laporan</div>
            <div class="stat-value"><?= (int) ($stats['total'] ?? 0) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pending</div>
            <div class="stat-value" style="color: var(--warning);"><?= (int) ($stats['pending'] ?? 0) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Diproses</div>
            <div class="stat-value" style="color: var(--info);"><?= (int) ($stats['diproses'] ?? 0) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Selesai</div>
            <div class="stat-value" style="color: var(--success);"><?= (int) ($stats['selesai'] ?? 0) ?></div>
        </div>
    </section>

    <section class="card">
        <h2>Distribusi Laporan per Kategori</h2>
        <?php foreach ($chart_kat as $row): ?>
            <?php $persen = $total_chart > 0 ? round(((int) $row['jumlah'] / $total_chart) * 100) : 0; ?>
            <div class="bar-row">
                <span class="bar-label"><?= e($row['nama_kategori']) ?></span>
                <div class="bar-track"><div class="bar-fill" style="width: <?= $persen ?>%;"></div></div>
                <span class="bar-value"><?= (int) $row['jumlah'] ?> (<?= $persen ?>%)</span>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <form class="filter-bar" method="GET" action="<?= e(BASE_URL) ?>/pages/dashboard.php">
            <input type="text" name="q" placeholder="<?= is_admin() ? 'Cari judul, kode tiket, lokasi, pelapor...' : 'Cari judul, kode tiket, lokasi...' ?>" value="<?= e($keyword) ?>">
            <select name="kategori">
                <option value="0">Semua Kategori</option>
                <?php foreach ($daftar_kategori as $kat): ?>
                    <option value="<?= (int) $kat['id'] ?>" <?= $kategori_id === (int) $kat['id'] ? 'selected' : '' ?>>
                        <?= e($kat['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status">
                <option value="">Semua Status</option>
                <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                <option value="Diproses" <?= $status === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                <option value="Selesai" <?= $status === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
            </select>
            <select name="sort">
                <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
                <option value="dukungan" <?= $sort === 'dukungan' ? 'selected' : '' ?>>Paling Banyak Didukung</option>
                <option value="terlama" <?= $sort === 'terlama' ? 'selected' : '' ?>>Terlama</option>
            </select>
            <button type="submit" class="btn btn-primary">Terapkan</button>
        </form>

        <?php if (!$daftar_laporan): ?>
            <p class="empty-state">Belum ada laporan yang ditemukan.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tiket &amp; Judul</th>
                            <th>Kategori</th>
                            <?php if (is_admin()): ?><th>Pelapor</th><?php endif; ?>
                            <th>Status &amp; Umur</th>
                            <th>Dukungan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftar_laporan as $lap): ?>
                            <?php
                            $umur   = hitung_hari($lap['created_at']);
                            $is_sla = $lap['status'] === 'Pending' && $umur >= 3;
                            ?>
                            <tr class="<?= $is_sla ? 'row-sla' : '' ?>">
                                <td>
                                    <strong><?= e($lap['kode_tiket']) ?></strong>
                                    <?php if ($lap['visibilitas'] === 'privat'): ?>
                                        <span class="badge badge-priv">Privat</span>
                                    <?php endif; ?>
                                    <br><?= e($lap['judul']) ?><br>
                                    <span class="form-hint"><?= e($lap['lokasi']) ?> &bull; Prioritas: <?= e($lap['prioritas']) ?></span>
                                </td>
                                <td><?= e($lap['nama_kategori']) ?></td>
                                <?php if (is_admin()): ?>
                                    <td>
                                        <?= e($lap['nama_lengkap']) ?>
                                        <?= (int) $lap['is_anonim'] === 1 ? '<br><span class="form-hint">(Anonim di publik)</span>' : '' ?>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <div class="badges">
                                        <span class="badge badge-<?= strtolower(e($lap['status'])) ?>"><?= e($lap['status']) ?></span>
                                        <span class="badge <?= $is_sla ? 'badge-sla' : 'badge-umur' ?>">
                                            <?= $umur === 0 ? 'Hari ini' : $umur . ' hari' ?>
                                        </span>
                                    </div>
                                </td>
                                <td>&#9650; <?= (int) $lap['total_dukungan'] ?></td>
                                <td>
                                    <div class="aksi-inline">
                                        <a href="<?= e(BASE_URL) ?>/pages/edit.php?id=<?= (int) $lap['id'] ?>" class="btn btn-outline btn-sm">
                                            <?= is_admin() ? 'Tanggapi' : ($lap['status'] === 'Pending' ? 'Detail / Edit' : 'Detail') ?>
                                        </a>
                                        <?php if (is_admin() || $lap['status'] === 'Pending'): ?>
                                            <form method="POST" action="<?= e(BASE_URL) ?>/pages/hapus.php" class="inline-form" onsubmit="return confirm('Yakin ingin menghapus laporan ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="tipe" value="pengaduan">
                                                <input type="hidden" name="id" value="<?= (int) $lap['id'] ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php render_footer(); ?>