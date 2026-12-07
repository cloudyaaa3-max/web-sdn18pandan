<?php
/**
 * admin/index.php - Dashboard Admin SDN 18 Pandan
 * Memakai $pdo, sudah_login(), redirect(), BASE_URL dari config/koneksi.php
 */
require_once __DIR__ . '/../config/koneksi.php';

if (!sudah_login()) {
    redirect(BASE_URL . '/admin/login.php');
}
/* Statistik pengunjung */
$pengunjung_hari_ini = $pengunjung_bulan_ini = $total_pengunjung = 0;
try {
    $pengunjung_hari_ini  = (int)$pdo->query("SELECT COALESCE(SUM(jumlah_pengunjung),0) FROM statistik_pengunjung WHERE tanggal = CURDATE()")->fetchColumn();
    $pengunjung_bulan_ini = (int)$pdo->query("SELECT COALESCE(SUM(jumlah_pengunjung),0) FROM statistik_pengunjung WHERE YEAR(tanggal) = YEAR(CURDATE()) AND MONTH(tanggal) = MONTH(CURDATE())")->fetchColumn();
    $total_pengunjung     = (int)$pdo->query("SELECT COALESCE(SUM(jumlah_pengunjung),0) FROM statistik_pengunjung")->fetchColumn();
} catch (Throwable $e) {
    error_log('Statistik pengunjung gagal: ' . $e->getMessage());
}
function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function hitung(PDO $pdo, string $tabel): int
{
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM $tabel")->fetchColumn();
    } catch (Throwable $e) {
        error_log('Hitung gagal (' . $tabel . '): ' . $e->getMessage());
        return 0;
    }
}

function ambil(PDO $pdo, string $sql): array
{
    try {
        return $pdo->query($sql)->fetchAll();
    } catch (Throwable $e) {
        error_log('Query gagal: ' . $e->getMessage());
        return [];
    }
}

$namaAdmin = $_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? $_SESSION['username'] ?? 'Admin';

$ringkasan = [
    ['Guru',            hitung($pdo, 'guru'),            'guru.php',       '👩‍🏫'],
    ['Berita',          hitung($pdo, 'berita'),          'berita.php',     '📰'],
    ['Pengumuman',      hitung($pdo, 'pengumuman'),      'pengumuman.php', '📢'],
    ['Prestasi',        hitung($pdo, 'prestasi'),        'prestasi.php',   '🏆'],
    ['Fasilitas',       hitung($pdo, 'fasilitas'),       'fasilitas.php',  '🏫'],
    ['Galeri Kegiatan', hitung($pdo, 'galeri_kegiatan'), 'galeri.php',     '🖼️'],
    ['Foto Galeri',     hitung($pdo, 'foto_galeri'),     'galeri.php',     '📷'],
    ['Kontak',          hitung($pdo, 'kontak_sekolah'),  'kontak.php',     '☎️'],
];

$beritaTerbaru = ambil($pdo, 'SELECT * FROM berita ORDER BY 1 DESC LIMIT 5');
$statistik     = ambil($pdo, 'SELECT * FROM statistik_pengunjung ORDER BY 1 DESC LIMIT 10');

$menu = [
    ['Dashboard',    'index.php',      true],
    ['Profil Sekolah', 'profil.php',   false],
    ['Guru',         'guru.php',       false],
    ['Berita',       'berita.php',     false],
    ['Pengumuman',   'pengumuman.php', false],
    ['Prestasi',     'prestasi.php',   false],
    ['Fasilitas',    'fasilitas.php',  false],
    ['Galeri',       'galeri.php',     false],
    ['Kontak',       'kontak.php',     false],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Admin - SDN 18 Pandan</title>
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
  .btn-keluar{background:#c0392b;color:#fff;text-decoration:none;padding:7px 14px;border-radius:6px;font-size:13px}
  .isi{padding:24px}
  .isi h1{font-size:20px;margin-bottom:4px}
  .sub{color:var(--abu);font-size:14px;margin-bottom:20px}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;margin-bottom:24px}
  .kartu{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:16px;text-decoration:none;color:inherit;display:block}
  .kartu:hover{border-color:var(--hijau)}
  .kartu .ikon{font-size:22px}
  .kartu .angka{font-size:28px;font-weight:700;color:var(--hijau);margin:6px 0 2px}
  .kartu .label{font-size:13px;color:var(--abu)}
  .panel{background:#fff;border:1px solid var(--garis);border-radius:10px;padding:18px;margin-bottom:20px;overflow-x:auto}
  .panel h3{font-size:16px;margin-bottom:12px}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--garis)}
  th{color:var(--abu);font-weight:600;font-size:12px;text-transform:uppercase}
  .kosong{color:var(--abu);font-size:14px}
  @media(max-width:800px){
    .sidebar{transform:translateX(-100%)}
    .sidebar.buka{transform:none}
    .utama{margin-left:0}
    .burger{display:block}
    .isi{padding:16px}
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
      <strong>Dashboard</strong>
    </div>
    <div class="kanan">
      <span>Halo, <?= h($namaAdmin) ?></span>
      <a class="btn-keluar" href="<?= h(BASE_URL) ?>/admin/logout.php">Keluar</a>
    </div>
  </header>

  <main class="isi">
    <h1>Ringkasan Data</h1>
    <p class="sub">Jumlah data yang tersimpan di database saat ini.</p>

    <section class="grid">
      <?php foreach ($ringkasan as [$label, $jumlah, $url, $ikon]): ?>
        <a class="kartu" href="<?= h($url) ?>">
          <div class="ikon"><?= $ikon ?></div>
          <div class="angka"><?= (int)$jumlah ?></div>
          <div class="label"><?= h($label) ?></div>
        </a>
      <?php endforeach; ?>
    </section>
<section class="grid">
      <div class="kartu">
        <div class="ikon">👥</div>
        <div class="angka"><?= (int)$pengunjung_hari_ini ?></div>
        <div class="label">Pengunjung Hari Ini</div>
      </div>
      <div class="kartu">
        <div class="ikon">📅</div>
        <div class="angka"><?= (int)$pengunjung_bulan_ini ?></div>
        <div class="label">Pengunjung Bulan Ini</div>
      </div>
      <div class="kartu">
        <div class="ikon">📈</div>
        <div class="angka"><?= (int)$total_pengunjung ?></div>
        <div class="label">Total Kunjungan</div>
      </div>
    </section>
    <section class="panel">
      <h3>Berita Terbaru</h3>
      <?php if ($beritaTerbaru): ?>
        <table>
          <thead><tr><th>Judul</th><th>Tanggal</th></tr></thead>
          <tbody>
          <?php foreach ($beritaTerbaru as $b): ?>
            <tr>
              <td><?= h($b['judul'] ?? $b['title'] ?? '(tanpa judul)') ?></td>
              <td><?= h($b['tanggal'] ?? $b['created_at'] ?? $b['tgl_publish'] ?? '-') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="kosong">Belum ada berita.</p>
      <?php endif; ?>
    </section>

    <section class="panel">
      <h3>Statistik Pengunjung</h3>
      <?php if ($statistik): ?>
        <table>
          <thead><tr>
            <?php foreach (array_keys($statistik[0]) as $kolom): ?>
              <th><?= h(str_replace('_', ' ', $kolom)) ?></th>
            <?php endforeach; ?>
          </tr></thead>
          <tbody>
          <?php foreach ($statistik as $baris): ?>
            <tr>
              <?php foreach ($baris as $nilai): ?>
                <td><?= h($nilai) ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="kosong">Belum ada data pengunjung.</p>
      <?php endif; ?>
    </section>
  </main>
</div>

</body>
</html>