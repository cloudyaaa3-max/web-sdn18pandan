<?php
/**
 * admin/pengumuman.php - Kelola pengumuman (daftar, tambah, ubah, hapus, lampiran, status)
 * Tabel: pengumuman (id_pengumuman, judul, isi_pengumuman, tanggal_dibuat,
 *                    tanggal_mulai, tanggal_selesai, lampiran, status, created_by)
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
function pengumuman_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function pengumuman_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function pengumuman_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Tanggal ---------- */
function pengumuman_tanggal_valid(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

function pengumuman_tampil_tanggal(?string $t): string
{
    return $t ? date('d-m-Y', strtotime($t)) : '-';
}

/* ---------- Lampiran (PDF atau gambar) ---------- */
function pengumuman_lampiran_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function pengumuman_simpan_lampiran(array $f, ?string &$err): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // tidak ada lampiran baru
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Upload lampiran gagal. Coba lagi.';
        return null;
    }
    if ($f['size'] > MAX_UPLOAD_SIZE) {
        $err = 'Ukuran lampiran maksimal 2 MB.';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $daftarExt = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];
    if (!isset($daftarExt[$mime])) {
        $err = 'Lampiran harus berformat PDF, JPG, PNG, atau WEBP.';
        return null;
    }
    $dir = UPLOAD_DIR . 'pengumuman/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan lampiran tidak bisa dibuat.';
        return null;
    }
    $nama = 'pengumuman_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Lampiran tidak bisa disimpan.';
        return null;
    }
    return 'pengumuman/' . $nama;
}

