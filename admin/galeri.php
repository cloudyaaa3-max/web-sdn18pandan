<?php
// admin/galeri.php
// Kelola Galeri: album kegiatan (galeri_kegiatan) + foto di dalam album (foto_galeri)
require_once __DIR__ . '/../config/koneksi.php';
cek_login_admin();

$galeri_url   = BASE_URL . '/admin/galeri.php';
$galeri_opsi_status = ['draft' => 'Draft', 'terbit' => 'Terbit'];

// ======================================================
// FUNGSI BANTU (semua berawalan galeri_)
// ======================================================

function galeri_ambil_album(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT id_galeri, nama_kegiatan, deskripsi, tanggal_kegiatan, foto_sampul, status FROM galeri_kegiatan WHERE id_galeri = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function galeri_tanggal_valid(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d !== false && $d->format('Y-m-d') === $t;
}

function galeri_upload_ada(?array $f): bool
{
    return is_array($f) && isset($f['error']) && $f['error'] !== UPLOAD_ERR_NO_FILE;
}

// Ubah $_FILES['foto'] (multiple) menjadi daftar file satu per satu
function galeri_susun_file_banyak(?array $f): array
{
    if (!$f || !isset($f['name'])) {
        return [];
    }
    if (!is_array($f['name'])) {
        return [$f];
    }
    $hasil = [];
    foreach ($f['name'] as $i => $nama) {
        $hasil[] = [
            'name'     => $nama,
            'type'     => $f['type'][$i] ?? '',
            'tmp_name' => $f['tmp_name'][$i] ?? '',
            'error'    => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $f['size'][$i] ?? 0,
        ];
    }
    return $hasil;
}

// Apakah file gambar ini masih dipakai data lain? (supaya gambar bersama tidak ikut terhapus)
function galeri_file_dipakai(PDO $pdo, string $nama): bool
{
    $sql = [
        'SELECT COUNT(1) FROM galeri_kegiatan WHERE foto_sampul = ?',
        'SELECT COUNT(1) FROM foto_galeri WHERE nama_file = ?',
        'SELECT COUNT(1) FROM guru WHERE foto = ?',
    ];
    foreach ($sql as $q) {
        $st = $pdo->prepare($q);
        $st->execute([$nama]);
        if ((int)$st->fetchColumn() > 0) {
            return true;
        }
    }
    return false;
}

// Hapus file gambar hanya kalau tidak dipakai data lain
function galeri_bersihkan_file(PDO $pdo, ?string $nama): void
{
    if (empty($nama)) {
        return;
    }
    if (!galeri_file_dipakai($pdo, $nama)) {
        hapus_gambar($nama);
    }
}

// ======================================================
// PROSES FORM (POST)
// ======================================================
$errors       = [];
$aksi_paksa   = null;
$id_paksa     = null;
$form_kembali = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Sesi formulir tidak valid. Silakan coba lagi.');
        redirect($galeri_url);
    }

    $aksi_post = $_POST['aksi_post'] ?? '';

    // ---------- Simpan album (tambah / ubah) ----------
    if ($aksi_post === 'simpan_album') {
        $id      = (int)($_POST['id_galeri'] ?? 0);
        $nama    = trim($_POST['nama_kegiatan'] ?? '');
        $desk    = trim($_POST['deskripsi'] ?? '');
        $tanggal = trim($_POST['tanggal_kegiatan'] ?? '');
        $status  = $_POST['status'] ?? 'draft';
        $hapus_sampul = !empty($_POST['hapus_sampul']);

        $lama = null;
        if ($id > 0) {
            $lama = galeri_ambil_album($pdo, $id);
            if (!$lama) {
                set_flash('danger', 'Album tidak ditemukan.');
                redirect($galeri_url);
            }
        }

        if ($nama === '') {
            $errors[] = 'Nama kegiatan wajib diisi.';
        } elseif (mb_strlen($nama) > 200) {
            $errors[] = 'Nama kegiatan maksimal 200 karakter.';
        }
        if ($tanggal !== '' && !galeri_tanggal_valid($tanggal)) {
            $errors[] = 'Tanggal kegiatan tidak valid.';
        }
        if (!isset($galeri_opsi_status[$status])) {
            $errors[] = 'Status tidak valid.';
        }

        $sampul_baru = null;
        if (!$errors && galeri_upload_ada($_FILES['foto_sampul'] ?? null)) {
            $up = upload_gambar($_FILES['foto_sampul'], 'galeri');
            if ($up['sukses']) {
                $sampul_baru = $up['nama_file'];
            } else {
                $errors[] = $up['pesan'];
            }
        }

        if (!$errors) {
            $sampul = $lama['foto_sampul'] ?? null;
            if ($sampul_baru !== null) {
                $sampul = $sampul_baru;
            } elseif ($hapus_sampul) {
                $sampul = null;
            }
            $tanggal_db = ($tanggal === '') ? null : $tanggal;
            $desk_db    = ($desk === '') ? null : $desk;

            try {
                if ($id > 0) {
                    $st = $pdo->prepare(
                        'UPDATE galeri_kegiatan
                            SET nama_kegiatan = ?, deskripsi = ?, tanggal_kegiatan = ?, foto_sampul = ?, status = ?
                          WHERE id_galeri = ?'
                    );
                    $st->execute([$nama, $desk_db, $tanggal_db, $sampul, $status, $id]);
                } else {
                    $st = $pdo->prepare(
                        'INSERT INTO galeri_kegiatan (nama_kegiatan, deskripsi, tanggal_kegiatan, foto_sampul, status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $st->execute([$nama, $desk_db, $tanggal_db, $sampul, $status, $_SESSION['id_admin'] ?? null]);
                }

                // Hapus sampul lama kalau sudah diganti / dihapus
                if ($lama && !empty($lama['foto_sampul']) && $lama['foto_sampul'] !== $sampul) {
                    galeri_bersihkan_file($pdo, $lama['foto_sampul']);
                }

                set_flash('success', $id > 0 ? 'Album berhasil diperbarui.' : 'Album berhasil ditambahkan.');
                redirect($galeri_url);
            } catch (PDOException $ex) {
                error_log('galeri simpan_album: ' . $ex->getMessage());
                if ($sampul_baru !== null) {
                    hapus_gambar($sampul_baru);
                }
                $errors[] = 'Gagal menyimpan data. Silakan coba lagi.';
            }
        }

        // Ada kesalahan: tampilkan formulir lagi dengan isian tadi
        $aksi_paksa   = $id > 0 ? 'ubah' : 'tambah';
        $id_paksa     = $id;
        $form_kembali = [
            'id_galeri'        => $id,
            'nama_kegiatan'    => $nama,
            'deskripsi'        => $desk,
            'tanggal_kegiatan' => $tanggal,
            'status'           => $status,
            'foto_sampul'      => $lama['foto_sampul'] ?? null,
        ];
    }

    // ---------- Hapus album ----------
    elseif ($aksi_post === 'hapus_album') {
        $id    = (int)($_POST['id_galeri'] ?? 0);
        $album = galeri_ambil_album($pdo, $id);
        if (!$album) {
            set_flash('danger', 'Album tidak ditemukan.');
            redirect($galeri_url);
        }
        try {
            $st = $pdo->prepare('SELECT nama_file FROM foto_galeri WHERE id_galeri = ?');
            $st->execute([$id]);
            $berkas = $st->fetchAll(PDO::FETCH_COLUMN);

            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM foto_galeri WHERE id_galeri = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM galeri_kegiatan WHERE id_galeri = ?')->execute([$id]);
            $pdo->commit();

            foreach ($berkas as $b) {
                galeri_bersihkan_file($pdo, $b);
            }
            galeri_bersihkan_file($pdo, $album['foto_sampul']);
            set_flash('success', 'Album dan semua foto di dalamnya berhasil dihapus.');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('galeri hapus_album: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus album.');
        }
        redirect($galeri_url);
    }

    // ---------- Unggah foto ke album ----------
    elseif ($aksi_post === 'upload_foto') {
        $id    = (int)($_POST['id_galeri'] ?? 0);
        $album = galeri_ambil_album($pdo, $id);
        if (!$album) {
            set_flash('danger', 'Album tidak ditemukan.');
            redirect($galeri_url);
        }
        $tujuan = $galeri_url . '?aksi=foto&id=' . $id;
        $ket    = trim($_POST['keterangan'] ?? '');
        $ket_db = ($ket === '') ? null : $ket;
        $daftar = galeri_susun_file_banyak($_FILES['foto'] ?? null);

        $yang_dipilih = array_filter($daftar, 'galeri_upload_ada');
        if (!$yang_dipilih) {
            set_flash('warning', 'Belum ada foto yang dipilih.');
            redirect($tujuan);
        }
        if (count($yang_dipilih) > 10) {
            set_flash('danger', 'Maksimal 10 foto sekali unggah.');
            redirect($tujuan);
        }

        $st = $pdo->prepare('SELECT COALESCE(MAX(urutan_tampil), 0) FROM foto_galeri WHERE id_galeri = ?');
        $st->execute([$id]);
        $urutan = (int)$st->fetchColumn();

        $ok = 0;
        $gagal = [];
        foreach ($yang_dipilih as $f) {
            $up = upload_gambar($f, 'foto-galeri');
            if (!$up['sukses']) {
                $gagal[] = ($f['name'] ?? 'file') . ': ' . $up['pesan'];
                continue;
            }
            try {
                $urutan++;
                $ins = $pdo->prepare(
                    'INSERT INTO foto_galeri (id_galeri, nama_file, keterangan, urutan_tampil) VALUES (?, ?, ?, ?)'
                );
                $ins->execute([$id, $up['nama_file'], $ket_db, $urutan]);
                $ok++;
            } catch (PDOException $ex) {
                error_log('galeri upload_foto: ' . $ex->getMessage());
                hapus_gambar($up['nama_file']);
                $gagal[] = ($f['name'] ?? 'file') . ': gagal menyimpan ke database.';
            }
        }

        if ($ok > 0 && !$gagal) {
            set_flash('success', $ok . ' foto berhasil diunggah.');
        } elseif ($ok > 0) {
            set_flash('warning', $ok . ' foto berhasil. Gagal: ' . implode('; ', $gagal));
        } else {
            set_flash('danger', 'Unggah gagal. ' . implode('; ', $gagal));
        }
        redirect($tujuan);
    }

    // ---------- Simpan keterangan / urutan foto ----------
    elseif ($aksi_post === 'simpan_foto') {
        $id_foto = (int)($_POST['id_foto'] ?? 0);
        $id      = (int)($_POST['id_galeri'] ?? 0);
        $ket     = trim($_POST['keterangan'] ?? '');
        $urutan  = (int)($_POST['urutan_tampil'] ?? 0);
        try {
            $st = $pdo->prepare(
                'UPDATE foto_galeri SET keterangan = ?, urutan_tampil = ? WHERE id_foto = ? AND id_galeri = ?'
            );
            $st->execute([($ket === '' ? null : $ket), $urutan, $id_foto, $id]);
            set_flash('success', 'Foto berhasil diperbarui.');
        } catch (PDOException $ex) {
            error_log('galeri simpan_foto: ' . $ex->getMessage());
            set_flash('danger', 'Gagal memperbarui foto.');
        }
        redirect($galeri_url . '?aksi=foto&id=' . $id);
    }

    // ---------- Hapus satu foto ----------
    elseif ($aksi_post === 'hapus_foto') {
        $id_foto = (int)($_POST['id_foto'] ?? 0);
        $id      = (int)($_POST['id_galeri'] ?? 0);
        try {
            $st = $pdo->prepare('SELECT nama_file FROM foto_galeri WHERE id_foto = ? AND id_galeri = ?');
            $st->execute([$id_foto, $id]);
            $nama_file = $st->fetchColumn();
            if ($nama_file === false) {
                set_flash('danger', 'Foto tidak ditemukan.');
            } else {
                $pdo->prepare('DELETE FROM foto_galeri WHERE id_foto = ? AND id_galeri = ?')->execute([$id_foto, $id]);
                galeri_bersihkan_file($pdo, $nama_file);
                set_flash('success', 'Foto berhasil dihapus.');
            }
        } catch (PDOException $ex) {
            error_log('galeri hapus_foto: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus foto.');
        }
        redirect($galeri_url . '?aksi=foto&id=' . $id);
    }

    else {
        redirect($galeri_url);
    }
}

