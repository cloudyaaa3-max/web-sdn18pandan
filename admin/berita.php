<?php
/**
 * admin/berita.php - Kelola berita (daftar, tambah, ubah, hapus, gambar sampul, status)
 *                    dan kategori berita.
 * Tabel: berita (id_berita, id_kategori, judul, slug, ringkasan, isi_berita,
 *                gambar_utama, tanggal_publikasi, status, created_by, updated_at)
 *        kategori_berita (id_kategori, nama_kategori, slug, deskripsi)
 */
require_once __DIR__ . '/../config/koneksi.php';

if (!sudah_login()) {
    redirect(BASE_URL . '/admin/login.php');
}

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------- CSRF khusus halaman admin ---------- */
function berita_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function berita_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function berita_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Slug ---------- */
function berita_slugify(string $teks, string $cadangan): string
{
    $s = mb_strtolower(trim($teks), 'UTF-8');
    $s = preg_replace('/[^a-z0-9]+/u', '-', $s);
    $s = trim((string)$s, '-');
    return $s !== '' ? $s : $cadangan;
}

function berita_slug_unik(PDO $pdo, string $tabel, string $kolomId, string $dasar, int $id, int $maks): string
{
    $izin = ['berita' => 'id_berita', 'kategori_berita' => 'id_kategori'];
    if (!isset($izin[$tabel]) || $izin[$tabel] !== $kolomId) {
        throw new InvalidArgumentException('Tabel tidak valid.');
    }
    $dasar = rtrim(mb_substr($dasar, 0, $maks - 8), '-');
    $slug  = $dasar;
    $n     = 2;
    $st = $pdo->prepare("SELECT COUNT(*) FROM $tabel WHERE slug = ? AND $kolomId <> ?");
    while (true) {
        $st->execute([$slug, $id]);
        if ((int)$st->fetchColumn() === 0) {
            return $slug;
        }
        $slug = $dasar . '-' . $n++;
    }
}

/* ---------- Gambar sampul ---------- */
function berita_gambar_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function berita_simpan_gambar(array $f, ?string &$err): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // tidak ada gambar baru
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Upload gambar gagal. Coba lagi.';
        return null;
    }
    if ($f['size'] > MAX_UPLOAD_SIZE) {
        $err = 'Ukuran gambar maksimal 2 MB.';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $daftarExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($daftarExt[$mime])) {
        $err = 'Format gambar harus JPG, PNG, atau WEBP.';
        return null;
    }
    $dir = UPLOAD_DIR . 'berita/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan gambar tidak bisa dibuat.';
        return null;
    }
    $nama = 'berita_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Gambar tidak bisa disimpan.';
        return null;
    }
    return 'berita/' . $nama;
}