function pengumuman_hapus_file_lampiran(?string $lampiran): void
{
    $lampiran = (string)$lampiran;
    if (strpos($lampiran, 'pengumuman/') === 0) {
        $path = UPLOAD_DIR . 'pengumuman/' . basename($lampiran);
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
    if (!pengumuman_csrf_cek($_POST['csrf'] ?? null)) {
        pengumuman_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect(BASE_URL . '/admin/pengumuman.php');
    }

    $aksiPost = $_POST['aksi'] ?? '';

    /* ----- Hapus ----- */
    if ($aksiPost === 'hapus') {
        $id = (int)($_POST['id_pengumuman'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT lampiran FROM pengumuman WHERE id_pengumuman = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if ($lama) {
                $pdo->prepare('DELETE FROM pengumuman WHERE id_pengumuman = ?')->execute([$id]);
                pengumuman_hapus_file_lampiran($lama['lampiran']);
                pengumuman_set_flash('sukses', 'Pengumuman berhasil dihapus.');
            } else {
                pengumuman_set_flash('gagal', 'Pengumuman tidak ditemukan.');
            }
        } catch (Throwable $e) {
            error_log('Hapus pengumuman gagal: ' . $e->getMessage());
            pengumuman_set_flash('gagal', 'Pengumuman tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/pengumuman.php');
    }

    /* ----- Simpan (tambah / ubah) ----- */
    if ($aksiPost === 'simpan') {
        $id = (int)($_POST['id_pengumuman'] ?? 0);

        $lama = null;
        if ($id > 0) {
            $st = $pdo->prepare('SELECT lampiran FROM pengumuman WHERE id_pengumuman = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if (!$lama) {
                pengumuman_set_flash('gagal', 'Pengumuman tidak ditemukan.');
                redirect(BASE_URL . '/admin/pengumuman.php');
            }
        }

        $form = [
            'id_pengumuman'   => $id,
            'judul'           => trim($_POST['judul'] ?? ''),
            'isi_pengumuman'  => trim($_POST['isi_pengumuman'] ?? ''),
            'tanggal_mulai'   => trim($_POST['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => trim($_POST['tanggal_selesai'] ?? ''),
            'status'          => (($_POST['status'] ?? '') === 'terbit') ? 'terbit' : 'draft',
            'lampiran'        => $lama['lampiran'] ?? '',
        ];

        if ($form['judul'] === '') {
            $errors[] = 'Judul wajib diisi.';
        } elseif (mb_strlen($form['judul']) > 200) {
            $errors[] = 'Judul maksimal 200 karakter.';
        }
        if ($form['isi_pengumuman'] === '') {
            $errors[] = 'Isi pengumuman wajib diisi.';
        }

        $mulaiOk   = $form['tanggal_mulai'] === '' || pengumuman_tanggal_valid($form['tanggal_mulai']);
        $selesaiOk = $form['tanggal_selesai'] === '' || pengumuman_tanggal_valid($form['tanggal_selesai']);
        if (!$mulaiOk) {
            $errors[] = 'Format tanggal mulai tidak valid.';
        }
        if (!$selesaiOk) {
            $errors[] = 'Format tanggal selesai tidak valid.';
        }
        if ($mulaiOk && $selesaiOk && $form['tanggal_mulai'] !== '' && $form['tanggal_selesai'] !== ''
            && $form['tanggal_selesai'] < $form['tanggal_mulai']) {
            $errors[] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
        }

        $lampiranBaru = null;
        if (!$errors && isset($_FILES['lampiran'])) {
            $errLampiran = null;
            $lampiranBaru = pengumuman_simpan_lampiran($_FILES['lampiran'], $errLampiran);
            if ($errLampiran) {
                $errors[] = $errLampiran;
            }
        }

        if (!$errors) {
            try {
                $mulai   = $form['tanggal_mulai'] ?: null;
                $selesai = $form['tanggal_selesai'] ?: null;
                if ($id > 0) {
                    $hapusLampiran = !empty($_POST['hapus_lampiran']);
                    $lampiranAkhir = $lampiranBaru ?? ($hapusLampiran ? null : $lama['lampiran']);
                    $pdo->prepare(
                        'UPDATE pengumuman SET judul=?, isi_pengumuman=?, tanggal_mulai=?, tanggal_selesai=?, lampiran=?, status=? WHERE id_pengumuman=?'
                    )->execute([
                        $form['judul'], $form['isi_pengumuman'], $mulai, $selesai,
                        $lampiranAkhir ?: null, $form['status'], $id,
                    ]);
                    if ($lampiranBaru || $hapusLampiran) {
                        pengumuman_hapus_file_lampiran($lama['lampiran']);
                    }
                    pengumuman_set_flash('sukses', 'Pengumuman berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO pengumuman (judul, isi_pengumuman, tanggal_mulai, tanggal_selesai, lampiran, status) VALUES (?,?,?,?,?,?)'
                    )->execute([
                        $form['judul'], $form['isi_pengumuman'], $mulai, $selesai,
                        $lampiranBaru, $form['status'],
                    ]);
                    pengumuman_set_flash('sukses', 'Pengumuman baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/pengumuman.php');
            } catch (Throwable $e) {
                error_log('Simpan pengumuman gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($lampiranBaru) {
                    pengumuman_hapus_file_lampiran($lampiranBaru);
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

$daftarPengumuman = [];
$galatDaftar = null;
if ($mode === 'daftar') {
    try {
        $daftarPengumuman = $pdo->query(
            'SELECT id_pengumuman, judul, tanggal_dibuat, tanggal_mulai, tanggal_selesai, lampiran, status
             FROM pengumuman ORDER BY tanggal_dibuat DESC, id_pengumuman DESC'
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('Ambil pengumuman gagal: ' . $e->getMessage());
        $galatDaftar = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            ? $e->getMessage()
            : 'Daftar pengumuman gagal dimuat.';
    }
}

if ($mode === 'tambah' && !$form) {
    $form = ['id_pengumuman' => 0, 'judul' => '', 'isi_pengumuman' => '',
             'tanggal_mulai' => '', 'tanggal_selesai' => '', 'status' => 'draft', 'lampiran' => ''];
}

if ($mode === 'edit' && !$form) {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM pengumuman WHERE id_pengumuman = ?');
    $st->execute([$id]);
    $form = $st->fetch();
    if (!$form) {
        pengumuman_set_flash('gagal', 'Pengumuman tidak ditemukan.');
        redirect(BASE_URL . '/admin/pengumuman.php');
    }
    $form['tanggal_mulai']   = $form['tanggal_mulai'] ?? '';
    $form['tanggal_selesai'] = $form['tanggal_selesai'] ?? '';
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = pengumuman_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', false],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', false],
    ['Pengumuman', 'pengumuman.php', true], ['Prestasi', 'prestasi.php', false],
    ['Fasilitas', 'fasilitas.php', false], ['Galeri', 'galeri.php', false],
    ['Kontak', 'kontak.php', false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Pengumuman - SDN 18 Pandan</title>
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
  input[type=text],input[type=date],select,textarea,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  textarea.panjang{min-height:220px}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .lampiran-saat-ini{font-size:13px;margin-bottom:8px}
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
      <strong>Kelola Pengumuman</strong>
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
      <h1>Data Pengumuman (<?= count($daftarPengumuman) ?>)</h1>
      <a class="btn" href="pengumuman.php?aksi=tambah">+ Tambah Pengumuman</a>
    </div>
    <div class="panel">
      <?php if ($daftarPengumuman): ?>
      <table>
        <thead><tr><th>Judul</th><th>Dibuat</th><th>Periode Tampil</th><th>Lampiran</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarPengumuman as $p): $urlLampiran = pengumuman_lampiran_url($p['lampiran']); ?>
          <tr>
            <td><?= h($p['judul']) ?></td>
            <td><?= $p['tanggal_dibuat'] ? h(date('d-m-Y H:i', strtotime($p['tanggal_dibuat']))) : '-' ?></td>
            <td><?= h(pengumuman_tampil_tanggal($p['tanggal_mulai'])) ?> s/d <?= h(pengumuman_tampil_tanggal($p['tanggal_selesai'])) ?></td>
            <td>
              <?php if ($urlLampiran): ?><a href="<?= h($urlLampiran) ?>" target="_blank" rel="noopener">Lihat</a>
              <?php else: ?>-<?php endif; ?>
            </td>
            <td>
              <?php if ($p['status'] === 'terbit'): ?><span class="lencana aktif-ya">Terbit</span>
              <?php else: ?><span class="lencana aktif-tidak">Draft</span><?php endif; ?>
            </td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="pengumuman.php?aksi=edit&id=<?= (int)$p['id_pengumuman'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus pengumuman ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_pengumuman" value="<?= (int)$p['id_pengumuman'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada pengumuman.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Pengumuman' : 'Tambah Pengumuman' ?></h1>
      <a class="btn btn-abu" href="pengumuman.php">← Kembali</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_pengumuman" value="<?= (int)($form['id_pengumuman'] ?? 0) ?>">

        <div>
          <label for="judul">Judul *</label>
          <input type="text" id="judul" name="judul" maxlength="200" required value="<?= h($form['judul'] ?? '') ?>">
        </div>

        <div>
          <label for="status">Status</label>
          <select id="status" name="status">
            <option value="draft" <?= ($form['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft (belum tampil)</option>
            <option value="terbit" <?= ($form['status'] ?? '') === 'terbit' ? 'selected' : '' ?>>Terbit (tampil di website)</option>
          </select>
        </div>

        <div class="dua-kolom">
          <div>
            <label for="tanggal_mulai">Tanggal Mulai Tampil</label>
            <input type="date" id="tanggal_mulai" name="tanggal_mulai" value="<?= h($form['tanggal_mulai'] ?? '') ?>">
          </div>
          <div>
            <label for="tanggal_selesai">Tanggal Selesai Tampil</label>
            <input type="date" id="tanggal_selesai" name="tanggal_selesai" value="<?= h($form['tanggal_selesai'] ?? '') ?>">
          </div>
        </div>
        <div class="bantu" style="margin-top:-8px">Boleh dikosongkan jika pengumuman tidak dibatasi waktu.</div>

        <div>
          <label for="isi_pengumuman">Isi Pengumuman *</label>
          <textarea id="isi_pengumuman" name="isi_pengumuman" class="panjang" required><?= h($form['isi_pengumuman'] ?? '') ?></textarea>
        </div>

        <div>
          <label for="lampiran">Lampiran</label>
          <?php $urlLampiran = pengumuman_lampiran_url($form['lampiran'] ?? ''); if ($urlLampiran): ?>
            <div class="lampiran-saat-ini">Lampiran saat ini: <a href="<?= h($urlLampiran) ?>" target="_blank" rel="noopener">Lihat lampiran</a></div>
          <?php endif; ?>
          <input type="file" id="lampiran" name="lampiran" accept="application/pdf,image/jpeg,image/png,image/webp">
          <div class="bantu">PDF, JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlLampiran ? ' Kosongkan jika tidak ingin mengganti lampiran.' : '' ?></div>
          <?php if ($urlLampiran): ?>
            <label class="cek" style="margin-top:8px">
              <input type="checkbox" name="hapus_lampiran" value="1">
              Hapus lampiran ini (tanpa lampiran pengganti)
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