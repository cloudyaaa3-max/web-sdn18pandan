<?php
/**
 * admin/prestasi.php - Kelola data prestasi (daftar, tambah, ubah, hapus, upload foto)
 * Tabel: prestasi (id_prestasi, nama_prestasi, kategori, tingkat, peraih,
 *                  penyelenggara, tanggal_prestasi, keterangan, foto, created_by)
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
function prestasi_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function prestasi_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function prestasi_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Tanggal ---------- */
function prestasi_tanggal_valid(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

/* ---------- Foto ---------- */
function prestasi_foto_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function prestasi_simpan_foto(array $f, ?string &$err): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // tidak ada foto baru
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Upload foto gagal. Coba lagi.';
        return null;
    }
    if ($f['size'] > MAX_UPLOAD_SIZE) {
        $err = 'Ukuran foto maksimal 2 MB.';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $daftarExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($daftarExt[$mime])) {
        $err = 'Format foto harus JPG, PNG, atau WEBP.';
        return null;
    }
    $dir = UPLOAD_DIR . 'prestasi/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan foto tidak bisa dibuat.';
        return null;
    }
    $nama = 'prestasi_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Foto tidak bisa disimpan.';
        return null;
    }
    return 'prestasi/' . $nama;
}

function prestasi_hapus_file_foto(?string $foto): void
{
    $foto = (string)$foto;
    if (strpos($foto, 'prestasi/') === 0) {
        $path = UPLOAD_DIR . 'prestasi/' . basename($foto);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/* ---------- Proses form (POST) ---------- */
$errors = [];
$form   = [];
$mode   = $_GET['aksi'] ?? 'daftar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!prestasi_csrf_cek($_POST['csrf'] ?? null)) {
        prestasi_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect(BASE_URL . '/admin/prestasi.php');
    }

    $aksiPost = $_POST['aksi'] ?? '';

    /* ----- Hapus ----- */
    if ($aksiPost === 'hapus') {
        $id = (int)($_POST['id_prestasi'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT foto FROM prestasi WHERE id_prestasi = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if ($lama) {
                $pdo->prepare('DELETE FROM prestasi WHERE id_prestasi = ?')->execute([$id]);
                prestasi_hapus_file_foto($lama['foto']);
                prestasi_set_flash('sukses', 'Data prestasi berhasil dihapus.');
            } else {
                prestasi_set_flash('gagal', 'Data prestasi tidak ditemukan.');
            }
        } catch (Throwable $e) {
            error_log('Hapus prestasi gagal: ' . $e->getMessage());
            prestasi_set_flash('gagal', 'Data prestasi tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/prestasi.php');
    }

    /* ----- Simpan (tambah / ubah) ----- */
    if ($aksiPost === 'simpan') {
        $id = (int)($_POST['id_prestasi'] ?? 0);

        $lama = null;
        if ($id > 0) {
            $st = $pdo->prepare('SELECT foto FROM prestasi WHERE id_prestasi = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if (!$lama) {
                prestasi_set_flash('gagal', 'Data prestasi tidak ditemukan.');
                redirect(BASE_URL . '/admin/prestasi.php');
            }
        }

        $form = [
            'id_prestasi'      => $id,
            'nama_prestasi'    => trim($_POST['nama_prestasi'] ?? ''),
            'kategori'         => trim($_POST['kategori'] ?? ''),
            'tingkat'          => trim($_POST['tingkat'] ?? ''),
            'peraih'           => trim($_POST['peraih'] ?? ''),
            'penyelenggara'    => trim($_POST['penyelenggara'] ?? ''),
            'tanggal_prestasi' => trim($_POST['tanggal_prestasi'] ?? ''),
            'keterangan'       => trim($_POST['keterangan'] ?? ''),
            'foto'             => $lama['foto'] ?? '',
        ];

        if ($form['nama_prestasi'] === '') {
            $errors[] = 'Nama prestasi wajib diisi.';
        } elseif (mb_strlen($form['nama_prestasi']) > 200) {
            $errors[] = 'Nama prestasi maksimal 200 karakter.';
        }
        if (mb_strlen($form['kategori']) > 100) {
            $errors[] = 'Kategori maksimal 100 karakter.';
        }
        if (mb_strlen($form['tingkat']) > 100) {
            $errors[] = 'Tingkat maksimal 100 karakter.';
        }
        if (mb_strlen($form['peraih']) > 150) {
            $errors[] = 'Nama peraih maksimal 150 karakter.';
        }
        if (mb_strlen($form['penyelenggara']) > 150) {
            $errors[] = 'Penyelenggara maksimal 150 karakter.';
        }
        if ($form['tanggal_prestasi'] !== '' && !prestasi_tanggal_valid($form['tanggal_prestasi'])) {
            $errors[] = 'Format tanggal prestasi tidak valid.';
        }

        $fotoBaru = null;
        if (!$errors && isset($_FILES['foto'])) {
            $errFoto = null;
            $fotoBaru = prestasi_simpan_foto($_FILES['foto'], $errFoto);
            if ($errFoto) {
                $errors[] = $errFoto;
            }
        }

        if (!$errors) {
            try {
                $tgl = $form['tanggal_prestasi'] ?: null;
                if ($id > 0) {
                    $hapusFoto = !empty($_POST['hapus_foto']);
                    $fotoAkhir = $fotoBaru ?? ($hapusFoto ? null : $lama['foto']);
                    $pdo->prepare(
                        'UPDATE prestasi SET nama_prestasi=?, kategori=?, tingkat=?, peraih=?, penyelenggara=?, tanggal_prestasi=?, keterangan=?, foto=? WHERE id_prestasi=?'
                    )->execute([
                        $form['nama_prestasi'], $form['kategori'] ?: null, $form['tingkat'] ?: null,
                        $form['peraih'] ?: null, $form['penyelenggara'] ?: null, $tgl,
                        $form['keterangan'] ?: null, $fotoAkhir ?: null, $id,
                    ]);
                    if ($fotoBaru || $hapusFoto) {
                        prestasi_hapus_file_foto($lama['foto']);
                    }
                    prestasi_set_flash('sukses', 'Data prestasi berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO prestasi (nama_prestasi, kategori, tingkat, peraih, penyelenggara, tanggal_prestasi, keterangan, foto) VALUES (?,?,?,?,?,?,?,?)'
                    )->execute([
                        $form['nama_prestasi'], $form['kategori'] ?: null, $form['tingkat'] ?: null,
                        $form['peraih'] ?: null, $form['penyelenggara'] ?: null, $tgl,
                        $form['keterangan'] ?: null, $fotoBaru,
                    ]);
                    prestasi_set_flash('sukses', 'Prestasi baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/prestasi.php');
            } catch (Throwable $e) {
                error_log('Simpan prestasi gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($fotoBaru) {
                    prestasi_hapus_file_foto($fotoBaru);
                }
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }
}

if (!in_array($mode, ['daftar', 'tambah', 'edit'], true)) {
    $mode = 'daftar';
}

/* ---------- Siapkan data tampilan ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$daftarPrestasi = [];
$galatDaftar = null;
if ($mode === 'daftar') {
    try {
        $daftarPrestasi = $pdo->query(
            'SELECT * FROM prestasi ORDER BY tanggal_prestasi DESC, id_prestasi DESC'
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('Ambil prestasi gagal: ' . $e->getMessage());
        $galatDaftar = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            ? $e->getMessage()
            : 'Daftar prestasi gagal dimuat.';
    }
}

if ($mode === 'tambah' && !$form) {
    $form = ['id_prestasi' => 0, 'nama_prestasi' => '', 'kategori' => '', 'tingkat' => '',
             'peraih' => '', 'penyelenggara' => '', 'tanggal_prestasi' => '', 'keterangan' => '', 'foto' => ''];
}

if ($mode === 'edit' && !$form) {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM prestasi WHERE id_prestasi = ?');
    $st->execute([$id]);
    $form = $st->fetch();
    if (!$form) {
        prestasi_set_flash('gagal', 'Data prestasi tidak ditemukan.');
        redirect(BASE_URL . '/admin/prestasi.php');
    }
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = prestasi_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', false],
    ['Pengumuman', 'pengumuman.php', false], ['Prestasi', 'prestasi.php', true],
    ['Fasilitas', 'fasilitas.php', false], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Prestasi - SDN 18 Pandan</title>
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
  .panel{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:18px;overflow-x:auto;margin-bottom:18px}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:10px;border-bottom:1px solid var(--garis);vertical-align:middle}
  th{color:var(--abu);font-weight:600;font-size:12px;text-transform:uppercase}
  .foto-kecil{width:64px;height:44px;border-radius:6px;object-fit:cover;background:#e9eeeb;display:block}
  .tanpa-foto{width:64px;height:44px;border-radius:6px;background:#e9eeeb;display:flex;align-items:center;justify-content:center;color:var(--abu);font-size:11px}
  .aksi{display:flex;gap:6px;flex-wrap:wrap}
  .aksi form{display:inline}
  .notif{padding:12px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
  .notif.sukses{background:#dcf3e6;color:var(--hijau-tua)}
  .notif.gagal{background:#fbe3e0;color:#a02f23}
  .notif ul{margin-left:18px}
  .form-grid{display:grid;gap:14px;max-width:760px}
  .dua-kolom{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
  input[type=text],input[type=date],textarea,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .foto-saat-ini{width:160px;height:100px;border-radius:10px;object-fit:cover;margin-bottom:8px;display:block}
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
      <strong>Kelola Prestasi</strong>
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
    <?php if ($galatDaftar): ?>
      <div class="notif gagal">Gagal memuat data: <?= h($galatDaftar) ?></div>
    <?php endif; ?>

<?php if ($mode === 'daftar'): ?>

    <div class="judul">
      <h1>Data Prestasi (<?= count($daftarPrestasi) ?>)</h1>
      <a class="btn" href="prestasi.php?aksi=tambah">+ Tambah Prestasi</a>
    </div>
    <div class="panel">
      <?php if ($daftarPrestasi): ?>
      <table>
        <thead><tr><th>Foto</th><th>Prestasi</th><th>Peraih</th><th>Kategori</th><th>Tingkat</th><th>Tanggal</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarPrestasi as $p): $url = prestasi_foto_url($p['foto']); ?>
          <tr>
            <td>
              <?php if ($url): ?><img class="foto-kecil" src="<?= h($url) ?>" alt="">
              <?php else: ?><div class="tanpa-foto">Foto</div><?php endif; ?>
            </td>
            <td><?= h($p['nama_prestasi']) ?></td>
            <td><?= h($p['peraih'] ?? '-') ?></td>
            <td><?= h($p['kategori'] ?? '-') ?></td>
            <td><?= h($p['tingkat'] ?? '-') ?></td>
            <td><?= $p['tanggal_prestasi'] ? h(date('d-m-Y', strtotime($p['tanggal_prestasi']))) : '-' ?></td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="prestasi.php?aksi=edit&id=<?= (int)$p['id_prestasi'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus prestasi ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_prestasi" value="<?= (int)$p['id_prestasi'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data prestasi.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Prestasi' : 'Tambah Prestasi' ?></h1>
      <a class="btn btn-abu" href="prestasi.php">← Kembali</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_prestasi" value="<?= (int)($form['id_prestasi'] ?? 0) ?>">

        <div>
          <label for="nama_prestasi">Nama Prestasi *</label>
          <input type="text" id="nama_prestasi" name="nama_prestasi" maxlength="200" required value="<?= h($form['nama_prestasi'] ?? '') ?>">
          <div class="bantu">Contoh: Juara 1 Lomba Cerdas Cermat</div>
        </div>

        <div>
          <label for="peraih">Peraih</label>
          <input type="text" id="peraih" name="peraih" maxlength="150" value="<?= h($form['peraih'] ?? '') ?>">
          <div class="bantu">Nama siswa, guru, atau tim sekolah.</div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="kategori">Kategori</label>
            <input type="text" id="kategori" name="kategori" maxlength="100" list="daftar-kategori" value="<?= h($form['kategori'] ?? '') ?>">
            <datalist id="daftar-kategori">
              <option value="Akademik"><option value="Olahraga"><option value="Seni dan Budaya">
              <option value="Keagamaan"><option value="Kepramukaan"><option value="Lainnya">
            </datalist>
          </div>
          <div>
            <label for="tingkat">Tingkat</label>
            <input type="text" id="tingkat" name="tingkat" maxlength="100" list="daftar-tingkat" value="<?= h($form['tingkat'] ?? '') ?>">
            <datalist id="daftar-tingkat">
              <option value="Sekolah"><option value="Gugus"><option value="Kecamatan">
              <option value="Kabupaten"><option value="Provinsi"><option value="Nasional"><option value="Internasional">
            </datalist>
          </div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="penyelenggara">Penyelenggara</label>
            <input type="text" id="penyelenggara" name="penyelenggara" maxlength="150" value="<?= h($form['penyelenggara'] ?? '') ?>">
          </div>
          <div>
            <label for="tanggal_prestasi">Tanggal Prestasi</label>
            <input type="date" id="tanggal_prestasi" name="tanggal_prestasi" value="<?= h($form['tanggal_prestasi'] ?? '') ?>">
          </div>
        </div>

        <div>
          <label for="keterangan">Keterangan</label>
          <textarea id="keterangan" name="keterangan"><?= h($form['keterangan'] ?? '') ?></textarea>
        </div>

        <div>
          <label for="foto">Foto</label>
          <?php $urlFoto = prestasi_foto_url($form['foto'] ?? ''); if ($urlFoto): ?>
            <img class="foto-saat-ini" src="<?= h($urlFoto) ?>" alt="Foto saat ini">
          <?php endif; ?>
          <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp">
          <div class="bantu">JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlFoto ? ' Kosongkan jika tidak ingin mengganti foto.' : '' ?></div>
          <?php if ($urlFoto): ?>
            <label class="cek" style="margin-top:8px">
              <input type="checkbox" name="hapus_foto" value="1">
              Hapus foto ini (tanpa foto pengganti)
            </label>
          <?php endif; ?>
        </div>

        <div><button class="btn" type="submit">Simpan</button></div>
      </form>
    </div>

<?php endif; ?>
  </main>
</div>

</body>
</html>