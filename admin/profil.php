<?php
/**
 * admin/profil.php - Kelola Profil Sekolah (1 baris) dan Struktur Organisasi
 * Tabel: profil_sekolah (id_profil, nama_sekolah, alamat, sejarah, visi, misi,
 *                        logo, foto_sekolah, updated_at, updated_by)
 *        struktur_organisasi (id_struktur, id_guru, nama_personel, jabatan,
 *                        parent_id, foto, urutan_tampil, periode)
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
function profil_csrf_buat(): string
{
    if (empty($_SESSION['csrf_admin'])) {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_admin'];
}

function profil_csrf_cek($token): bool
{
    return !empty($_SESSION['csrf_admin'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_admin'], $token);
}

function profil_set_flash(string $tipe, string $pesan): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/* ---------- Gambar ---------- */
function profil_gambar_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

/** $sub = nama subfolder di UPLOAD_DIR ('profil' atau 'struktur') */
function profil_simpan_gambar(array $f, string $sub, string $awalan, ?string &$err): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // tidak ada file baru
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
    $dir = UPLOAD_DIR . $sub . '/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        $err = 'Folder penyimpanan gambar tidak bisa dibuat.';
        return null;
    }
    $nama = $awalan . '_' . bin2hex(random_bytes(8)) . '.' . $daftarExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) {
        $err = 'Gambar tidak bisa disimpan.';
        return null;
    }
    return $sub . '/' . $nama;
}

function profil_hapus_file(?string $path, string $sub): void
{
    $path = (string)$path;
    if (strpos($path, $sub . '/') === 0) {
        $lengkap = UPLOAD_DIR . $sub . '/' . basename($path);
        if (is_file($lengkap)) {
            @unlink($lengkap);
        }
    }
}

/** Semua id bawahan (anak, cucu, dst.) dari satu posisi di bagan */
function profil_keturunan(PDO $pdo, int $id): array
{
    $hasil = [];
    $antri = [$id];
    while ($antri) {
        $cur = array_shift($antri);
        $st = $pdo->prepare('SELECT id_struktur FROM struktur_organisasi WHERE parent_id = ?');
        $st->execute([$cur]);
        foreach ($st->fetchAll() as $r) {
            $anak = (int)$r['id_struktur'];
            if (!in_array($anak, $hasil, true)) {
                $hasil[] = $anak;
                $antri[] = $anak;
            }
        }
    }
    return $hasil;
}