// ======================================================
// PERSIAPAN TAMPILAN (GET)
// ======================================================
$aksi     = $aksi_paksa ?? ($_GET['aksi'] ?? 'daftar');
$id_album = $id_paksa ?? (int)($_GET['id'] ?? 0);
if (!in_array($aksi, ['daftar', 'tambah', 'ubah', 'foto'], true)) {
    $aksi = 'daftar';
}

$album = null;
if ($aksi === 'ubah' || $aksi === 'foto') {
    $album = galeri_ambil_album($pdo, $id_album);
    if (!$album) {
        set_flash('danger', 'Album tidak ditemukan.');
        redirect($galeri_url);
    }
}

$form = null;
if ($aksi === 'tambah' || $aksi === 'ubah') {
    $form = $form_kembali ?? $album ?? [
        'id_galeri'        => 0,
        'nama_kegiatan'    => '',
        'deskripsi'        => '',
        'tanggal_kegiatan' => date('Y-m-d'),
        'status'           => 'draft',
        'foto_sampul'      => null,
    ];
}

$daftar_album = [];
$daftar_foto  = [];
if ($aksi === 'daftar') {
    $daftar_album = $pdo->query(
        'SELECT g.id_galeri, g.nama_kegiatan, g.deskripsi, g.tanggal_kegiatan, g.foto_sampul, g.status, (SELECT COUNT(1) FROM foto_galeri f WHERE f.id_galeri = g.id_galeri) AS jumlah_foto
           FROM galeri_kegiatan g
          ORDER BY g.tanggal_kegiatan DESC, g.id_galeri DESC'
    )->fetchAll();
} elseif ($aksi === 'foto') {
    $st = $pdo->prepare('SELECT id_foto, id_galeri, nama_file, keterangan, urutan_tampil FROM foto_galeri WHERE id_galeri = ? ORDER BY urutan_tampil ASC, id_foto ASC');
    $st->execute([$id_album]);
    $daftar_foto = $st->fetchAll();
}

