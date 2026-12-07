<?php
/**
 * admin/guru.php - Kelola data guru (daftar, tambah, ubah, hapus, upload foto)
 * Tabel: guru (id_guru, nama_guru, kategori, jenis_kelamin, pangkat_golongan,
 *              tempat_lahir, tanggal_lahir, jabatan, tmt, pendidikan, ijazah_tahun,
 *              foto, keterangan, status_aktif, created_at, updated_at, created_by)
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
function guru_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function guru_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

/* ---------- Tanggal ---------- */
function guru_tanggal_valid(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d !== false && $d->format('Y-m-d') === $t;
}

/* ---------- Foto ---------- */
function guru_foto_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function guru_simpan_foto(array $f, ?string &$err): ?string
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
    $dir = UPLOAD_DIR . 'guru/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan foto tidak bisa dibuat.';
        return null;
    }
    $nama = 'guru_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Foto tidak bisa disimpan.';
        return null;
    }
    return 'guru/' . $nama;
}

function guru_hapus_file_foto(?string $foto): void
{
    $foto = (string)$foto;
    if (strpos($foto, 'guru/') === 0) {
        $path = UPLOAD_DIR . 'guru/' . basename($foto);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function guru_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Proses form (POST) ---------- */
$errors = [];
$form   = [];
$mode   = $_GET['aksi'] ?? 'daftar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!guru_csrf_cek($_POST['csrf'] ?? null)) {
        guru_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect(BASE_URL . '/admin/guru.php');
    }

    $aksiPost = $_POST['aksi'] ?? '';

    if ($aksiPost === 'hapus') {
        $id = (int)($_POST['id_guru'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT foto FROM guru WHERE id_guru = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if ($lama) {
                $pdo->prepare('DELETE FROM guru WHERE id_guru = ?')->execute([$id]);
                guru_hapus_file_foto($lama['foto']);
                guru_set_flash('sukses', 'Data guru berhasil dihapus.');
            } else {
                guru_set_flash('gagal', 'Data guru tidak ditemukan.');
            }
        } catch (Throwable $e) {
            error_log('Hapus guru gagal: ' . $e->getMessage());
            guru_set_flash('gagal', 'Data guru tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/guru.php');
    }

    if ($aksiPost === 'simpan') {
        $id = (int)($_POST['id_guru'] ?? 0);
        $form = [
            'id_guru'          => $id,
            'nama_guru'        => trim($_POST['nama_guru'] ?? ''),
            'kategori'         => $_POST['kategori'] ?? 'guru',
            'jenis_kelamin'    => $_POST['jenis_kelamin'] ?? '',
            'pangkat_golongan' => trim($_POST['pangkat_golongan'] ?? ''),
            'tempat_lahir'     => trim($_POST['tempat_lahir'] ?? ''),
            'tanggal_lahir'    => trim($_POST['tanggal_lahir'] ?? ''),
            'jabatan'          => trim($_POST['jabatan'] ?? ''),
            'tmt'              => trim($_POST['tmt'] ?? ''),
            'pendidikan'       => trim($_POST['pendidikan'] ?? ''),
            'ijazah_tahun'     => trim($_POST['ijazah_tahun'] ?? ''),
            'keterangan'       => trim($_POST['keterangan'] ?? ''),
            'status_aktif'     => isset($_POST['status_aktif']) ? 1 : 0,
            'foto'             => $_POST['foto_lama'] ?? '',
        ];

        if ($form['nama_guru'] === '') {
            $errors[] = 'Nama guru wajib diisi.';
        } elseif (mb_strlen($form['nama_guru']) > 150) {
            $errors[] = 'Nama guru maksimal 150 karakter.';
        }
        if (!in_array($form['kategori'], ['guru', 'tenaga_kependidikan'], true)) {
            $errors[] = 'Kategori tidak valid.';
        }
        if (!in_array($form['jenis_kelamin'], ['', 'L', 'P'], true)) {
            $errors[] = 'Jenis kelamin tidak valid.';
        }
        if (mb_strlen($form['pangkat_golongan']) > 50) {
            $errors[] = 'Pangkat / golongan maksimal 50 karakter.';
        }
        if (mb_strlen($form['tempat_lahir']) > 100) {
            $errors[] = 'Tempat lahir maksimal 100 karakter.';
        }
        if ($form['tanggal_lahir'] !== '' && !guru_tanggal_valid($form['tanggal_lahir'])) {
            $errors[] = 'Tanggal lahir tidak valid.';
        }
        if (mb_strlen($form['jabatan']) > 100) {
            $errors[] = 'Jabatan maksimal 100 karakter.';
        }
        if ($form['tmt'] !== '' && !guru_tanggal_valid($form['tmt'])) {
            $errors[] = 'TMT tidak valid.';
        }
        if (mb_strlen($form['pendidikan']) > 100) {
            $errors[] = 'Pendidikan maksimal 100 karakter.';
        }
        if ($form['ijazah_tahun'] !== '' && !preg_match('/^\d{4}$/', $form['ijazah_tahun'])) {
            $errors[] = 'Tahun ijazah harus 4 angka, contoh 2015.';
        }

        $fotoBaru = null;
        if (!$errors && isset($_FILES['foto'])) {
            $errFoto = null;
            $fotoBaru = guru_simpan_foto($_FILES['foto'], $errFoto);
            if ($errFoto) {
                $errors[] = $errFoto;
            }
        }

        if (!$errors) {
            // Nilai kosong disimpan sebagai NULL
            $jk       = $form['jenis_kelamin'] !== '' ? $form['jenis_kelamin'] : null;
            $pangkat  = $form['pangkat_golongan'] !== '' ? $form['pangkat_golongan'] : null;
            $tempat   = $form['tempat_lahir'] !== '' ? $form['tempat_lahir'] : null;
            $tglLahir = $form['tanggal_lahir'] !== '' ? $form['tanggal_lahir'] : null;
            $jabatan  = $form['jabatan'] !== '' ? $form['jabatan'] : null;
            $tmt      = $form['tmt'] !== '' ? $form['tmt'] : null;
            $pend     = $form['pendidikan'] !== '' ? $form['pendidikan'] : null;
            $ijazah   = $form['ijazah_tahun'] !== '' ? $form['ijazah_tahun'] : null;
            $ket      = $form['keterangan'] !== '' ? $form['keterangan'] : null;

            try {
                if ($id > 0) {
                    $st = $pdo->prepare('SELECT foto FROM guru WHERE id_guru = ?');
                    $st->execute([$id]);
                    $lama = $st->fetch();
                    if (!$lama) {
                        guru_set_flash('gagal', 'Data guru tidak ditemukan.');
                        redirect(BASE_URL . '/admin/guru.php');
                    }
                    $hapusFoto = !empty($_POST['hapus_foto']);
                    $fotoAkhir = $fotoBaru ?? ($hapusFoto ? null : $lama['foto']);
                    $pdo->prepare(
                        'UPDATE guru SET nama_guru=?, kategori=?, jenis_kelamin=?, pangkat_golongan=?,
                                tempat_lahir=?, tanggal_lahir=?, jabatan=?, tmt=?, pendidikan=?,
                                ijazah_tahun=?, foto=?, keterangan=?, status_aktif=?
                         WHERE id_guru=?'
                    )->execute([
                        $form['nama_guru'], $form['kategori'], $jk, $pangkat,
                        $tempat, $tglLahir, $jabatan, $tmt, $pend,
                        $ijazah, $fotoAkhir ?: null, $ket, $form['status_aktif'], $id,
                    ]);
                    if ($fotoBaru || $hapusFoto) {
                        guru_hapus_file_foto($lama['foto']);
                    }
                    guru_set_flash('sukses', 'Data guru berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO guru (nama_guru, kategori, jenis_kelamin, pangkat_golongan,
                                tempat_lahir, tanggal_lahir, jabatan, tmt, pendidikan,
                                ijazah_tahun, foto, keterangan, status_aktif)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        $form['nama_guru'], $form['kategori'], $jk, $pangkat,
                        $tempat, $tglLahir, $jabatan, $tmt, $pend,
                        $ijazah, $fotoBaru, $ket, $form['status_aktif'],
                    ]);
                    guru_set_flash('sukses', 'Guru baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/guru.php');
            } catch (Throwable $e) {
                error_log('Simpan guru gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($fotoBaru) {
                    guru_hapus_file_foto($fotoBaru);
                }
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }
}

/* ---------- Siapkan data tampilan ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$daftarGuru = [];
if ($mode === 'daftar') {
    try {
        $daftarGuru = $pdo->query('SELECT * FROM guru ORDER BY nama_guru ASC')->fetchAll();
    } catch (Throwable $e) {
        error_log('Ambil guru gagal: ' . $e->getMessage());
    }
}

if ($mode === 'tambah' && !$form) {
    $form = [
        'id_guru' => 0, 'nama_guru' => '', 'kategori' => 'guru', 'jenis_kelamin' => '',
        'pangkat_golongan' => '', 'tempat_lahir' => '', 'tanggal_lahir' => '',
        'jabatan' => '', 'tmt' => '', 'pendidikan' => '', 'ijazah_tahun' => '',
        'keterangan' => '', 'status_aktif' => 1, 'foto' => '',
    ];
}

if ($mode === 'edit' && !$form) {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM guru WHERE id_guru = ?');
    $st->execute([$id]);
    $form = $st->fetch();
    if (!$form) {
        guru_set_flash('gagal', 'Data guru tidak ditemukan.');
        redirect(BASE_URL . '/admin/guru.php');
    }
}

if (!in_array($mode, ['daftar', 'tambah', 'edit'], true)) {
    $mode = 'daftar';
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = guru_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', true], ['Berita', 'berita.php', false],
    ['Pengumuman', 'pengumuman.php', false], ['Prestasi', 'prestasi.php', false],
    ['Fasilitas', 'fasilitas.php', false], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', false],
];

$labelKategori = ['guru' => 'Guru', 'tenaga_kependidikan' => 'Tenaga Kependidikan'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Guru - SDN 18 Pandan</title>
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
  .panel{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:18px;overflow-x:auto}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:10px;border-bottom:1px solid var(--garis);vertical-align:middle}
  th{color:var(--abu);font-weight:600;font-size:12px;text-transform:uppercase}
  .foto-kecil{width:48px;height:48px;border-radius:50%;object-fit:cover;background:#e9eeeb;display:block}
  .tanpa-foto{width:48px;height:48px;border-radius:50%;background:#e9eeeb;display:flex;align-items:center;justify-content:center;color:var(--abu);font-size:11px}
  .lencana{display:inline-block;padding:3px 9px;border-radius:12px;font-size:12px}
  .aktif-ya{background:#dcf3e6;color:var(--hijau-tua)}
  .aktif-tidak{background:#eceeed;color:var(--abu)}
  .aksi{display:flex;gap:6px;flex-wrap:wrap}
  .aksi form{display:inline}
  .notif{padding:12px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
  .notif.sukses{background:#dcf3e6;color:var(--hijau-tua)}
  .notif.gagal{background:#fbe3e0;color:#a02f23}
  .notif ul{margin-left:18px}
  .form-grid{display:grid;gap:14px;max-width:640px}
  .dua-kolom{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
  input[type=text],input[type=date],select,textarea,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .foto-saat-ini{width:90px;height:90px;border-radius:10px;object-fit:cover;margin-bottom:8px;display:block}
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
      <strong>Kelola Guru</strong>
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

<?php if ($mode === 'daftar'): ?>

    <div class="judul">
      <h1>Data Guru (<?= count($daftarGuru) ?>)</h1>
      <a class="btn" href="guru.php?aksi=tambah">+ Tambah Guru</a>
    </div>
    <div class="panel">
      <?php if ($daftarGuru): ?>
      <table>
        <thead><tr><th>Foto</th><th>Nama</th><th>Kategori</th><th>L/P</th><th>Jabatan</th><th>Pangkat/Gol.</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarGuru as $g): $url = guru_foto_url($g['foto']); ?>
          <tr>
            <td>
              <?php if ($url): ?><img class="foto-kecil" src="<?= h($url) ?>" alt="">
              <?php else: ?><div class="tanpa-foto">Foto</div><?php endif; ?>
            </td>
            <td><?= h($g['nama_guru']) ?></td>
            <td><?= h($labelKategori[$g['kategori']] ?? '-') ?></td>
            <td><?= h($g['jenis_kelamin'] ?? '-') ?></td>
            <td><?= h($g['jabatan'] ?? '-') ?></td>
            <td><?= h($g['pangkat_golongan'] ?? '-') ?></td>
            <td>
              <?php if ((int)$g['status_aktif'] === 1): ?><span class="lencana aktif-ya">Aktif</span>
              <?php else: ?><span class="lencana aktif-tidak">Nonaktif</span><?php endif; ?>
            </td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="guru.php?aksi=edit&id=<?= (int)$g['id_guru'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus guru ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_guru" value="<?= (int)$g['id_guru'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data guru.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Data Guru' : 'Tambah Guru' ?></h1>
      <a class="btn btn-abu" href="guru.php">← Kembali</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_guru" value="<?= (int)($form['id_guru'] ?? 0) ?>">
        <input type="hidden" name="foto_lama" value="<?= h($form['foto'] ?? '') ?>">

        <div>
          <label for="nama_guru">Nama Guru *</label>
          <input type="text" id="nama_guru" name="nama_guru" maxlength="150" required value="<?= h($form['nama_guru'] ?? '') ?>">
        </div>

        <div class="dua-kolom">
          <div>
            <label for="kategori">Kategori</label>
            <select id="kategori" name="kategori">
              <?php foreach ($labelKategori as $nilai => $label): ?>
                <option value="<?= h($nilai) ?>" <?= ($form['kategori'] ?? 'guru') === $nilai ? 'selected' : '' ?>><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="jenis_kelamin">Jenis Kelamin (L/P)</label>
            <select id="jenis_kelamin" name="jenis_kelamin">
              <option value="" <?= ($form['jenis_kelamin'] ?? '') === '' ? 'selected' : '' ?>>- Belum diisi -</option>
              <option value="L" <?= ($form['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>L (Laki-laki)</option>
              <option value="P" <?= ($form['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>P (Perempuan)</option>
            </select>
          </div>
        </div>

        <div>
          <label for="pangkat_golongan">Pangkat / Gol. ruang</label>
          <input type="text" id="pangkat_golongan" name="pangkat_golongan" maxlength="50" value="<?= h($form['pangkat_golongan'] ?? '') ?>">
          <div class="bantu">Contoh: IV a, IX</div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="tempat_lahir">Tempat Lahir</label>
            <input type="text" id="tempat_lahir" name="tempat_lahir" maxlength="100" value="<?= h($form['tempat_lahir'] ?? '') ?>">
          </div>
          <div>
            <label for="tanggal_lahir">Tanggal Lahir</label>
            <input type="date" id="tanggal_lahir" name="tanggal_lahir" value="<?= h($form['tanggal_lahir'] ?? '') ?>">
          </div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="jabatan">Jabatan</label>
            <input type="text" id="jabatan" name="jabatan" maxlength="100" value="<?= h($form['jabatan'] ?? '') ?>">
          </div>
          <div>
            <label for="tmt">TMT</label>
            <input type="date" id="tmt" name="tmt" value="<?= h($form['tmt'] ?? '') ?>">
          </div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="pendidikan">Pendidikan</label>
            <input type="text" id="pendidikan" name="pendidikan" maxlength="100" value="<?= h($form['pendidikan'] ?? '') ?>">
          </div>
          <div>
            <label for="ijazah_tahun">Tahun Ijazah</label>
            <input type="text" id="ijazah_tahun" name="ijazah_tahun" maxlength="4" inputmode="numeric" value="<?= h($form['ijazah_tahun'] ?? '') ?>">
            <div class="bantu">4 angka, contoh 2015</div>
          </div>
        </div>

        <div>
          <label for="keterangan">Keterangan</label>
          <textarea id="keterangan" name="keterangan"><?= h($form['keterangan'] ?? '') ?></textarea>
        </div>
        <div>
          <label for="foto">Foto</label>
          <?php $urlFoto = guru_foto_url($form['foto'] ?? ''); if ($urlFoto): ?>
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
        <label class="cek">
          <input type="checkbox" name="status_aktif" value="1" <?= !empty($form['status_aktif']) ? 'checked' : '' ?>>
          Tampilkan di website (aktif)
        </label>
        <div><button class="btn" type="submit">Simpan</button></div>
      </form>
    </div>

<?php endif; ?>
  </main>
</div>

</body>
</html>