function berita_hapus_file_gambar(?string $gambar): void
{
    $gambar = (string)$gambar;
    if (strpos($gambar, 'berita/') === 0) {
        $path = UPLOAD_DIR . 'berita/' . basename($gambar);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/* ---------- Proses form (POST) ---------- */
$errors  = [];
$form    = [];
$katForm = null;
$mode    = $_GET['aksi'] ?? 'daftar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!berita_csrf_cek($_POST['csrf'] ?? null)) {
        berita_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect(BASE_URL . '/admin/berita.php');
    }

    $aksiPost = $_POST['aksi'] ?? '';

    /* ----- Hapus berita ----- */
    if ($aksiPost === 'hapus') {
        $id = (int)($_POST['id_berita'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT gambar_utama FROM berita WHERE id_berita = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if ($lama) {
                $pdo->prepare('DELETE FROM berita WHERE id_berita = ?')->execute([$id]);
                berita_hapus_file_gambar($lama['gambar_utama']);
                berita_set_flash('sukses', 'Berita berhasil dihapus.');
            } else {
                berita_set_flash('gagal', 'Berita tidak ditemukan.');
            }
        } catch (Throwable $e) {
            error_log('Hapus berita gagal: ' . $e->getMessage());
            berita_set_flash('gagal', 'Berita tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/berita.php');
    }

    /* ----- Simpan berita (tambah / ubah) ----- */
    if ($aksiPost === 'simpan') {
        $id = (int)($_POST['id_berita'] ?? 0);

        $lama = null;
        if ($id > 0) {
            $st = $pdo->prepare('SELECT gambar_utama, slug FROM berita WHERE id_berita = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if (!$lama) {
                berita_set_flash('gagal', 'Berita tidak ditemukan.');
                redirect(BASE_URL . '/admin/berita.php');
            }
        }

        $form = [
            'id_berita'         => $id,
            'id_kategori'       => (int)($_POST['id_kategori'] ?? 0),
            'judul'             => trim($_POST['judul'] ?? ''),
            'ringkasan'         => trim($_POST['ringkasan'] ?? ''),
            'isi_berita'        => trim($_POST['isi_berita'] ?? ''),
            'tanggal_publikasi' => trim($_POST['tanggal_publikasi'] ?? ''),
            'status'            => (($_POST['status'] ?? '') === 'terbit') ? 'terbit' : 'draft',
            'gambar_utama'      => $lama['gambar_utama'] ?? '',
        ];

        if ($form['judul'] === '') {
            $errors[] = 'Judul wajib diisi.';
        } elseif (mb_strlen($form['judul']) > 200) {
            $errors[] = 'Judul maksimal 200 karakter.';
        }

        $cekKat = $pdo->prepare('SELECT COUNT(*) FROM kategori_berita WHERE id_kategori = ?');
        $cekKat->execute([$form['id_kategori']]);
        if ((int)$cekKat->fetchColumn() === 0) {
            $errors[] = 'Pilih kategori berita.';
        }

        if (mb_strlen($form['ringkasan']) > 500) {
            $errors[] = 'Ringkasan maksimal 500 karakter.';
        }
        if ($form['isi_berita'] === '') {
            $errors[] = 'Isi berita wajib diisi.';
        }

        $tglSql = null;
        if ($form['tanggal_publikasi'] !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $form['tanggal_publikasi']);
            if (!$dt) {
                $errors[] = 'Format tanggal publikasi tidak valid.';
            } else {
                $tglSql = $dt->format('Y-m-d H:i:s');
            }
        } elseif ($form['status'] === 'terbit') {
            $tglSql = date('Y-m-d H:i:s'); // terbit tanpa tanggal: pakai waktu sekarang
        }

        $gambarBaru = null;
        if (!$errors && isset($_FILES['gambar_utama'])) {
            $errGambar = null;
            $gambarBaru = berita_simpan_gambar($_FILES['gambar_utama'], $errGambar);
            if ($errGambar) {
                $errors[] = $errGambar;
            }
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $hapusGambar = !empty($_POST['hapus_gambar']);
                    $gambarAkhir = $gambarBaru ?? ($hapusGambar ? null : $lama['gambar_utama']);
                    $pdo->prepare(
                        'UPDATE berita SET id_kategori=?, judul=?, ringkasan=?, isi_berita=?, gambar_utama=?, tanggal_publikasi=?, status=? WHERE id_berita=?'
                    )->execute([
                        $form['id_kategori'], $form['judul'], $form['ringkasan'] ?: null,
                        $form['isi_berita'], $gambarAkhir ?: null, $tglSql, $form['status'], $id,
                    ]);
                    if ($gambarBaru || $hapusGambar) {
                        berita_hapus_file_gambar($lama['gambar_utama']);
                    }
                    berita_set_flash('sukses', 'Berita berhasil diperbarui.');
                } else {
                    $slug = berita_slug_unik(
                        $pdo, 'berita', 'id_berita',
                        berita_slugify($form['judul'], 'berita'), 0, 220
                    );
                    $pdo->prepare(
                        'INSERT INTO berita (id_kategori, judul, slug, ringkasan, isi_berita, gambar_utama, tanggal_publikasi, status) VALUES (?,?,?,?,?,?,?,?)'
                    )->execute([
                        $form['id_kategori'], $form['judul'], $slug, $form['ringkasan'] ?: null,
                        $form['isi_berita'], $gambarBaru, $tglSql, $form['status'],
                    ]);
                    berita_set_flash('sukses', 'Berita baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/berita.php');
            } catch (Throwable $e) {
                error_log('Simpan berita gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($gambarBaru) {
                    berita_hapus_file_gambar($gambarBaru);
                }
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }

    /* ----- Hapus kategori ----- */
    if ($aksiPost === 'kat_hapus') {
        $idk = (int)($_POST['id_kategori'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM berita WHERE id_kategori = ?');
            $st->execute([$idk]);
            if ((int)$st->fetchColumn() > 0) {
                berita_set_flash('gagal', 'Kategori masih dipakai berita, tidak bisa dihapus.');
            } else {
                $pdo->prepare('DELETE FROM kategori_berita WHERE id_kategori = ?')->execute([$idk]);
                berita_set_flash('sukses', 'Kategori berhasil dihapus.');
            }
        } catch (Throwable $e) {
            error_log('Hapus kategori gagal: ' . $e->getMessage());
            berita_set_flash('gagal', 'Kategori tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/berita.php?aksi=kategori');
    }

    /* ----- Simpan kategori (tambah / ubah) ----- */
    if ($aksiPost === 'kat_simpan') {
        $idk = (int)($_POST['id_kategori'] ?? 0);
        $katForm = [
            'id_kategori'   => $idk,
            'nama_kategori' => trim($_POST['nama_kategori'] ?? ''),
            'deskripsi'     => trim($_POST['deskripsi'] ?? ''),
        ];

        if ($katForm['nama_kategori'] === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        } elseif (mb_strlen($katForm['nama_kategori']) > 100) {
            $errors[] = 'Nama kategori maksimal 100 karakter.';
        }

        if (!$errors) {
            try {
                if ($idk > 0) {
                    $st = $pdo->prepare('SELECT COUNT(*) FROM kategori_berita WHERE id_kategori = ?');
                    $st->execute([$idk]);
                    if ((int)$st->fetchColumn() === 0) {
                        berita_set_flash('gagal', 'Kategori tidak ditemukan.');
                        redirect(BASE_URL . '/admin/berita.php?aksi=kategori');
                    }
                    $pdo->prepare('UPDATE kategori_berita SET nama_kategori=?, deskripsi=? WHERE id_kategori=?')
                        ->execute([$katForm['nama_kategori'], $katForm['deskripsi'] ?: null, $idk]);
                    berita_set_flash('sukses', 'Kategori berhasil diperbarui.');
                } else {
                    $slug = berita_slug_unik(
                        $pdo, 'kategori_berita', 'id_kategori',
                        berita_slugify($katForm['nama_kategori'], 'kategori'), 0, 150
                    );
                    $pdo->prepare('INSERT INTO kategori_berita (nama_kategori, slug, deskripsi) VALUES (?,?,?)')
                        ->execute([$katForm['nama_kategori'], $slug, $katForm['deskripsi'] ?: null]);
                    berita_set_flash('sukses', 'Kategori baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/berita.php?aksi=kategori');
            } catch (Throwable $e) {
                error_log('Simpan kategori gagal: ' . $e->getMessage());
                $errors[] = 'Kategori tidak bisa disimpan. Periksa isian lalu coba lagi.';
            }
        }
        $mode = 'kategori';
    }
}

if (!in_array($mode, ['daftar', 'tambah', 'edit', 'kategori'], true)) {
    $mode = 'daftar';
}

/* ---------- Siapkan data tampilan ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$daftarKategori = [];
$galatKategori  = null;
try {
    $daftarKategori = $pdo->query('SELECT * FROM kategori_berita ORDER BY nama_kategori ASC')->fetchAll();
} catch (Throwable $e) {
    error_log('Ambil kategori gagal: ' . $e->getMessage());
    $galatKategori = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        ? $e->getMessage()
        : 'Daftar kategori gagal dimuat.';
}
try {
    $hitung = [];
    foreach ($pdo->query('SELECT id_kategori, COUNT(*) AS jml FROM berita GROUP BY id_kategori')->fetchAll() as $r) {
        $hitung[(int)$r['id_kategori']] = (int)$r['jml'];
    }
    foreach ($daftarKategori as $i => $k) {
        $daftarKategori[$i]['jumlah'] = $hitung[(int)$k['id_kategori']] ?? 0;
    }
} catch (Throwable $e) {
    error_log('Hitung berita per kategori gagal: ' . $e->getMessage());
    foreach ($daftarKategori as $i => $k) {
        $daftarKategori[$i]['jumlah'] = 0;
    }
}

$daftarBerita = [];
if ($mode === 'daftar') {
    try {
        $daftarBerita = $pdo->query(
            'SELECT b.id_berita, b.judul, b.gambar_utama, b.tanggal_publikasi, b.status, b.updated_at, k.nama_kategori
             FROM berita b LEFT JOIN kategori_berita k ON k.id_kategori = b.id_kategori
             ORDER BY COALESCE(b.tanggal_publikasi, b.updated_at) DESC, b.id_berita DESC'
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('Ambil berita gagal: ' . $e->getMessage());
    }
}

if ($mode === 'tambah' && !$form) {
    $form = ['id_berita' => 0, 'id_kategori' => 0, 'judul' => '', 'ringkasan' => '',
             'isi_berita' => '', 'tanggal_publikasi' => '', 'status' => 'draft', 'gambar_utama' => ''];
}

if ($mode === 'edit' && !$form) {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM berita WHERE id_berita = ?');
    $st->execute([$id]);
    $form = $st->fetch();
    if (!$form) {
        berita_set_flash('gagal', 'Berita tidak ditemukan.');
        redirect(BASE_URL . '/admin/berita.php');
    }
    $form['tanggal_publikasi'] = $form['tanggal_publikasi']
        ? date('Y-m-d\TH:i', strtotime($form['tanggal_publikasi']))
        : '';
}

if ($mode === 'kategori' && $katForm === null) {
    $katForm = ['id_kategori' => 0, 'nama_kategori' => '', 'deskripsi' => ''];
    $idEdit = (int)($_GET['edit'] ?? 0);
    if ($idEdit > 0) {
        foreach ($daftarKategori as $k) {
            if ((int)$k['id_kategori'] === $idEdit) {
                $katForm = [
                    'id_kategori'   => (int)$k['id_kategori'],
                    'nama_kategori' => $k['nama_kategori'],
                    'deskripsi'     => $k['deskripsi'] ?? '',
                ];
                break;
            }
        }
    }
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = berita_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', true],
    ['Pengumuman', 'pengumuman.php', false], ['Prestasi', 'prestasi.php', false],
    ['Fasilitas', 'fasilitas.php', false], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Berita - SDN 18 Pandan</title>
<style>
  :root{--hijau:#14804a;--hijau-tua:#0e5f37;--bg:#f4f6f5;--teks:#1f2a24;--abu:#6b7a72;--garis:#e2e8e4}
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:system-ui,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--teks);display:flex;min-height:100vh}
  .sidebar{width:240px;background:var(--hijau-tua);color:#fff;padding:20px 0;position:fixed;top:0;bottom:0;left:0;overflow-y:auto;transition:transform .25s;z-index:20}
  .sidebar h2{font-size:16px;padding:0 20px 16px;border-bottom:1px solid rgba(255,255,255,.15);margin-bottom:10px}
  .sidebar a{display:block;padding:11px 20px;color:#d7efe2;text-decoration:none;font-size:14px}
  .sidebar a:hover{background:rgba(255,255,255,.08)}
  .sidebar a.aktif{background:var(--hijau);color:#fff;font-weight:600}
  .utama{flex:1;margin-left:240px;min-width:0}
  .topbar{background:#fff;border-bottom:1px solid var(--garis);padding:12px 24px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:10}
  .topbar .kiri{display:flex;align-items:center;gap:12px}
  .burger{display:none;background:none;border:0;font-size:22px;cursor:pointer}
  .topbar .kanan{display:flex;align-items:center;gap:14px;font-size:14px}
  .btn{display:inline-block;border:0;border-radius:6px;padding:8px 14px;font-size:13px;cursor:pointer;text-decoration:none;color:#fff;background:var(--hijau)}
  .btn:hover{background:var(--hijau-tua)}
  .btn-merah{background:#c0392b}.btn-merah:hover{background:#a02f23}
  .btn-abu{background:#8a968f}.btn-abu:hover{background:#6f7b74}
  .btn-kecil{padding:5px 10px;font-size:12px}
  .isi{padding:24px}
  .judul{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;flex-wrap:wrap}
  .judul h1{font-size:20px}
  .judul .tombol{display:flex;gap:8px;flex-wrap:wrap}
  .panel{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:18px;overflow-x:auto;margin-bottom:18px}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:10px;border-bottom:1px solid var(--garis);vertical-align:middle}
  th{color:var(--abu);font-weight:600;font-size:12px;text-transform:uppercase}
  .sampul-kecil{width:64px;height:44px;border-radius:6px;object-fit:cover;background:#e9eeeb;display:block}
  .tanpa-gambar{width:64px;height:44px;border-radius:6px;background:#e9eeeb;display:flex;align-items:center;justify-content:center;color:var(--abu);font-size:11px}
  .lencana{display:inline-block;padding:3px 9px;border-radius:12px;font-size:12px}
  .aktif-ya{background:#dcf3e6;color:var(--hijau-tua)}
  .aktif-tidak{background:#eceeed;color:var(--abu)}
  .aksi{display:flex;gap:6px;flex-wrap:wrap}
  .aksi form{display:inline}
  .notif{padding:12px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
  .notif.sukses{background:#dcf3e6;color:var(--hijau-tua)}
  .notif.gagal{background:#fbe3e0;color:#a02f23}
  .notif ul{margin-left:18px}
  .form-grid{display:grid;gap:14px;max-width:760px}
  .dua-kolom{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
  input[type=text],input[type=datetime-local],select,textarea,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  textarea.panjang{min-height:260px}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .gambar-saat-ini{width:160px;height:100px;border-radius:10px;object-fit:cover;margin-bottom:8px;display:block}
  .kosong{color:var(--abu);padding:20px 0;text-align:center}
  @media(max-width:800px){
    .sidebar{transform:translateX(-100%)}.sidebar.buka{transform:none}
    .utama{margin-left:0}.burger{display:block}.isi{padding:16px}
    .dua-kolom{grid-template-columns:1fr}
  }
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <h2>SDN 18 Pandan<br><small style="font-weight:400;opacity:.8">Panel Admin</small></h2>
  <?php foreach ($menu as [$nama, $url, $aktif]): ?>
    <a href="<?= h($url) ?>" class="<?= $aktif ? 'aktif' : '' ?>"><?= h($nama) ?></a>
  <?php endforeach; ?>
</aside>

<div class="utama">
  <header class="topbar">
    <div class="kiri">
      <button class="burger" onclick="document.getElementById('sidebar').classList.toggle('buka')" aria-label="Menu">☰</button>
      <strong>Kelola Berita</strong>
    </div>
    <div class="kanan">
      <span>Halo, <?= h($namaAdmin) ?></span>
      <a class="btn btn-merah" href="<?= h(BASE_URL) ?>/admin/logout.php">Keluar</a>
    </div>
  </header>

  <main class="isi">
    <?php if ($flash): ?>
      <div class="notif <?= h($flash['tipe']) ?>"><?= h($flash['pesan']) ?></div>
    <?php endif; ?>
    <?php if ($galatKategori): ?>
      <div class="notif gagal">Gagal memuat kategori: <?= h($galatKategori) ?></div>
    <?php endif; ?>

<?php if ($mode === 'daftar'): ?>

    <div class="judul">
      <h1>Data Berita (<?= count($daftarBerita) ?>)</h1>
      <div class="tombol">
        <a class="btn btn-abu" href="berita.php?aksi=kategori">Kelola Kategori</a>
        <a class="btn" href="berita.php?aksi=tambah">+ Tambah Berita</a>
      </div>
    </div>
    <div class="panel">
      <?php if ($daftarBerita): ?>
      <table>
        <thead><tr><th>Sampul</th><th>Judul</th><th>Kategori</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarBerita as $b): $url = berita_gambar_url($b['gambar_utama']); ?>
          <tr>
            <td>
              <?php if ($url): ?><img class="sampul-kecil" src="<?= h($url) ?>" alt="">
              <?php else: ?><div class="tanpa-gambar">Gambar</div><?php endif; ?>
            </td>
            <td><?= h($b['judul']) ?></td>
            <td><?= h($b['nama_kategori'] ?? '-') ?></td>
            <td><?= $b['tanggal_publikasi'] ? h(date('d-m-Y H:i', strtotime($b['tanggal_publikasi']))) : '-' ?></td>
            <td>
              <?php if ($b['status'] === 'terbit'): ?><span class="lencana aktif-ya">Terbit</span>
              <?php else: ?><span class="lencana aktif-tidak">Draft</span><?php endif; ?>
            </td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="berita.php?aksi=edit&id=<?= (int)$b['id_berita'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus berita ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_berita" value="<?= (int)$b['id_berita'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada berita.</p>
      <?php endif; ?>
    </div>

<?php elseif ($mode === 'kategori'): ?>

    <div class="judul">
      <h1>Kategori Berita (<?= count($daftarKategori) ?>)</h1>
      <a class="btn btn-abu" href="berita.php">← Kembali ke Berita</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="panel">
      <h3 style="font-size:15px;margin-bottom:12px"><?= $katForm['id_kategori'] > 0 ? 'Ubah Kategori' : 'Tambah Kategori' ?></h3>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="kat_simpan">
        <input type="hidden" name="id_kategori" value="<?= (int)$katForm['id_kategori'] ?>">
        <div>
          <label for="nama_kategori">Nama Kategori *</label>
          <input type="text" id="nama_kategori" name="nama_kategori" maxlength="100" required value="<?= h($katForm['nama_kategori']) ?>">
        </div>
        <div>
          <label for="deskripsi">Deskripsi</label>
          <textarea id="deskripsi" name="deskripsi"><?= h($katForm['deskripsi']) ?></textarea>
        </div>
        <div class="aksi">
          <button class="btn" type="submit">Simpan</button>
          <?php if ($katForm['id_kategori'] > 0): ?>
            <a class="btn btn-abu" href="berita.php?aksi=kategori">Batal ubah</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div class="panel">
      <?php if ($daftarKategori): ?>
      <table>
        <thead><tr><th>Nama</th><th>Slug</th><th>Jumlah Berita</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarKategori as $k): ?>
          <tr>
            <td><?= h($k['nama_kategori']) ?></td>
            <td><?= h($k['slug']) ?></td>
            <td><?= (int)$k['jumlah'] ?></td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="berita.php?aksi=kategori&edit=<?= (int)$k['id_kategori'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus kategori ini?');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="kat_hapus">
                  <input type="hidden" name="id_kategori" value="<?= (int)$k['id_kategori'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada kategori.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Berita' : 'Tambah Berita' ?></h1>
      <a class="btn btn-abu" href="berita.php">← Kembali</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if (!$daftarKategori): ?>
      <div class="notif gagal">Belum ada kategori. <a href="berita.php?aksi=kategori">Buat kategori dulu</a>, baru tambah berita.</div>
    <?php else: ?>
    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_berita" value="<?= (int)($form['id_berita'] ?? 0) ?>">

        <div>
          <label for="judul">Judul *</label>
          <input type="text" id="judul" name="judul" maxlength="200" required value="<?= h($form['judul'] ?? '') ?>">
        </div>

        <div class="dua-kolom">
          <div>
            <label for="id_kategori">Kategori *</label>
            <select id="id_kategori" name="id_kategori" required>
              <option value="">- Pilih kategori -</option>
              <?php foreach ($daftarKategori as $k): ?>
                <option value="<?= (int)$k['id_kategori'] ?>" <?= (int)($form['id_kategori'] ?? 0) === (int)$k['id_kategori'] ? 'selected' : '' ?>><?= h($k['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="status">Status</label>
            <select id="status" name="status">
              <option value="draft" <?= ($form['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft (belum tampil)</option>
              <option value="terbit" <?= ($form['status'] ?? '') === 'terbit' ? 'selected' : '' ?>>Terbit (tampil di website)</option>
            </select>
          </div>
        </div>

        <div>
          <label for="tanggal_publikasi">Tanggal Publikasi</label>
          <input type="datetime-local" id="tanggal_publikasi" name="tanggal_publikasi" value="<?= h($form['tanggal_publikasi'] ?? '') ?>">
          <div class="bantu">Kosongkan untuk memakai waktu sekarang saat status Terbit.</div>
        </div>

        <div>
          <label for="ringkasan">Ringkasan</label>
          <textarea id="ringkasan" name="ringkasan" maxlength="500"><?= h($form['ringkasan'] ?? '') ?></textarea>
          <div class="bantu">Maksimal 500 karakter. Tampil di daftar berita.</div>
        </div>

        <div>
          <label for="isi_berita">Isi Berita *</label>
          <textarea id="isi_berita" name="isi_berita" class="panjang" required><?= h($form['isi_berita'] ?? '') ?></textarea>
        </div>

        <div>
          <label for="gambar_utama">Gambar Sampul</label>
          <?php $urlGambar = berita_gambar_url($form['gambar_utama'] ?? ''); if ($urlGambar): ?>
            <img class="gambar-saat-ini" src="<?= h($urlGambar) ?>" alt="Gambar saat ini">
          <?php endif; ?>
          <input type="file" id="gambar_utama" name="gambar_utama" accept="image/jpeg,image/png,image/webp">
          <div class="bantu">JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlGambar ? ' Kosongkan jika tidak ingin mengganti gambar.' : '' ?></div>
          <?php if ($urlGambar): ?>
            <label class="cek" style="margin-top:8px">
              <input type="checkbox" name="hapus_gambar" value="1">
              Hapus gambar ini (tanpa gambar pengganti)
            </label>
          <?php endif; ?>
        </div>

        <div><button class="btn" type="submit">Simpan</button></div>
      </form>
    </div>
    <?php endif; ?>

<?php endif; ?>
  </main>
</div>

</body>
</html>