/* ---------- Proses form (POST) ---------- */
$errors  = [];
$formP   = [];   // form profil kalau ada error
$formS   = [];   // form struktur kalau ada error
$bagian  = (($_GET['bagian'] ?? 'profil') === 'struktur') ? 'struktur' : 'profil';
$mode    = $_GET['aksi'] ?? 'daftar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiPost = $_POST['aksi'] ?? '';
    $kembali  = BASE_URL . '/admin/profil.php' . (strpos($aksiPost, 'struktur') !== false ? '?bagian=struktur' : '');

    if (!profil_csrf_cek($_POST['csrf'] ?? null)) {
        profil_set_flash('gagal', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        redirect($kembali);
    }

    /* ----- Simpan Profil Sekolah ----- */
    if ($aksiPost === 'simpan_profil') {
        $bagian = 'profil';
        $formP = [
            'nama_sekolah' => trim($_POST['nama_sekolah'] ?? ''),
            'alamat'       => trim($_POST['alamat'] ?? ''),
            'sejarah'      => trim($_POST['sejarah'] ?? ''),
            'visi'         => trim($_POST['visi'] ?? ''),
            'misi'         => trim($_POST['misi'] ?? ''),
            'logo'         => $_POST['logo_lama'] ?? '',
            'foto_sekolah' => $_POST['foto_sekolah_lama'] ?? '',
        ];

        if ($formP['nama_sekolah'] === '') {
            $errors[] = 'Nama sekolah wajib diisi.';
        } elseif (mb_strlen($formP['nama_sekolah']) > 150) {
            $errors[] = 'Nama sekolah maksimal 150 karakter.';
        }

        $logoBaru = null;
        $fotoBaru = null;
        if (!$errors) {
            $e1 = null;
            $logoBaru = profil_simpan_gambar($_FILES['logo'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'profil', 'logo', $e1);
            if ($e1) $errors[] = 'Logo: ' . $e1;
        }
        if (!$errors) {
            $e2 = null;
            $fotoBaru = profil_simpan_gambar($_FILES['foto_sekolah'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'profil', 'sekolah', $e2);
            if ($e2) $errors[] = 'Foto sekolah: ' . $e2;
        }

        if (!$errors) {
            try {
                $lama = $pdo->query('SELECT * FROM profil_sekolah ORDER BY id_profil ASC LIMIT 1')->fetch();
                $hapusLogo = !empty($_POST['hapus_logo']);
                $hapusFoto = !empty($_POST['hapus_foto_sekolah']);

                if ($lama) {
                    $logoAkhir = $logoBaru ?? ($hapusLogo ? null : $lama['logo']);
                    $fotoAkhir = $fotoBaru ?? ($hapusFoto ? null : $lama['foto_sekolah']);
                    $pdo->prepare(
                        'UPDATE profil_sekolah SET nama_sekolah=?, alamat=?, sejarah=?, visi=?, misi=?, logo=?, foto_sekolah=? WHERE id_profil=?'
                    )->execute([
                        $formP['nama_sekolah'], $formP['alamat'] ?: null, $formP['sejarah'] ?: null,
                        $formP['visi'] ?: null, $formP['misi'] ?: null,
                        $logoAkhir ?: null, $fotoAkhir ?: null, (int)$lama['id_profil'],
                    ]);
                    if ($logoBaru || $hapusLogo) profil_hapus_file($lama['logo'], 'profil');
                    if ($fotoBaru || $hapusFoto) profil_hapus_file($lama['foto_sekolah'], 'profil');
                } else {
                    $pdo->prepare(
                        'INSERT INTO profil_sekolah (nama_sekolah, alamat, sejarah, visi, misi, logo, foto_sekolah) VALUES (?,?,?,?,?,?,?)'
                    )->execute([
                        $formP['nama_sekolah'], $formP['alamat'] ?: null, $formP['sejarah'] ?: null,
                        $formP['visi'] ?: null, $formP['misi'] ?: null, $logoBaru, $fotoBaru,
                    ]);
                }
                profil_set_flash('sukses', 'Profil sekolah berhasil disimpan.');
                redirect(BASE_URL . '/admin/profil.php');
            } catch (Throwable $e) {
                error_log('Simpan profil gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
            }
        }
        // gagal: hapus file baru yang sudah terlanjur diunggah
        if ($errors) {
            if ($logoBaru) profil_hapus_file($logoBaru, 'profil');
            if ($fotoBaru) profil_hapus_file($fotoBaru, 'profil');
        }
    }

    /* ----- Hapus Struktur ----- */
    if ($aksiPost === 'hapus_struktur') {
        $id = (int)($_POST['id_struktur'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT foto FROM struktur_organisasi WHERE id_struktur = ?');
            $st->execute([$id]);
            $lama = $st->fetch();
            if (!$lama) {
                profil_set_flash('gagal', 'Data struktur tidak ditemukan.');
            } else {
                $st = $pdo->prepare('SELECT COUNT(*) FROM struktur_organisasi WHERE parent_id = ?');
                $st->execute([$id]);
                if ((int)$st->fetchColumn() > 0) {
                    profil_set_flash('gagal', 'Posisi ini masih punya bawahan. Pindahkan atau hapus bawahannya dulu.');
                } else {
                    $pdo->prepare('DELETE FROM struktur_organisasi WHERE id_struktur = ?')->execute([$id]);
                    profil_hapus_file($lama['foto'], 'struktur');
                    profil_set_flash('sukses', 'Data struktur berhasil dihapus.');
                }
            }
        } catch (Throwable $e) {
            error_log('Hapus struktur gagal: ' . $e->getMessage());
            profil_set_flash('gagal', 'Data struktur tidak bisa dihapus.');
        }
        redirect(BASE_URL . '/admin/profil.php?bagian=struktur');
    }

    /* ----- Simpan Struktur ----- */
    if ($aksiPost === 'simpan_struktur') {
        $bagian = 'struktur';
        $id = (int)($_POST['id_struktur'] ?? 0);
        $formS = [
            'id_struktur'   => $id,
            'id_guru'       => (int)($_POST['id_guru'] ?? 0) ?: null,
            'nama_personel' => trim($_POST['nama_personel'] ?? ''),
            'jabatan'       => trim($_POST['jabatan'] ?? ''),
            'parent_id'     => (int)($_POST['parent_id'] ?? 0) ?: null,
            'urutan_tampil' => max(0, min(9999, (int)($_POST['urutan_tampil'] ?? 0))),
            'periode'       => trim($_POST['periode'] ?? ''),
            'foto'          => $_POST['foto_lama'] ?? '',
        ];

        try {
            // Kalau memilih guru, nama dan jabatan yang kosong diisi dari data guru
            if ($formS['id_guru']) {
                $st = $pdo->prepare('SELECT nama_guru, jabatan FROM guru WHERE id_guru = ?');
                $st->execute([$formS['id_guru']]);
                $g = $st->fetch();
                if (!$g) {
                    $errors[] = 'Guru yang dipilih tidak ditemukan.';
                } else {
                    if ($formS['nama_personel'] === '') $formS['nama_personel'] = (string)$g['nama_guru'];
                    if ($formS['jabatan'] === '')       $formS['jabatan']       = (string)($g['jabatan'] ?? '');
                }
            }

            if ($formS['nama_personel'] === '') {
                $errors[] = 'Nama personel wajib diisi (atau pilih guru).';
            } elseif (mb_strlen($formS['nama_personel']) > 150) {
                $errors[] = 'Nama personel maksimal 150 karakter.';
            }
            if ($formS['jabatan'] === '') {
                $errors[] = 'Jabatan wajib diisi.';
            } elseif (mb_strlen($formS['jabatan']) > 100) {
                $errors[] = 'Jabatan maksimal 100 karakter.';
            }
            if (mb_strlen($formS['periode']) > 50) {
                $errors[] = 'Periode maksimal 50 karakter.';
            }

            // Cek atasan: harus ada, bukan dirinya sendiri, bukan bawahannya
            if ($formS['parent_id']) {
                $st = $pdo->prepare('SELECT COUNT(*) FROM struktur_organisasi WHERE id_struktur = ?');
                $st->execute([$formS['parent_id']]);
                if ((int)$st->fetchColumn() === 0) {
                    $errors[] = 'Atasan yang dipilih tidak ditemukan.';
                } elseif ($id > 0) {
                    if ($formS['parent_id'] === $id || in_array($formS['parent_id'], profil_keturunan($pdo, $id), true)) {
                        $errors[] = 'Atasan tidak boleh diri sendiri atau bawahannya sendiri.';
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Validasi struktur gagal: ' . $e->getMessage());
            $errors[] = 'Terjadi kesalahan saat memeriksa data.';
        }

        $fotoBaru = null;
        if (!$errors) {
            $errFoto = null;
            $fotoBaru = profil_simpan_gambar($_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'struktur', 'struktur', $errFoto);
            if ($errFoto) $errors[] = $errFoto;
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare('SELECT foto FROM struktur_organisasi WHERE id_struktur = ?');
                    $st->execute([$id]);
                    $lama = $st->fetch();
                    if (!$lama) {
                        profil_set_flash('gagal', 'Data struktur tidak ditemukan.');
                        redirect(BASE_URL . '/admin/profil.php?bagian=struktur');
                    }
                    $hapusFoto = !empty($_POST['hapus_foto']);
                    $fotoAkhir = $fotoBaru ?? ($hapusFoto ? null : $lama['foto']);
                    $pdo->prepare(
                        'UPDATE struktur_organisasi SET id_guru=?, nama_personel=?, jabatan=?, parent_id=?, foto=?, urutan_tampil=?, periode=? WHERE id_struktur=?'
                    )->execute([
                        $formS['id_guru'], $formS['nama_personel'], $formS['jabatan'], $formS['parent_id'],
                        $fotoAkhir ?: null, $formS['urutan_tampil'], $formS['periode'] ?: null, $id,
                    ]);
                    if ($fotoBaru || $hapusFoto) {
                        profil_hapus_file($lama['foto'], 'struktur');
                    }
                    profil_set_flash('sukses', 'Data struktur berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO struktur_organisasi (id_guru, nama_personel, jabatan, parent_id, foto, urutan_tampil, periode) VALUES (?,?,?,?,?,?,?)'
                    )->execute([
                        $formS['id_guru'], $formS['nama_personel'], $formS['jabatan'], $formS['parent_id'],
                        $fotoBaru, $formS['urutan_tampil'], $formS['periode'] ?: null,
                    ]);
                    profil_set_flash('sukses', 'Posisi baru berhasil ditambahkan.');
                }
                redirect(BASE_URL . '/admin/profil.php?bagian=struktur');
            } catch (Throwable $e) {
                error_log('Simpan struktur gagal: ' . $e->getMessage());
                $errors[] = 'Data tidak bisa disimpan. Periksa isian lalu coba lagi.';
                if ($fotoBaru) profil_hapus_file($fotoBaru, 'struktur');
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    }
}

/* ---------- Siapkan data tampilan ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if (!in_array($mode, ['daftar', 'tambah', 'edit'], true)) {
    $mode = 'daftar';
}

$profil = [];
$daftarStruktur = [];
$opsiGuru = [];
$opsiAtasan = [];

try {
    if ($bagian === 'profil') {
        $profil = $formP ?: ($pdo->query('SELECT * FROM profil_sekolah ORDER BY id_profil ASC LIMIT 1')->fetch() ?: []);
    } else {
        if ($mode === 'daftar') {
            $daftarStruktur = $pdo->query(
                'SELECT s.*, p.nama_personel AS nama_atasan
                 FROM struktur_organisasi s
                 LEFT JOIN struktur_organisasi p ON p.id_struktur = s.parent_id
                 ORDER BY s.urutan_tampil ASC, s.id_struktur ASC'
            )->fetchAll();
        } else {
            if ($mode === 'tambah' && !$formS) {
                $formS = ['id_struktur' => 0, 'id_guru' => null, 'nama_personel' => '', 'jabatan' => '',
                          'parent_id' => null, 'urutan_tampil' => 0, 'periode' => '', 'foto' => ''];
            }
            if ($mode === 'edit' && !$formS) {
                $idEdit = (int)($_GET['id'] ?? 0);
                $st = $pdo->prepare('SELECT * FROM struktur_organisasi WHERE id_struktur = ?');
                $st->execute([$idEdit]);
                $formS = $st->fetch();
                if (!$formS) {
                    profil_set_flash('gagal', 'Data struktur tidak ditemukan.');
                    redirect(BASE_URL . '/admin/profil.php?bagian=struktur');
                }
            }
            $opsiGuru = $pdo->query('SELECT id_guru, nama_guru FROM guru ORDER BY nama_guru ASC')->fetchAll();

            $idSaya = (int)($formS['id_struktur'] ?? 0);
            $dilarang = $idSaya > 0 ? array_merge([$idSaya], profil_keturunan($pdo, $idSaya)) : [];
            $semua = $pdo->query(
                'SELECT id_struktur, nama_personel, jabatan FROM struktur_organisasi ORDER BY urutan_tampil ASC, id_struktur ASC'
            )->fetchAll();
            foreach ($semua as $r) {
                if (!in_array((int)$r['id_struktur'], $dilarang, true)) {
                    $opsiAtasan[] = $r;
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('Ambil data profil/struktur gagal: ' . $e->getMessage());
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';
$csrf = profil_csrf_buat();

$menu = [
    ['Dashboard', 'index.php', false], ['Profil Sekolah', 'profil.php', true],
    ['Guru', 'guru.php', false], ['Berita', 'berita.php', false],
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
<title>Profil Sekolah - SDN 18 Pandan</title>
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
  .foto-kecil{width:48px;height:48px;border-radius:50%;object-fit:cover;background:#e9eeeb;display:block}
  .tanpa-foto{width:48px;height:48px;border-radius:50%;background:#e9eeeb;display:flex;align-items:center;justify-content:center;color:var(--abu);font-size:11px}
  .aksi{display:flex;gap:6px;flex-wrap:wrap}
  .aksi form{display:inline}
  .notif{padding:12px 14px;border-radius:8px;margin-bottom:16px;font-size:14px}
  .notif.sukses{background:#dcf3e6;color:var(--hijau-tua)}
  .notif.gagal{background:#fbe3e0;color:#a02f23}
  .notif ul{margin-left:18px}
  .form-grid{display:grid;gap:14px;max-width:720px}
  label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
  input[type=text],input[type=number],textarea,select,input[type=file]{width:100%;padding:10px;border:1px solid #cbd5cf;border-radius:6px;font:inherit;font-size:14px;background:#fff}
  textarea{min-height:100px;resize:vertical}
  textarea.panjang{min-height:180px}
  .cek{display:flex;align-items:center;gap:8px;font-weight:400}
  .cek input{width:auto}
  .bantu{font-size:12px;color:var(--abu);margin-top:4px}
  .gambar-saat-ini{max-width:140px;max-height:140px;border-radius:10px;object-fit:cover;margin-bottom:8px;display:block;background:#e9eeeb}
  .kosong{color:var(--abu);padding:20px 0;text-align:center}
  @media(max-width:800px){
    .sidebar{transform:translateX(-100%)}.sidebar.buka{transform:none}
    .utama{margin-left:0}.burger{display:block}.isi{padding:16px}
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
      <strong>Profil Sekolah</strong>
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
      <a href="profil.php" class="<?= $bagian === 'profil' ? 'on' : '' ?>">Profil Sekolah</a>
      <a href="profil.php?bagian=struktur" class="<?= $bagian === 'struktur' ? 'on' : '' ?>">Struktur Organisasi</a>
    </div>

    <?php if ($errors): ?>
      <div class="notif gagal"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

<?php if ($bagian === 'profil'): ?>

    <div class="judul"><h1>Ubah Profil Sekolah</h1></div>
    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_profil">
        <input type="hidden" name="logo_lama" value="<?= h($profil['logo'] ?? '') ?>">
        <input type="hidden" name="foto_sekolah_lama" value="<?= h($profil['foto_sekolah'] ?? '') ?>">

        <div>
          <label for="nama_sekolah">Nama Sekolah *</label>
          <input type="text" id="nama_sekolah" name="nama_sekolah" maxlength="150" required value="<?= h($profil['nama_sekolah'] ?? '') ?>">
        </div>
        <div>
          <label for="alamat">Alamat</label>
          <textarea id="alamat" name="alamat"><?= h($profil['alamat'] ?? '') ?></textarea>
        </div>
        <div>
          <label for="sejarah">Sejarah</label>
          <textarea id="sejarah" name="sejarah" class="panjang"><?= h($profil['sejarah'] ?? '') ?></textarea>
        </div>
        <div>
          <label for="visi">Visi</label>
          <textarea id="visi" name="visi"><?= h($profil['visi'] ?? '') ?></textarea>
        </div>
        <div>
          <label for="misi">Misi</label>
          <textarea id="misi" name="misi" class="panjang"><?= h($profil['misi'] ?? '') ?></textarea>
          <div class="bantu">Tulis satu poin misi per baris.</div>
        </div>

        <div>
          <label for="logo">Logo Sekolah</label>
          <?php $urlLogo = profil_gambar_url($profil['logo'] ?? ''); if ($urlLogo): ?>
            <img class="gambar-saat-ini" src="<?= h($urlLogo) ?>" alt="Logo saat ini">
          <?php endif; ?>
          <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/webp">
          <div class="bantu">JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlLogo ? ' Kosongkan jika tidak ingin mengganti.' : '' ?></div>
          <?php if ($urlLogo): ?>
            <label class="cek" style="margin-top:8px"><input type="checkbox" name="hapus_logo" value="1"> Hapus logo ini (tanpa pengganti)</label>
          <?php endif; ?>
        </div>

        <div>
          <label for="foto_sekolah">Foto Sekolah</label>
          <?php $urlSekolah = profil_gambar_url($profil['foto_sekolah'] ?? ''); if ($urlSekolah): ?>
            <img class="gambar-saat-ini" src="<?= h($urlSekolah) ?>" alt="Foto sekolah saat ini">
          <?php endif; ?>
          <input type="file" id="foto_sekolah" name="foto_sekolah" accept="image/jpeg,image/png,image/webp">
          <div class="bantu">JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlSekolah ? ' Kosongkan jika tidak ingin mengganti.' : '' ?></div>
          <?php if ($urlSekolah): ?>
            <label class="cek" style="margin-top:8px"><input type="checkbox" name="hapus_foto_sekolah" value="1"> Hapus foto ini (tanpa pengganti)</label>
          <?php endif; ?>
        </div>

        <div><button class="btn" type="submit">Simpan Profil</button></div>
      </form>
    </div>

<?php elseif ($mode === 'daftar'): ?>

    <div class="judul">
      <h1>Struktur Organisasi (<?= count($daftarStruktur) ?>)</h1>
      <a class="btn" href="profil.php?bagian=struktur&aksi=tambah">+ Tambah Posisi</a>
    </div>
    <div class="panel">
      <?php if ($daftarStruktur): ?>
      <table>
        <thead><tr><th>Foto</th><th>Nama</th><th>Jabatan</th><th>Atasan</th><th>Urutan</th><th>Periode</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($daftarStruktur as $s): $url = profil_gambar_url($s['foto']); ?>
          <tr>
            <td>
              <?php if ($url): ?><img class="foto-kecil" src="<?= h($url) ?>" alt="">
              <?php else: ?><div class="tanpa-foto">Foto</div><?php endif; ?>
            </td>
            <td><?= h($s['nama_personel']) ?></td>
            <td><?= h($s['jabatan']) ?></td>
            <td><?= h($s['nama_atasan'] ?? '-') ?></td>
            <td><?= (int)$s['urutan_tampil'] ?></td>
            <td><?= h($s['periode'] ?? '-') ?></td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="profil.php?bagian=struktur&aksi=edit&id=<?= (int)$s['id_struktur'] ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus posisi ini? Data tidak bisa dikembalikan.');">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus_struktur">
                  <input type="hidden" name="id_struktur" value="<?= (int)$s['id_struktur'] ?>">
                  <button class="btn btn-kecil btn-merah" type="submit">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?>
        <p class="kosong">Belum ada data struktur organisasi.</p>
      <?php endif; ?>
    </div>

<?php else: ?>

    <div class="judul">
      <h1><?= $mode === 'edit' ? 'Ubah Posisi' : 'Tambah Posisi' ?></h1>
      <a class="btn btn-abu" href="profil.php?bagian=struktur">← Kembali</a>
    </div>

    <div class="panel">
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_struktur">
        <input type="hidden" name="id_struktur" value="<?= (int)($formS['id_struktur'] ?? 0) ?>">
        <input type="hidden" name="foto_lama" value="<?= h($formS['foto'] ?? '') ?>">

        <div>
          <label for="id_guru">Ambil dari Data Guru (boleh dikosongkan)</label>
          <select id="id_guru" name="id_guru">
            <option value="">- Bukan guru / isi manual -</option>
            <?php foreach ($opsiGuru as $g): ?>
              <option value="<?= (int)$g['id_guru'] ?>" <?= (int)($formS['id_guru'] ?? 0) === (int)$g['id_guru'] ? 'selected' : '' ?>><?= h($g['nama_guru']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="bantu">Kalau memilih guru dan kolom nama/jabatan dikosongkan, keduanya diisi otomatis dari data guru.</div>
        </div>
        <div>
          <label for="nama_personel">Nama Personel</label>
          <input type="text" id="nama_personel" name="nama_personel" maxlength="150" value="<?= h($formS['nama_personel'] ?? '') ?>">
        </div>
        <div>
          <label for="jabatan">Jabatan *</label>
          <input type="text" id="jabatan" name="jabatan" maxlength="100" value="<?= h($formS['jabatan'] ?? '') ?>">
        </div>
        <div>
          <label for="parent_id">Atasan di Bagan</label>
          <select id="parent_id" name="parent_id">
            <option value="">- Tidak ada (posisi paling atas) -</option>
            <?php foreach ($opsiAtasan as $a): ?>
              <option value="<?= (int)$a['id_struktur'] ?>" <?= (int)($formS['parent_id'] ?? 0) === (int)$a['id_struktur'] ? 'selected' : '' ?>><?= h($a['nama_personel'] . ' - ' . $a['jabatan']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="urutan_tampil">Urutan Tampil</label>
          <input type="number" id="urutan_tampil" name="urutan_tampil" min="0" max="9999" value="<?= (int)($formS['urutan_tampil'] ?? 0) ?>">
          <div class="bantu">Angka kecil tampil lebih dulu.</div>
        </div>
        <div>
          <label for="periode">Periode</label>
          <input type="text" id="periode" name="periode" maxlength="50" placeholder="contoh: 2025/2026" value="<?= h($formS['periode'] ?? '') ?>">
        </div>
        <div>
          <label for="foto">Foto</label>
          <?php $urlFoto = profil_gambar_url($formS['foto'] ?? ''); if ($urlFoto): ?>
            <img class="gambar-saat-ini" src="<?= h($urlFoto) ?>" alt="Foto saat ini">
          <?php endif; ?>
          <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp">
          <div class="bantu">JPG, PNG, atau WEBP, maksimal 2 MB.<?= $urlFoto ? ' Kosongkan jika tidak ingin mengganti foto.' : '' ?></div>
          <?php if ($urlFoto): ?>
            <label class="cek" style="margin-top:8px"><input type="checkbox" name="hapus_foto" value="1"> Hapus foto ini (tanpa foto pengganti)</label>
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