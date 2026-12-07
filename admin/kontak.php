<?php
/**
 * admin/kontak.php - Kelola Kontak, Media Sosial, dan Lokasi sekolah
 * Tabel: kontak_sekolah (id_kontak, jenis_kontak, label, nilai_kontak, urutan_tampil)
 *        media_sosial (id_media, nama_platform, username, link_media, urutan_tampil, status)
 *        lokasi_sekolah (id_lokasi, alamat, latitude, longitude, link_google_maps, petunjuk_lokasi)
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
function kontak_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function kontak_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function kontak_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/** true kalau $u berupa alamat http:// atau https:// yang valid */
function kontak_url_valid(string $u): bool
{
    if (!filter_var($u, FILTER_VALIDATE_URL)) {
        return false;
    }
    $skema = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    return in_array($skema, ['http', 'https'], true);
}

function kontak_urutan($v): int
{
    return max(0, min(9999, (int)$v));
}

/* ---------- Proses form (POST) ---------- */
$errors = [];
$formK  = [];   // form kontak (jika ada error)
$formM  = [];   // form media sosial (jika ada error)
$formL  = [];   // form lokasi (jika ada error)

$daftarBagian = ['kontak', 'media', 'lokasi'];
$bagian = $_GET['bagian'] ?? 'kontak';
if (!in_array($bagian, $daftarBagian, true)) {
    $bagian = 'kontak';
}
$mode = $_GET['aksi'] ?? 'daftar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiPost = $_POST['aksi'] ?? '';
    $peta = [
        'simpan_kontak' => 'kontak', 'hapus_kontak' => 'kontak',
        'simpan_media'  => 'media',  'hapus_media'  => 'media',
        'simpan_lokasi' => 'lokasi',
    ];
    if (!isset($peta[$aksiPost])) {
        redirect(BASE_URL . '/admin/kontak.php');
    }
    $bagian  = $peta[$aksiPost];
    $kembali = BASE_URL . '/admin/kontak.php?bagian=' . $bagian;

    if (!kontak_csrf_cek($_POST['csrf'] ?? null)) {
        kontak_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect($kembali);
    }

    /* ----- Hapus kontak ----- */
    if ($aksiPost === 'hapus_kontak') {
        try {
            $st = $pdo->prepare('DELETE FROM kontak_sekolah WHERE id_kontak = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            kontak_set_flash($st->rowCount() ? 'sukses' : 'gagal',
                $st->rowCount() ? 'Kontak berhasil dihapus.' : 'Data kontak tidak ditemukan.');
        } catch (Throwable $e) {
            error_log('Hapus kontak gagal: ' . $e->getMessage());
            kontak_set_flash('gagal', 'Kontak tidak bisa dihapus.');
        }
        redirect($kembali);
    }

    /* ----- Hapus media sosial ----- */
    if ($aksiPost === 'hapus_media') {
        try {
            $st = $pdo->prepare('DELETE FROM media_sosial WHERE id_media = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            kontak_set_flash($st->rowCount() ? 'sukses' : 'gagal',
                $st->rowCount() ? 'Media sosial berhasil dihapus.' : 'Data media sosial tidak ditemukan.');
        } catch (Throwable $e) {
            error_log('Hapus media gagal: ' . $e->getMessage());
            kontak_set_flash('gagal', 'Media sosial tidak bisa dihapus.');
        }
        redirect($kembali);
    }

    /* ----- Simpan kontak ----- */
    if ($aksiPost === 'simpan_kontak') {
        $id = (int)($_POST['id'] ?? 0);
        $formK = [
            'id_kontak'     => $id,
            'jenis_kontak'  => trim($_POST['jenis_kontak'] ?? ''),
            'label'         => trim($_POST['label'] ?? ''),
            'nilai_kontak'  => trim($_POST['nilai_kontak'] ?? ''),
            'urutan_tampil' => kontak_urutan($_POST['urutan_tampil'] ?? 0),
        ];
        if ($formK['nilai_kontak'] === '') {
            $errors[] = 'Isi kontak wajib diisi.';
        } elseif (mb_strlen($formK['nilai_kontak']) > 255) {
            $errors[] = 'Isi kontak maksimal 255 karakter.';
        }
        if (mb_strlen($formK['jenis_kontak']) > 50) {
            $errors[] = 'Jenis kontak maksimal 50 karakter.';
        }
        if (mb_strlen($formK['label']) > 100) {
            $errors[] = 'Label maksimal 100 karakter.';
        }
        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare('UPDATE kontak_sekolah SET jenis_kontak=?, label=?, nilai_kontak=?, urutan_tampil=? WHERE id_kontak=?');
                    $st->execute([$formK['jenis_kontak'] ?: null, $formK['label'] ?: null, $formK['nilai_kontak'], $formK['urutan_tampil'], $id]);
                    kontak_set_flash('sukses', 'Kontak berhasil diperbarui.');
                } else {
                    $st = $pdo->prepare('INSERT INTO kontak_sekolah (jenis_kontak, label, nilai_kontak, urutan_tampil) VALUES (?,?,?,?)');
                    $st->execute([$formK['jenis_kontak'] ?: null, $formK['label'] ?: null, $formK['nilai_kontak'], $formK['urutan_tampil']]);
                    kontak_set_flash('sukses', 'Kontak baru berhasil ditambahkan.');
                }
                redirect($kembali);
            } catch (Throwable $e) {
                error_log('Simpan kontak gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }

    /* ----- Simpan media sosial ----- */
    if ($aksiPost === 'simpan_media') {
        $id = (int)($_POST['id'] ?? 0);
        $formM = [
            'id_media'      => $id,
            'nama_platform' => trim($_POST['nama_platform'] ?? ''),
            'username'      => trim($_POST['username'] ?? ''),
            'link_media'    => trim($_POST['link_media'] ?? ''),
            'urutan_tampil' => kontak_urutan($_POST['urutan_tampil'] ?? 0),
            'status'        => isset($_POST['status']) ? 1 : 0,
        ];
        if ($formM['nama_platform'] === '') {
            $errors[] = 'Nama platform wajib diisi.';
        } elseif (mb_strlen($formM['nama_platform']) > 50) {
            $errors[] = 'Nama platform maksimal 50 karakter.';
        }
        if (mb_strlen($formM['username']) > 100) {
            $errors[] = 'Username maksimal 100 karakter.';
        }
        if ($formM['link_media'] === '') {
            $errors[] = 'Link wajib diisi.';
        } elseif (mb_strlen($formM['link_media']) > 255) {
            $errors[] = 'Link maksimal 255 karakter.';
        } elseif (!kontak_url_valid($formM['link_media'])) {
            $errors[] = 'Link harus diawali http:// atau https:// dan berupa alamat yang benar.';
        }
        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare('UPDATE media_sosial SET nama_platform=?, username=?, link_media=?, urutan_tampil=?, status=? WHERE id_media=?');
                    $st->execute([$formM['nama_platform'], $formM['username'] ?: null, $formM['link_media'], $formM['urutan_tampil'], $formM['status'], $id]);
                    kontak_set_flash('sukses', 'Media sosial berhasil diperbarui.');
                } else {
                    $st = $pdo->prepare('INSERT INTO media_sosial (nama_platform, username, link_media, urutan_tampil, status) VALUES (?,?,?,?,?)');
                    $st->execute([$formM['nama_platform'], $formM['username'] ?: null, $formM['link_media'], $formM['urutan_tampil'], $formM['status']]);
                    kontak_set_flash('sukses', 'Media sosial baru berhasil ditambahkan.');
                }
                redirect($kembali);
            } catch (Throwable $e) {
                error_log('Simpan media gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }

    /* ----- Simpan lokasi ----- */
    if ($aksiPost === 'simpan_lokasi') {
        $formL = [
            'alamat'           => trim($_POST['alamat'] ?? ''),
            'latitude'         => trim($_POST['latitude'] ?? ''),
            'longitude'        => trim($_POST['longitude'] ?? ''),
            'link_google_maps' => trim($_POST['link_google_maps'] ?? ''),
            'petunjuk_lokasi'  => trim($_POST['petunjuk_lokasi'] ?? ''),
        ];
        $lat = null;
        $lng = null;
        if ($formL['latitude'] !== '') {
            $v = str_replace(',', '.', $formL['latitude']);
            if (!is_numeric($v) || (float)$v < -90 || (float)$v > 90) {
                $errors[] = 'Latitude harus angka antara -90 dan 90.';
            } else {
                $lat = number_format((float)$v, 7, '.', '');
            }
        }
        if ($formL['longitude'] !== '') {
            $v = str_replace(',', '.', $formL['longitude']);
            if (!is_numeric($v) || (float)$v < -180 || (float)$v > 180) {
                $errors[] = 'Longitude harus angka antara -180 dan 180.';
            } else {
                $lng = number_format((float)$v, 7, '.', '');
            }
        }
        if ($formL['link_google_maps'] !== '') {
            if (mb_strlen($formL['link_google_maps']) > 255) {
                $errors[] = 'Link Google Maps maksimal 255 karakter.';
            } elseif (!kontak_url_valid($formL['link_google_maps'])) {
                $errors[] = 'Link Google Maps harus diawali http:// atau https://.';
            }
        }
        if (!$errors) {
            try {
                $ada = $pdo->query('SELECT id_lokasi FROM lokasi_sekolah ORDER BY id_lokasi ASC LIMIT 1')->fetch();
                $nilai = [
                    $formL['alamat'] ?: null, $lat, $lng,
                    $formL['link_google_maps'] ?: null, $formL['petunjuk_lokasi'] ?: null,
                ];
                if ($ada) {
                    $nilai[] = (int)$ada['id_lokasi'];
                    $pdo->prepare('UPDATE lokasi_sekolah SET alamat=?, latitude=?, longitude=?, link_google_maps=?, petunjuk_lokasi=? WHERE id_lokasi=?')->execute($nilai);
                } else {
                    $pdo->prepare('INSERT INTO lokasi_sekolah (alamat, latitude, longitude, link_google_maps, petunjuk_lokasi) VALUES (?,?,?,?,?)')->execute($nilai);
                }
                kontak_set_flash('sukses', 'Data lokasi berhasil disimpan.');
                redirect($kembali);
            } catch (Throwable $e) {
                error_log('Simpan lokasi gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
            }
        }
    }
}

/* ---------- Siapkan data tampilan ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if (!in_array($mode, ['daftar', 'tambah', 'edit'], true)) {
    $mode = 'daftar';
}
if ($bagian === 'lokasi') {
    $mode = 'daftar';
}

$daftarKontak = [];
$daftarMedia  = [];
$lokasi       = [];
$jenisSaran   = [];

try {
    if ($bagian === 'kontak') {
        if ($mode === 'daftar') {
            $daftarKontak = $pdo->query('SELECT * FROM kontak_sekolah ORDER BY urutan_tampil ASC, id_kontak ASC')->fetchAll();
        } else {
            if ($mode === 'tambah' && !$formK) {
                $formK = ['id_kontak' => 0, 'jenis_kontak' => '', 'label' => '', 'nilai_kontak' => '', 'urutan_tampil' => 0];
            }
            if ($mode === 'edit' && !$formK) {
                $st = $pdo->prepare('SELECT * FROM kontak_sekolah WHERE id_kontak = ?');
                $st->execute([(int)($_GET['id'] ?? 0)]);
                $formK = $st->fetch();
                if (!$formK) {
                    kontak_set_flash('gagal', 'Data kontak tidak ditemukan.');
                    redirect(BASE_URL . '/admin/kontak.php?bagian=kontak');
                }
            }
            // saran jenis diambil dari data yang sudah ada
            $jenisSaran = $pdo->query("SELECT DISTINCT jenis_kontak FROM kontak_sekolah WHERE jenis_kontak IS NOT NULL AND jenis_kontak <> '' ORDER BY jenis_kontak")->fetchAll(PDO::FETCH_COLUMN);
        }
    } elseif ($bagian === 'media') {
        if ($mode === 'daftar') {
            $daftarMedia = $pdo->query('SELECT * FROM media_sosial ORDER BY urutan_tampil ASC, id_media ASC')->fetchAll();
        } else {
            if ($mode === 'tambah' && !$formM) {
                $formM = ['id_media' => 0, 'nama_platform' => '', 'username' => '', 'link_media' => '', 'urutan_tampil' => 0, 'status' => 1];
            }
            if ($mode === 'edit' && !$formM) {
                $st = $pdo->prepare('SELECT * FROM media_sosial WHERE id_media = ?');
                $st->execute([(int)($_GET['id'] ?? 0)]);
                $formM = $st->fetch();
                if (!$formM) {
                    kontak_set_flash('gagal', 'Data media sosial tidak ditemukan.');
                    redirect(BASE_URL . '/admin/kontak.php?bagian=media');
                }
            }
        }
    } else {
        $lokasi = $formL ?: ($pdo->query('SELECT * FROM lokasi_sekolah ORDER BY id_lokasi ASC LIMIT 1')->fetch() ?: []);
    }
} catch (Throwable $e) {
    error_log('Ambil data kontak gagal: ' . $e->getMessage());
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = kontak_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', false],
    ['Pengumuman', 'pengumuman.php', false], ['Prestasi', 'prestasi.php', false],
    ['Fasilitas', 'fasilitas.php', false], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', true],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kontak Sekolah - SDN 18 Pandan</title>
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
  .tab{display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap}
  .tab a{padding:9px 16px;border-radius:6px;background:#fff;border:1px solid var(--garis);color:var(--teks);text-decoration:none;font-size:14px}
  .tab a.on{background:var(--hijau);border-color:var(--hijau);color:#fff;font-weight:600}
  .judul{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;flex-wrap:wrap}
  .judul h1{font-size:20px}
  .panel{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:18px;overflow-x:auto}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:10px;border-bottom:1px solid var(--garis);vertical-align:middle}
  th{color:var(--abu);font-weight:600;font-size:12px;text-transform:uppercase}
  td a.tautan{color:var(--hijau-tua);word-break:break-all}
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
  label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
  input[type=text],input[type=number],textarea{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .dua{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  .kosong{color:var(--abu);padding:20px 0;text-align:center}
  @media(max-width:800px){
    .sidebar{transform:translateX(-100%)}.sidebar.buka{transform:none}
    .utama{margin-left:0}.burger{display:block}.isi{padding:16px}.dua{grid-template-columns:1fr}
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
      <strong>Kontak Sekolah</strong>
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

    <div class="tab">
      <a href="kontak.php?bagian=kontak" class="<?= $bagian === 'kontak' ? 'on' : '' ?>">Kontak</a>
      <a href="kontak.php?bagian=media" class="<?= $bagian === 'media' ? 'on' : '' ?>">Media Sosial</a>
      <a href="kontak.php?bagian=lokasi" class="<?= $bagian === 'lokasi' ? 'on' : '' ?>">Lokasi</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

<?php /* ================= KONTAK ================= */ ?>
<?php if ($bagian === 'kontak' && $mode === 'daftar'): ?>

    <div class="judul">
      <h1>Daftar Kontak (<?= count($daftarKontak) ?>)</h1>
      <a class="btn" href="kontak.php?bagian=kontak&aksi=tambah">+ Tambah Kontak</a>
    </div>
    <div class="panel">
      <?php if ($daftarKontak): ?>
      <table>
        <thead><tr><th>Jenis</th><th>Label</th><th>Isi Kontak</th><th>Urutan</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarKontak as $k): ?>
          <tr>
            <td><?= h($k['jenis_kontak'] ?? '-') ?></td>
            <td><?= h($k['label'] ?? '-') ?></td>
            <td><?= h($k['nilai_kontak'] ?? '-') ?></td>
            <td><?= (int)$k['urutan_tampil'] ?></td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="kontak.php?bagian=kontak&aksi=edit&id=<?= (int)$k['id_kontak'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus kontak ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus_kontak">
                  <input type="hidden" name="id" value="<?= (int)$k['id_kontak'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data kontak.</p>
      <?php endif; ?>
    </div>

<?php elseif ($bagian === 'kontak'): ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Kontak' : 'Tambah Kontak' ?></h1>
      <a class="btn btn-abu" href="kontak.php?bagian=kontak">← Kembali</a>
    </div>
    <div class="panel">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_kontak">
        <input type="hidden" name="id" value="<?= (int)($formK['id_kontak'] ?? 0) ?>">

        <div>
          <label for="jenis_kontak">Jenis Kontak</label>
          <input type="text" id="jenis_kontak" name="jenis_kontak" maxlength="50" list="saran_jenis" value="<?= h($formK['jenis_kontak'] ?? '') ?>">
          <datalist id="saran_jenis">
            <?php foreach ($jenisSaran as $j): ?><option value="<?= h($j) ?>"><?php endforeach; ?>
          </datalist>
          <div class="bantu">Contoh: telepon, email, whatsapp. Pilihan yang sudah pernah dipakai muncul otomatis.</div>
        </div>
        <div>
          <label for="label">Label (nama yang tampil)</label>
          <input type="text" id="label" name="label" maxlength="100" value="<?= h($formK['label'] ?? '') ?>">
        </div>
        <div>
          <label for="nilai_kontak">Isi Kontak *</label>
          <input type="text" id="nilai_kontak" name="nilai_kontak" maxlength="255" required value="<?= h($formK['nilai_kontak'] ?? '') ?>">
        </div>
        <div>
          <label for="urutan_tampil">Urutan Tampil</label>
          <input type="number" id="urutan_tampil" name="urutan_tampil" min="0" max="9999" value="<?= (int)($formK['urutan_tampil'] ?? 0) ?>">
          <div class="bantu">Angka kecil tampil lebih dulu.</div>
        </div>
        <div><button class="btn" type="submit">Simpan</button></div>
      </form>
    </div>

<?php /* ================= MEDIA SOSIAL ================= */ ?>
<?php elseif ($bagian === 'media' && $mode === 'daftar'): ?>

    <div class="judul">
      <h1>Media Sosial (<?= count($daftarMedia) ?>)</h1>
      <a class="btn" href="kontak.php?bagian=media&aksi=tambah">+ Tambah Media Sosial</a>
    </div>
    <div class="panel">
      <?php if ($daftarMedia): ?>
      <table>
        <thead><tr><th>Platform</th><th>Username</th><th>Link</th><th>Urutan</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarMedia as $m): ?>
          <tr>
            <td><?= h($m['nama_platform']) ?></td>
            <td><?= h($m['username'] ?? '-') ?></td>
            <td><a class="tautan" href="<?= h($m['link_media']) ?>" target="_blank" rel="noopener noreferrer"><?= h($m['link_media']) ?></a></td>
            <td><?= (int)$m['urutan_tampil'] ?></td>
            <td>
              <?php if ((int)$m['status'] === 1): ?><span class="lencana aktif-ya">Tampil</span>
              <?php else: ?><span class="lencana aktif-tidak">Sembunyi</span><?php endif; ?>
            </td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="kontak.php?bagian=media&aksi=edit&id=<?= (int)$m['id_media'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus media sosial ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus_media">
                  <input type="hidden" name="id" value="<?= (int)$m['id_media'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data media sosial.</p>
      <?php endif; ?>
    </div>

<?php elseif ($bagian === 'media'): ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Media Sosial' : 'Tambah Media Sosial' ?></h1>
      <a class="btn btn-abu" href="kontak.php?bagian=media">← Kembali</a>
    </div>
    <div class="panel">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_media">
        <input type="hidden" name="id" value="<?= (int)($formM['id_media'] ?? 0) ?>">

        <div>
          <label for="nama_platform">Nama Platform *</label>
          <input type="text" id="nama_platform" name="nama_platform" maxlength="50" required placeholder="contoh: Facebook, Instagram, YouTube" value="<?= h($formM['nama_platform'] ?? '') ?>">
        </div>
        <div>
          <label for="username">Username</label>
          <input type="text" id="username" name="username" maxlength="100" value="<?= h($formM['username'] ?? '') ?>">
        </div>
        <div>
          <label for="link_media">Link *</label>
          <input type="text" id="link_media" name="link_media" maxlength="255" required placeholder="https://..." value="<?= h($formM['link_media'] ?? '') ?>">
          <div class="bantu">Harus diawali http:// atau https://</div>
        </div>
        <div>
          <label for="urutan_tampil">Urutan Tampil</label>
          <input type="number" id="urutan_tampil" name="urutan_tampil" min="0" max="9999" value="<?= (int)($formM['urutan_tampil'] ?? 0) ?>">
        </div>
        <label class="cek">
          <input type="checkbox" name="status" value="1" <?= !empty($formM['status']) ? 'checked' : '' ?>>
          Tampilkan di website
        </label>
        <div><button class="btn" type="submit">Simpan</button></div>
      </form>
    </div>

<?php /* ================= LOKASI ================= */ ?>
<?php else: ?>

    <div class="judul"><h1>Lokasi Sekolah</h1></div>
    <div class="panel">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_lokasi">

        <div>
          <label for="alamat">Alamat Lengkap</label>
          <textarea id="alamat" name="alamat"><?= h($lokasi['alamat'] ?? '') ?></textarea>
        </div>
        <div class="dua">
          <div>
            <label for="latitude">Latitude</label>
            <input type="text" id="latitude" name="latitude" inputmode="decimal" placeholder="contoh: -0.1234567" value="<?= h($lokasi['latitude'] ?? '') ?>">
          </div>
          <div>
            <label for="longitude">Longitude</label>
            <input type="text" id="longitude" name="longitude" inputmode="decimal" placeholder="contoh: 111.1234567" value="<?= h($lokasi['longitude'] ?? '') ?>">
          </div>
        </div>
        <div class="bantu" style="margin-top:-6px">Cara cari koordinat: di Google Maps, klik kanan titik sekolah, lalu klik angka koordinat yang muncul untuk menyalin.</div>
        <div>
          <label for="link_google_maps">Link Google Maps</label>
          <input type="text" id="link_google_maps" name="link_google_maps" maxlength="255" placeholder="https://maps.google.com/..." value="<?= h($lokasi['link_google_maps'] ?? '') ?>">
        </div>
        <div>
          <label for="petunjuk_lokasi">Petunjuk Lokasi</label>
          <textarea id="petunjuk_lokasi" name="petunjuk_lokasi"><?= h($lokasi['petunjuk_lokasi'] ?? '') ?></textarea>
          <div class="bantu">Contoh: patokan jalan, jarak dari pasar atau kantor desa.</div>
        </div>
        <div><button class="btn" type="submit">Simpan Lokasi</button></div>
      </form>
    </div>

<?php endif; ?>
  </main>
</div>

</body>
</html>