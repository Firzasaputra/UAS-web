<?php
require_once __DIR__ . '/config/koneksi.php';

if (($_GET['logout'] ?? '') === '1' && !is_logged_in() && empty($_SESSION['flash'])) {
    set_flash('success', 'Anda telah berhasil logout.');
}

// Toggle Upvote ("Saya Juga Mengalami")
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'upvote') {
    if (!is_logged_in()) {
        set_flash('error', 'Silakan login untuk mendukung laporan.');
        redirect('auth/login.php');
    }
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Token keamanan tidak valid.');
        redirect('index.php#feed');
    }
    toggle_dukungan($conn, (int) ($_POST['pengaduan_id'] ?? 0), (int) $_SESSION['user_id']);
    redirect('index.php#feed');
}

$kode_cari = strtoupper(trim($_GET['kode'] ?? ''));
$tiket     = null;
if ($kode_cari !== '') {
    $stmt = $conn->prepare(
        'SELECT p.id, p.kode_tiket, p.judul, p.lokasi, p.status, p.visibilitas, p.is_anonim,
                p.prioritas, p.isi_laporan, p.bukti_foto, p.bukti_selesai, p.tanggapan_admin,
                p.created_at, p.diproses_at, p.selesai_at, k.nama_kategori, u.nama_lengkap
         FROM pengaduan p
         JOIN kategori k ON k.id = p.kategori_id
         JOIN users u ON u.id = p.user_id
         WHERE p.kode_tiket = ? LIMIT 1'
    );
    $stmt->bind_param('s', $kode_cari);
    $stmt->execute();
    $tiket = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// 2. Kategori & Feed Publik + Pencarian/Filter
$daftar_kategori = $conn->query('SELECT id, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetch_all(MYSQLI_ASSOC);

$keyword     = trim($_GET['q'] ?? '');
$kategori_id = (int) ($_GET['kategori'] ?? 0);
$sort        = $_GET['sort'] ?? 'dukungan';
$uid_aktif   = is_logged_in() ? (int) $_SESSION['user_id'] : 0;

$where  = ["p.visibilitas = 'publik'"];
$types  = 'i';
$params = [$uid_aktif];

if ($keyword !== '') {
    $where[]  = '(p.judul LIKE ? OR p.lokasi LIKE ? OR p.kode_tiket LIKE ?)';
    $types   .= 'sss';
    $like     = "%{$keyword}%";
    array_push($params, $like, $like, $like);
}
if ($kategori_id > 0) {
    $where[]  = 'p.kategori_id = ?';
    $types   .= 'i';
    $params[] = $kategori_id;
}

$order_by = ($sort === 'terbaru') ? 'p.created_at DESC' : 'total_dukungan DESC, p.created_at DESC';

$sql_feed = 'SELECT p.id, p.kode_tiket, p.judul, p.lokasi, p.status, p.is_anonim,
                    p.prioritas, p.bukti_foto, p.created_at, k.nama_kategori, u.nama_lengkap,
                    COUNT(d.id) AS total_dukungan,
                    MAX(CASE WHEN d.user_id = ? THEN 1 ELSE 0 END) AS sudah_dukung
             FROM pengaduan p
             JOIN kategori k ON k.id = p.kategori_id
             JOIN users u ON u.id = p.user_id
             LEFT JOIN dukungan d ON d.pengaduan_id = p.id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY p.id, k.nama_kategori, u.nama_lengkap
             ORDER BY ' . $order_by;

$stmt_f = $conn->prepare($sql_feed);
$stmt_f->bind_param($types, ...$params);
$stmt_f->execute();
$feeds = $stmt_f->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_f->close();

render_header('Beranda & Lacak Tiket');
?>

<section class="hero-box">
    <h1>Suarakan Kendala Kampus, Pantau Transparan.</h1>
    <p>Lacak progres pengaduan tanpa perlu login menggunakan kode tiket, atau dukung laporan fasilitas publik agar segera diprioritaskan.</p>
    <form class="track-form" method="GET" action="<?= e(BASE_URL) ?>/index.php">
        <input type="text" name="kode" placeholder="Masukkan kode tiket (mis. LPR-<?= date('Y') ?>-0001)" value="<?= e($kode_cari) ?>" required>
        <button type="submit" class="btn btn-track">Lacak Laporan</button>
    </form>
</section>

<?php if ($kode_cari !== ''): ?>
<section class="card" id="hasil-lacak">
    <div class="section-head">
        <h2>Hasil Pelacakan: <?= e($kode_cari) ?></h2>
        <a href="<?= e(BASE_URL) ?>/index.php" class="btn btn-outline btn-sm">Tutup</a>
    </div>

    <?php if (!$tiket): ?>
        <p class="empty-state">Kode tiket <strong><?= e($kode_cari) ?></strong> tidak ditemukan. Periksa kembali penulisan kode tiket.</p>
    <?php else: ?>
        <?php $umur = hitung_hari($tiket['created_at']); ?>
        <div class="badges" style="margin-bottom: 10px;">
            <span class="badge badge-<?= strtolower(e($tiket['status'])) ?>"><?= e($tiket['status']) ?></span>
            <span class="badge badge-priv"><?= e($tiket['nama_kategori']) ?></span>
            <span class="badge badge-priv">Prioritas: <?= e($tiket['prioritas']) ?></span>
            <?php if ($tiket['visibilitas'] === 'privat'): ?>
                <span class="badge badge-priv">Privat</span>
            <?php endif; ?>
            <span class="badge <?= ($tiket['status'] === 'Pending' && $umur >= 3) ? 'badge-sla' : 'badge-umur' ?>">
                <?= $umur === 0 ? 'Hari ini' : $umur . ' hari lalu' ?>
            </span>
        </div>

        <?php render_timeline($tiket); ?>

        <?php if ($tiket['visibilitas'] === 'privat'): ?>
            <p class="form-hint">
                Laporan ini bersifat <strong>Privat</strong>. Status tiket ditampilkan secara umum; detail keluhan dan foto hanya dapat diakses oleh pelapor atau admin setelah login.
            </p>
        <?php else: ?>
            <h3 style="margin: 10px 0 6px;"><?= e($tiket['judul']) ?></h3>
            <p class="feed-meta" style="margin-bottom: 10px;">
                Lokasi: <?= e($tiket['lokasi']) ?> &bull; Pelapor: <?= e(samarkan_nama($tiket['nama_lengkap'], (bool) $tiket['is_anonim'])) ?>
            </p>
            <p><?= nl2br(e($tiket['isi_laporan'])) ?></p>

            <?php render_before_after($tiket); ?>

            <?php if ($tiket['tanggapan_admin']): ?>
                <div class="card sub-card">
                    <strong>Tanggapan Admin:</strong>
                    <p><?= nl2br(e($tiket['tanggapan_admin'])) ?></p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<section id="feed">
    <div class="section-head">
        <h2>Feed Pengaduan Publik</h2>
        <?php if (!is_admin()): ?>
            <a href="<?= e(BASE_URL) ?>/pages/tambah.php" class="btn btn-primary btn-sm">+ Ajukan Laporan</a>
        <?php endif; ?>
    </div>

    <form class="filter-bar" method="GET" action="<?= e(BASE_URL) ?>/index.php#feed">
        <input type="text" name="q" placeholder="Cari judul, lokasi, atau kode tiket..." value="<?= e($keyword) ?>">
        <select name="kategori">
            <option value="0">Semua Kategori</option>
            <?php foreach ($daftar_kategori as $kat): ?>
                <option value="<?= (int) $kat['id'] ?>" <?= $kategori_id === (int) $kat['id'] ? 'selected' : '' ?>>
                    <?= e($kat['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="sort">
            <option value="dukungan" <?= $sort === 'dukungan' ? 'selected' : '' ?>>Paling Banyak Didukung</option>
            <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
        </select>
        <button type="submit" class="btn btn-outline">Filter</button>
    </form>

    <?php if (!$feeds): ?>
        <div class="card empty-state">Belum ada laporan publik yang cocok dengan filter.</div>
    <?php else: ?>
        <div class="feed-grid">
            <?php foreach ($feeds as $item): ?>
                <?php $umur_item = hitung_hari($item['created_at']); ?>
                <article class="feed-card prio-<?= strtolower(e($item['prioritas'])) ?>">
                    <img src="<?= e(BASE_URL) ?>/assets/uploads/<?= e($item['bukti_foto']) ?>" alt="Foto <?= e($item['judul']) ?>">
                    <div class="feed-body">
                        <div class="badges">
                            <span class="badge badge-<?= strtolower(e($item['status'])) ?>"><?= e($item['status']) ?></span>
                            <span class="badge badge-priv"><?= e($item['nama_kategori']) ?></span>
                            <?php if ($item['status'] === 'Pending' && $umur_item >= 3): ?>
                                <span class="badge badge-sla"><?= $umur_item ?> hari</span>
                            <?php endif; ?>
                        </div>
                        <h3><?= e($item['judul']) ?></h3>
                        <p class="feed-meta">
                            <strong><?= e($item['kode_tiket']) ?></strong> &bull; <?= e($item['lokasi']) ?><br>
                            Oleh <?= e(samarkan_nama($item['nama_lengkap'], (bool) $item['is_anonim'])) ?> &bull; <?= e(date('d M Y', strtotime($item['created_at']))) ?>
                        </p>
                        <div class="feed-footer">
                            <form method="POST" action="<?= e(BASE_URL) ?>/index.php" class="inline-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="aksi" value="upvote">
                                <input type="hidden" name="pengaduan_id" value="<?= (int) $item['id'] ?>">
                                <button type="submit" class="btn-upvote <?= (int) $item['sudah_dukung'] === 1 ? 'active' : '' ?>" title="Saya juga mengalami masalah ini">
                                    &#9650; Dukung (<?= (int) $item['total_dukungan'] ?>)
                                </button>
                            </form>
                            <?php if (is_logged_in()): ?>
                                <a href="<?= e(BASE_URL) ?>/pages/edit.php?id=<?= (int) $item['id'] ?>" class="btn btn-outline btn-sm">Detail</a>
                            <?php else: ?>
                                <a href="<?= e(BASE_URL) ?>/index.php?kode=<?= e(urlencode($item['kode_tiket'])) ?>#hasil-lacak" class="btn btn-outline btn-sm">Lacak</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>