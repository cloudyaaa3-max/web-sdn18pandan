<?php
/**
 * admin/fasilitas.php - Kelola data fasilitas (daftar, tambah, ubah, hapus, upload foto)
 * Tabel: fasilitas (id_fasilitas, nama_fasilitas, deskripsi, foto, kondisi, urutan_tampil)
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
function fasilitas_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function fasilitas_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function fasilitas_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Foto ---------- */
function fasilitas_foto_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function fasilitas_simpan_foto(array $f, ?string &$err): ?string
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
    $dir = UPLOAD_DIR . 'fasilitas/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan foto tidak bisa dibuat.';
        return null;
    }
    $nama = 'fasilitas_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Foto tidak bisa disimpan.';
        return null;
    }
    return 'fasilitas/' . $nama;
}

function fasilitas_hapus_file_foto(?string $foto): void
{
    $foto = (string)$foto;
    if (strpos($foto, 'fasilitas/') === 0) {
        $path = UPLOAD_DIR . 'fasilitas/' . basename($foto);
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
    if (!fasilitas_csrf_cek($_POST['csrf'] ?? null)) {
        fasilitas_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect(BASE_URL . '/admin/fasilitas.php');
    }

    $aksiPost = $_POST['aksi'] ?? '';

    /* ----- Hapus ----- */
    if ($aksiPost === 'hapus') {
        $id = (int)($_POST['id_fasilitas'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT foto FROM fasilitas WHERE id_fasilitas = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if ($lama) {
                $pdo->prepare('DELETE FROM fasilitas WHERE id_fasilitas = ?')->execute([$id]);
                fasilitas_hapus_file_foto($lama['foto']);
                fasilitas_set_flash('sukses', 'Data fasilitas berhasil dihapus.');
            } else {
                fasilitas_set_flash('gagal', 'Data fasilitas tidak ditemukan.');
            }
        } catch (Throwable $e) {
            error_log('Hapus fasilitas gagal: ' . $e->getMessage());
            fasilitas_set_flash('gagal', 'Data fasilitas tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/fasilitas.php');
    }

    /* ----- Simpan (tambah / ubah) ----- */
    if ($aksiPost === 'simpan') {
        $id = (int)($_POST['id_fasilitas'] ?? 0);

        $lama = null;
        if ($id > 0) {
            $st = $pdo->prepare('SELECT foto FROM fasilitas WHERE id_fasilitas = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if (!$lama) {
                fasilitas_set_flash('gagal', 'Data fasilitas tidak ditemukan.');
                redirect(BASE_URL . '/admin/fasilitas.php');
            }
        }

        $urutanMentah = trim($_POST['urutan_tampil'] ?? '');
        $form = [
            'id_fasilitas'   => $id,
            'nama_fasilitas' => trim($_POST['nama_fasilitas'] ?? ''),
            'deskripsi'      => trim($_POST['deskripsi'] ?? ''),
            'kondisi'        => trim($_POST['kondisi'] ?? ''),
            'urutan_tampil'  => $urutanMentah,
            'foto'           => $lama['foto'] ?? '',
        ];

        if ($form['nama_fasilitas'] === '') {
            $errors[] = 'Nama fasilitas wajib diisi.';
        } elseif (mb_strlen($form['nama_fasilitas']) > 150) {
            $errors[] = 'Nama fasilitas maksimal 150 karakter.';
        }
        if (mb_strlen($form['kondisi']) > 100) {
            $errors[] = 'Kondisi maksimal 100 karakter.';
        }

        $urutan = 0;
        if ($urutanMentah !== '') {
            if (!preg_match('/^\d{1,6}$/', $urutanMentah)) {
                $errors[] = 'Urutan tampil harus berupa angka 0 atau lebih.';
            } else {
                $urutan = (int)$urutanMentah;
            }
        }

        $fotoBaru = null;
        if (!$errors && isset($_FILES['foto'])) {
            $errFoto = null;
            $fotoBaru = fasilitas_simpan_foto($_FILES['foto'], $errFoto);
            if ($errFoto) {
                $errors[] = $errFoto;
            }
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $hapusFoto = !empty($_POST['hapus_foto']);
                    $fotoAkhir = $fotoBaru ?? ($hapusFoto ? null : $lama['foto']);
                    $pdo->prepare(
                        'UPDATE fasilitas SET nama_fasilitas=?, deskripsi=?, foto=?, kondisi=?, urutan_tampil=? WHERE id_fasilitas=?'
                    )->execute([
                        $form['nama_fasilitas'], $form['deskripsi'] ?: null, $fotoAkhir ?: null,
                        $form['kondisi'] ?: null, $urutan, $id,
                    ]);
                    if ($fotoBaru || $hapusFoto) {
                        fasilitas_hapus_file_foto($lama['foto']);
                    }
                    fasilitas_set_flash('sukses', 'Data fasilitas berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO fasilitas (nama_fasilitas, deskripsi, foto, kondisi, urutan_tampil) VALUES (?,?,?,?,?)'
                    )->execute([
                        $form['nama_fasilitas'], $form['deskripsi'] ?: null, $fotoBaru,
                        $form['kondisi'] ?: null, $urutan,
                    ]);
                    fasilitas_set_flash('sukses', 'Fasilitas baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/fasilitas.php');
            } catch (Throwable $e) {
                error_log('Simpan fasilitas gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($fotoBaru) {
                    fasilitas_hapus_file_foto($fotoBaru);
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

$daftarFasilitas = [];
$galatDaftar = null;
if ($mode === 'daftar') {
    try {
        $daftarFasilitas = $pdo->query(
            'SELECT * FROM fasilitas ORDER BY urutan_tampil ASC, nama_fasilitas ASC'
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('Ambil fasilitas gagal: ' . $e->getMessage());
        $galatDaftar = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            ? $e->getMessage()
            : 'Daftar fasilitas gagal dimuat.';
    }
}

if ($mode === 'tambah' && !$form) {
    $form = ['id_fasilitas' => 0, 'nama_fasilitas' => '', 'deskripsi' => '',
             'kondisi' => '', 'urutan_tampil' => '0', 'foto' => ''];
}

if ($mode === 'edit' && !$form) {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM fasilitas WHERE id_fasilitas = ?');
    $st->execute([$id]);
    $form = $st->fetch();
    if (!$form) {
        fasilitas_set_flash('gagal', 'Data fasilitas tidak ditemukan.');
        redirect(BASE_URL . '/admin/fasilitas.php');
    }
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = fasilitas_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', false],
    ['Pengumuman', 'pengumuman.php', false], ['Prestasi', 'prestasi.php', false],
    ['Fasilitas', 'fasilitas.php', true], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Fasilitas - SDN 18 Pandan</title>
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
  input[type=text],input[type=number],textarea,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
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
      <strong>Kelola Fasilitas</strong>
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
      <h1>Data Fasilitas (<?= count($daftarFasilitas) ?>)</h1>
      <a class="btn" href="fasilitas.php?aksi=tambah">+ Tambah Fasilitas</a>
    </div>
    <div class="panel">
      <?php if ($daftarFasilitas): ?>
      <table>
        <thead><tr><th>Foto</th><th>Nama Fasilitas</th><th>Kondisi</th><th>Urutan</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarFasilitas as $f): $url = fasilitas_foto_url($f['foto']); ?>
          <tr>
            <td>
              <?php if ($url): ?><img class="foto-kecil" src="<?= h($url) ?>" alt="">
              <?php else: ?><div class="tanpa-foto">Foto</div><?php endif; ?>
            </td>
            <td><?= h($f['nama_fasilitas']) ?></td>
            <td><?= h($f['kondisi'] ?? '-') ?></td>
            <td><?= (int)$f['urutan_tampil'] ?></td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="fasilitas.php?aksi=edit&id=<?= (int)$f['id_fasilitas'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus fasilitas ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_fasilitas" value="<?= (int)$f['id_fasilitas'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data fasilitas.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Fasilitas' : 'Tambah Fasilitas' ?></h1>
      <a class="btn btn-abu" href="fasilitas.php">← Kembali</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_fasilitas" value="<?= (int)($form['id_fasilitas'] ?? 0) ?>">

        <div>
          <label for="nama_fasilitas">Nama Fasilitas *</label>
          <input type="text" id="nama_fasilitas" name="nama_fasilitas" maxlength="150" required value="<?= h($form['nama_fasilitas'] ?? '') ?>">
          <div class="bantu">Contoh: Perpustakaan, Mushola, Lapangan Upacara</div>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="kondisi">Kondisi</label>
            <input type="text" id="kondisi" name="kondisi" maxlength="100" list="daftar-kondisi" value="<?= h($form['kondisi'] ?? '') ?>">
            <datalist id="daftar-kondisi">
              <option value="Baik"><option value="Cukup Baik"><option value="Rusak Ringan"><option value="Rusak Berat">
            </datalist>
          </div>
          <div>
            <label for="urutan_tampil">Urutan Tampil</label>
            <input type="number" id="urutan_tampil" name="urutan_tampil" min="0" max="999999" step="1" value="<?= h($form['urutan_tampil'] ?? '0') ?>">
            <div class="bantu">Angka kecil tampil lebih dulu (0, 1, 2, ...).</div>
          </div>
        </div>

        <div>
          <label for="deskripsi">Deskripsi</label>
          <textarea id="deskripsi" name="deskripsi"><?= h($form['deskripsi'] ?? '') ?></textarea>
        </div>

        <div>
          <label for="foto">Foto</label>
          <?php $urlFoto = fasilitas_foto_url($form['foto'] ?? ''); if ($urlFoto): ?>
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