$flash = get_flash();
$nama_admin = $_SESSION['username'] ?? $_SESSION['nama_admin'] ?? $_SESSION['admin_username'] ?? 'Admin';

$menu = [
    'index.php'      => 'Dashboard',
    'profil.php'     => 'Profil Sekolah',
    'guru.php'       => 'Guru',
    'berita.php'     => 'Berita',
    'pengumuman.php' => 'Pengumuman',
    'prestasi.php'   => 'Prestasi',
    'fasilitas.php'  => 'Fasilitas',
    'galeri.php'     => 'Galeri',
    'kontak.php'     => 'Kontak',
];
$judul_halaman = 'Kelola Galeri';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola Galeri - SDN 18 Pandan</title>
<style>
  :root {
    --hijau-tua: #1b5e20;
    --hijau: #2e7d4f;
    --hijau-btn: #5a8f5f;
    --merah: #c0675a;
    --teks: #2b3a2f;
    --abu: #6b7a70;
    --latar: #eef3ef;
    --garis: #e3e9e4;
  }
  html, body, div, aside, header, main, form, table, input, select, textarea, button, a, img { box-sizing: border-box; }
  body { margin: 0; font-family: "Segoe UI", Arial, sans-serif; background: var(--latar); color: var(--teks); display: flex; min-height: 100vh; }
  .sidebar { width: 250px; background: linear-gradient(180deg, var(--hijau-tua), var(--hijau)); color: #fff; padding: 24px 0; flex-shrink: 0; }
  .sidebar .brand { padding: 0 24px 24px; }
  .sidebar .brand b { font-size: 18px; display: block; }
  .sidebar .brand span { font-size: 13px; opacity: .8; }
  .sidebar a { display: block; padding: 12px 24px; color: #fff; text-decoration: none; font-size: 15px; }
  .sidebar a:hover { background: rgba(255,255,255,.12); }
  .sidebar a.aktif { background: rgba(255,255,255,.22); font-weight: 600; }
  .utama { flex: 1; min-width: 0; }
  .topbar { background: #fff; padding: 16px 28px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--garis); }
  .topbar h1 { font-size: 18px; margin: 0; }
  .topbar .kanan { display: flex; align-items: center; gap: 14px; font-size: 14px; }
  .konten { padding: 28px; }
  .kepala { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; gap: 12px; flex-wrap: wrap; }
  .kepala h2 { margin: 0; font-size: 20px; }
  .kartu { background: #fff; border-radius: 10px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
  .btn { display: inline-block; border: 0; border-radius: 6px; padding: 8px 14px; font-size: 13px; color: #fff; background: var(--hijau-btn); text-decoration: none; cursor: pointer; font-family: inherit; }
  .btn:hover { opacity: .9; }
  .btn-merah { background: var(--merah); }
  .btn-abu { background: #8a968d; }
  .btn-kecil { padding: 6px 12px; }
  .aksi { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
  .aksi form { margin: 0; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 12px; letter-spacing: .04em; color: var(--abu); text-transform: uppercase; padding: 10px 12px; border-bottom: 1px solid var(--garis); }
  td { padding: 12px; border-bottom: 1px solid var(--garis); vertical-align: middle; font-size: 14px; }
  .thumb { width: 90px; height: 64px; object-fit: cover; border-radius: 8px; background: #e6ecf5; display: flex; align-items: center; justify-content: center; color: #9aa8bd; font-size: 12px; }
  img.thumb { display: block; }
  .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 12px; }
  .badge-terbit { background: #dcefdf; color: #1d6b34; }
  .badge-draft { background: #eceff1; color: #5d6b73; }
  .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; }
  .alert-success { background: #dcefdf; color: #1d6b34; }
  .alert-danger { background: #f8dcd8; color: #8c3a30; }
  .alert-warning { background: #fdf0cf; color: #7a5b10; }
  .alert-info { background: #dfeaf7; color: #274d7a; }
  .alert ul { margin: 0; padding-left: 18px; }
  label { display: block; font-size: 13px; font-weight: 600; margin: 14px 0 6px; }
  input[type=text], input[type=date], input[type=number], select, textarea, input[type=file] { width: 100%; padding: 9px 12px; border: 1px solid #cfd8d2; border-radius: 6px; font-size: 14px; font-family: inherit; background: #fff; }
  textarea { min-height: 110px; resize: vertical; }
  .baris2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .bantuan { font-size: 12px; color: var(--abu); margin-top: 4px; }
  .sampul-sekarang { margin-top: 8px; }
  .sampul-sekarang img { width: 160px; height: 110px; object-fit: cover; border-radius: 8px; display: block; }
  .cek { display: flex; align-items: center; gap: 8px; margin-top: 8px; font-weight: 400; font-size: 13px; }
  .cek input { width: auto; }
  .kosong { text-align: center; color: var(--abu); padding: 30px 0; }
  .input-kecil { width: 80px !important; }
  .grid-foto td input[type=text] { min-width: 180px; }
  @media (max-width: 800px) {
    body { flex-direction: column; }
    .sidebar { width: 100%; }
    .baris2 { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>

<aside class="sidebar">
  <div class="brand"><b>SDN 18 Pandan</b><span>Panel Admin</span></div>
  <?php foreach ($menu as $file => $label): ?>
    <a href="<?= e(BASE_URL . '/admin/' . $file) ?>" class="<?= $file === 'galeri.php' ? 'aktif' : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</aside>

<div class="utama">
  <header class="topbar">
    <h1><?= e($judul_halaman) ?></h1>
    <div class="kanan">
      <span>Halo, <?= e($nama_admin) ?></span>
      <a href="<?= e(BASE_URL . '/admin/logout.php') ?>" class="btn btn-merah">Keluar</a>
    </div>
  </header>

  <main class="konten">

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

<?php // ================= DAFTAR ALBUM ================= ?>
<?php if ($aksi === 'daftar'): ?>

    <div class="kepala">
      <h2>Data Album Galeri (<?= count($daftar_album) ?>)</h2>
      <a href="<?= e($galeri_url . '?aksi=tambah') ?>" class="btn">+ Tambah Album</a>
    </div>

    <div class="kartu">
      <table>
        <thead>
          <tr>
            <th>Sampul</th>
            <th>Nama Kegiatan</th>
            <th>Tanggal</th>
            <th>Foto</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$daftar_album): ?>
          <tr><td colspan="6" class="kosong">Belum ada album. Klik "+ Tambah Album" untuk memulai.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_album as $a): ?>
          <tr>
            <td>
              <?php if (!empty($a['foto_sampul'])): ?>
                <img class="thumb" src="<?= e(UPLOAD_URL . $a['foto_sampul']) ?>" alt="Sampul">
              <?php else: ?>
                <div class="thumb">Foto</div>
              <?php endif; ?>
            </td>
            <td><?= e($a['nama_kegiatan']) ?></td>
            <td><?= e(tanggal_indonesia($a['tanggal_kegiatan'])) ?></td>
            <td><?= (int)$a['jumlah_foto'] ?></td>
            <td>
              <span class="badge badge-<?= e($a['status']) ?>"><?= e($galeri_opsi_status[$a['status']] ?? $a['status']) ?></span>
            </td>
            <td>
              <div class="aksi">
                <a class="btn btn-kecil" href="<?= e($galeri_url . '?aksi=foto&id=' . (int)$a['id_galeri']) ?>">Foto</a>
                <a class="btn btn-kecil" href="<?= e($galeri_url . '?aksi=ubah&id=' . (int)$a['id_galeri']) ?>">Ubah</a>
                <form method="post" onsubmit="return confirm('Hapus album ini beserta SEMUA foto di dalamnya? Tindakan ini tidak bisa dibatalkan.');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi_post" value="hapus_album">
                  <input type="hidden" name="id_galeri" value="<?= (int)$a['id_galeri'] ?>">
                  <button type="submit" class="btn btn-merah btn-kecil">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

<?php // ================= FORM TAMBAH / UBAH ALBUM ================= ?>
<?php elseif ($aksi === 'tambah' || $aksi === 'ubah'): ?>

    <div class="kepala">
      <h2><?= $aksi === 'ubah' ? 'Ubah Album' : 'Tambah Album' ?></h2>
      <a href="<?= e($galeri_url) ?>" class="btn btn-abu">&larr; Kembali</a>
    </div>

    <div class="kartu">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi_post" value="simpan_album">
        <input type="hidden" name="id_galeri" value="<?= (int)($form['id_galeri'] ?? 0) ?>">

        <label for="nama_kegiatan">Nama Kegiatan *</label>
        <input type="text" id="nama_kegiatan" name="nama_kegiatan" maxlength="200" required
               value="<?= e($form['nama_kegiatan'] ?? '') ?>">

        <div class="baris2">
          <div>
            <label for="tanggal_kegiatan">Tanggal Kegiatan</label>
            <input type="date" id="tanggal_kegiatan" name="tanggal_kegiatan"
                   value="<?= e($form['tanggal_kegiatan'] ?? '') ?>">
          </div>
          <div>
            <label for="status">Status</label>
            <select id="status" name="status">
              <?php foreach ($galeri_opsi_status as $nilai => $label): ?>
                <option value="<?= e($nilai) ?>" <?= ($form['status'] ?? 'draft') === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="bantuan">Hanya album "Terbit" yang nanti tampil di website publik.</div>
          </div>
        </div>

        <label for="deskripsi">Deskripsi</label>
        <textarea id="deskripsi" name="deskripsi"><?= e($form['deskripsi'] ?? '') ?></textarea>

        <label for="foto_sampul">Foto Sampul</label>
        <input type="file" id="foto_sampul" name="foto_sampul" accept="image/jpeg,image/png,image/webp">
        <div class="bantuan">JPG, PNG, atau WEBP. Maksimal 2 MB.</div>

        <?php if (!empty($form['foto_sampul'])): ?>
          <div class="sampul-sekarang">
            <img src="<?= e(UPLOAD_URL . $form['foto_sampul']) ?>" alt="Sampul sekarang">
            <label class="cek"><input type="checkbox" name="hapus_sampul" value="1"> Hapus foto sampul</label>
          </div>
        <?php endif; ?>

        <div class="aksi" style="margin-top:22px;">
          <button type="submit" class="btn">Simpan</button>
          <a href="<?= e($galeri_url) ?>" class="btn btn-abu">Batal</a>
        </div>
      </form>
    </div>

<?php // ================= KELOLA FOTO DALAM ALBUM ================= ?>
<?php elseif ($aksi === 'foto'): ?>

    <div class="kepala">
      <h2>Foto Album: <?= e($album['nama_kegiatan']) ?> (<?= count($daftar_foto) ?>)</h2>
      <a href="<?= e($galeri_url) ?>" class="btn btn-abu">&larr; Kembali ke Album</a>
    </div>

    <div class="kartu" style="margin-bottom:22px;">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi_post" value="upload_foto">
        <input type="hidden" name="id_galeri" value="<?= (int)$album['id_galeri'] ?>">

        <label for="foto">Unggah Foto (boleh pilih banyak sekaligus)</label>
        <input type="file" id="foto" name="foto[]" multiple accept="image/jpeg,image/png,image/webp" required>
        <div class="bantuan">JPG, PNG, atau WEBP. Maksimal 2 MB per foto dan 10 foto sekali unggah.</div>

        <label for="keterangan_baru">Keterangan (opsional, berlaku untuk semua foto yang diunggah)</label>
        <input type="text" id="keterangan_baru" name="keterangan">

        <div class="aksi" style="margin-top:18px;">
          <button type="submit" class="btn">Unggah</button>
        </div>
      </form>
    </div>

    <div class="kartu">
      <table class="grid-foto">
        <thead>
          <tr>
            <th>Foto</th>
            <th>Keterangan</th>
            <th>Urutan</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$daftar_foto): ?>
          <tr><td colspan="4" class="kosong">Belum ada foto di album ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_foto as $f): ?>
          <?php $form_id = 'ff' . (int)$f['id_foto']; ?>
          <tr>
            <td><img class="thumb" src="<?= e(UPLOAD_URL . $f['nama_file']) ?>" alt="Foto"></td>
            <td>
              <form id="<?= e($form_id) ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi_post" value="simpan_foto">
                <input type="hidden" name="id_foto" value="<?= (int)$f['id_foto'] ?>">
                <input type="hidden" name="id_galeri" value="<?= (int)$album['id_galeri'] ?>">
              </form>
              <input type="text" name="keterangan" form="<?= e($form_id) ?>" value="<?= e($f['keterangan'] ?? '') ?>">
            </td>
            <td><input type="number" class="input-kecil" name="urutan_tampil" form="<?= e($form_id) ?>" value="<?= (int)$f['urutan_tampil'] ?>"></td>
            <td>
              <div class="aksi">
                <button type="submit" form="<?= e($form_id) ?>" class="btn btn-kecil">Simpan</button>
                <form method="post" onsubmit="return confirm('Hapus foto ini?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi_post" value="hapus_foto">
                  <input type="hidden" name="id_foto" value="<?= (int)$f['id_foto'] ?>">
                  <input type="hidden" name="id_galeri" value="<?= (int)$album['id_galeri'] ?>">
                  <button type="submit" class="btn btn-merah btn-kecil">Hapus</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

<?php endif; ?>

  </main>
</div>

</body>
</html>