<?php
/**
 * profil.php (halaman publik, folder paling luar)
 * Membaca: profil_sekolah, struktur_organisasi, kontak_sekolah, media_sosial
 * Kalau data di database masih kosong, tampil teks bawaan dari profil.html lama.
 */
require_once __DIR__ . '/config/koneksi.php';
try {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
   $baru = empty($_SESSION['sudah_dihitung' . date('Ymd')]);
    $_SESSION['sudah_dihitung' . date('Ymd')] = true;

    $up = $pdo->prepare("UPDATE statistik_pengunjung
        SET jumlah_pengunjung = jumlah_pengunjung + 1,
            jumlah_pengunjung_unik = jumlah_pengunjung_unik + ?
        WHERE tanggal = CURDATE()");
    $up->execute([$baru ? 1 : 0]);
    if ($up->rowCount() === 0) {
        $in = $pdo->prepare("INSERT INTO statistik_pengunjung (tanggal, jumlah_pengunjung, jumlah_pengunjung_unik)
            VALUES (CURDATE(), 1, ?)");
        $in->execute([$baru ? 1 : 0]);
    }
} catch (Throwable $e) {
    error_log('Statistik gagal: ' . $e->getMessage());
}

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------- Fungsi bantu (awalan pubprofil_) ---------- */
function pubprofil_gambar_url($f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

function pubprofil_url_aman(string $u): string
{
    $skema = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    return in_array($skema, ['http', 'https'], true) ? $u : '#';
}

/** Cetak satu cabang bagan (rekursif) */
function pubprofil_cetak_node(array $node, array $anak, int $dalam, array &$terpakai): void
{
    $id = (int)$node['id_struktur'];
    if (isset($terpakai[$id]) || $dalam > 12) {
        return;
    }
    $terpakai[$id] = true;
    $foto = pubprofil_gambar_url($node['foto'] ?? '');
    $huruf = mb_strtoupper(mb_substr(trim((string)$node['nama_personel']), 0, 1));
    ?>
    <li>
      <div class="org-card">
        <?php if ($foto): ?>
          <img src="<?= h($foto) ?>" alt="<?= h($node['nama_personel']) ?>" class="org-foto">
        <?php else: ?>
          <div class="org-foto org-inisial"><?= h($huruf) ?></div>
        <?php endif; ?>
        <div class="org-nama"><?= h($node['nama_personel']) ?></div>
        <div class="org-jabatan"><?= h($node['jabatan']) ?></div>
      </div>
      <?php if (!empty($anak[$id])): ?>
        <ul>
          <?php foreach ($anak[$id] as $c) { pubprofil_cetak_node($c, $anak, $dalam + 1, $terpakai); } ?>
        </ul>
      <?php endif; ?>
    </li>
    <?php
}

/* ---------- Teks bawaan (dari profil.html lama) ---------- */
$bawaanSejarah = 'SD Negeri 18 Pandan berdiri sejak 17 November 1988 sebagai institusi pendidikan dasar yang berkomitmen melayani pendidikan masyarakat di wilayah Dusun Landau Tuan dan sekitarnya.';
$bawaanVisi = 'Mencetak generasi penerus bangsa yang berakhlak mulia, berwawasan luas, dan berkontribusi aktif dalam membangun Indonesia yang berdasarkan nilai-nilai Pancasila.';
$bawaanMisi = [
    'Membangun karakter peserta didik berdasarkan nilai-nilai Pancasila, seperti gotong royong, keadilan, persatuan, demokrasi, dan lain-lain.',
    'Mengembangkan potensi peserta didik secara holistik melalui pendidikan yang berbasis keilmuan, keagamaan, dan kebangsaan.',
    'Mendorong peserta didik untuk memiliki sikap saling menghargai, toleransi, dan kepedulian terhadap sesama.',
    'Menyediakan lingkungan belajar yang kondusif untuk mengaktifkan kreativitas, inovasi, dan kepemimpinan peserta didik.',
    'Menanamkan rasa cinta tanah air dan kebangsaan serta mempersiapkan peserta didik untuk menjadi warga negara yang bertanggung jawab dan berperan aktif dalam membangun Indonesia yang maju dan sejahtera.',
    'Menciptakan suasana belajar kondusif, kreatif dan menyenangkan.',
];

/* ---------- Ambil data ---------- */
$profil = [];
$semuaStruktur = [];
$kontak = [];
$media = [];

try {
    $profil = $pdo->query('SELECT * FROM profil_sekolah ORDER BY id_profil ASC LIMIT 1')->fetch() ?: [];
} catch (Throwable $e) {
    error_log('Publik: ambil profil gagal: ' . $e->getMessage());
}
try {
    $semuaStruktur = $pdo->query('SELECT * FROM struktur_organisasi ORDER BY urutan_tampil ASC, id_struktur ASC')->fetchAll();
} catch (Throwable $e) {
    error_log('Publik: ambil struktur gagal: ' . $e->getMessage());
}
try {
    $kontak = $pdo->query('SELECT * FROM kontak_sekolah ORDER BY urutan_tampil ASC, id_kontak ASC')->fetchAll();
} catch (Throwable $e) {
    error_log('Publik: ambil kontak gagal: ' . $e->getMessage());
}
try {
    $media = $pdo->query('SELECT * FROM media_sosial WHERE status = 1 ORDER BY urutan_tampil ASC, id_media ASC')->fetchAll();
} catch (Throwable $e) {
    error_log('Publik: ambil media sosial gagal: ' . $e->getMessage());
}

/* Telepon dan email dicari dari jenis_kontak */
$telepon = '0812 3456 7890';
$email   = 'sdn18pandan@gmail.com';
$adaTelp = false;
$adaMail = false;
foreach ($kontak as $k) {
    $jenis = mb_strtolower((string)($k['jenis_kontak'] ?? ''));
    $nilai = trim((string)($k['nilai_kontak'] ?? ''));
    if ($nilai === '') continue;
    if (!$adaTelp && preg_match('/telp|telepon|phone|hp|wa|whatsapp/u', $jenis)) {
        $telepon = $nilai;
        $adaTelp = true;
    } elseif (!$adaMail && strpos($jenis, 'mail') !== false) {
        $email = $nilai;
        $adaMail = true;
    }
}

/* Isi profil (database dulu, kalau kosong pakai bawaan) */
$sejarahDb = trim((string)($profil['sejarah'] ?? ''));
$sejarah   = $sejarahDb !== '' ? $sejarahDb : $bawaanSejarah;

$visiDb = trim((string)($profil['visi'] ?? ''));
$visi   = $visiDb !== '' ? $visiDb : $bawaanVisi;

$misi = [];
foreach (preg_split('/\R/u', (string)($profil['misi'] ?? '')) as $baris) {
    $baris = trim(preg_replace('/^\s*\d+[\.\)]\s*/u', '', $baris));
    if ($baris !== '') $misi[] = $baris;
}
if (!$misi) $misi = $bawaanMisi;

$namaSekolahDb = trim((string)($profil['nama_sekolah'] ?? '')) ?: 'SD Negeri 18 Pandan';
$alamat  = trim((string)($profil['alamat'] ?? '')) ?: 'Dusun Landau Tuan';
$logoUrl = pubprofil_gambar_url($profil['logo'] ?? '') ?: 'assets/img/logo-sekolah.png';
$fotoUrl = pubprofil_gambar_url($profil['foto_sekolah'] ?? '') ?: 'assets/img/hero-sekolah.jpeg';

/* Susun pohon struktur */
$anak = [];
$akar = [];
$daftarId = [];
foreach ($semuaStruktur as $r) {
    $daftarId[(int)$r['id_struktur']] = true;
}
foreach ($semuaStruktur as $r) {
    $p = (int)($r['parent_id'] ?? 0);
    if ($p > 0 && isset($daftarId[$p]) && $p !== (int)$r['id_struktur']) {
        $anak[$p][] = $r;
    } else {
        $akar[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Sekolah - SD Negeri 18 Pandan</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Google Fonts: Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8fafc;
        }
        .bg-navy { background-color: #0b4a8f; }
        .text-navy { color: #0b4a8f; }
        .btn-red { background-color: #dc2626; color: white; border-radius: 50px; }
        .btn-red:hover { background-color: #b91c1c; color: white; }

        /* Page Header */
        .page-header {
            background-color: #0b4a8f;
            color: white;
            padding: 45px 0;
        }

        /* Kartu Visi & Misi */
        .visi-card {
            background-color: #0b4a8f;
            color: white;
            border-radius: 16px;
            padding: 32px;
            height: 100%;
        }
        .misi-card {
            background-color: #ffffff;
            border-radius: 16px;
            padding: 32px;
            border: 1px solid #e2e8f0;
            height: 100%;
        }
        .misi-badge {
            background-color: #eff6ff;
            color: #0b4a8f;
            font-weight: 700;
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 6px;
            min-width: 32px;
            text-align: center;
        }

        /* Kotak kosong struktur */
        .org-placeholder {
            border: 2px dashed #cbd5e1;
            background-color: #f8fafc;
            border-radius: 14px;
            padding: 40px 24px;
        }

        /* Bagan struktur organisasi */
        .org-scroll { overflow-x: auto; padding-bottom: 12px; }
        .org-tree { display: flex; justify-content: center; min-width: max-content; margin: 0 auto; }
        .org-tree ul {
            padding: 20px 0 0 0; position: relative; display: flex;
            justify-content: center; list-style: none; margin: 0;
        }
        .org-tree > ul { padding-top: 0; }
        .org-tree li { position: relative; padding: 20px 8px 0 8px; text-align: center; }
        .org-tree > ul > li { padding-top: 0; }
        .org-tree li::before, .org-tree li::after {
            content: ''; position: absolute; top: 0; right: 50%;
            border-top: 2px solid #cbd5e1; width: 50%; height: 20px;
        }
        .org-tree li::after { right: auto; left: 50%; border-left: 2px solid #cbd5e1; }
        .org-tree > ul > li::before, .org-tree > ul > li::after { display: none; }
        .org-tree li:only-child::before, .org-tree li:only-child::after { display: none; }
        .org-tree li:only-child { padding-top: 20px; }
        .org-tree > ul > li:only-child { padding-top: 0; }
        .org-tree li:first-child::before, .org-tree li:last-child::after { border: 0 none; }
        .org-tree li:last-child::before { border-right: 2px solid #cbd5e1; border-radius: 0 6px 0 0; }
        .org-tree li:first-child::after { border-radius: 6px 0 0 0; }
        .org-tree ul ul::before {
            content: ''; position: absolute; top: 0; left: 50%;
            border-left: 2px solid #cbd5e1; height: 20px;
        }
        .org-card {
            display: inline-block; background: #fff; border: 1px solid #e2e8f0;
            border-radius: 14px; padding: 14px 16px; width: 170px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .08);
        }
        .org-foto {
            width: 64px; height: 64px; border-radius: 50%; object-fit: cover;
            margin: 0 auto 8px auto; display: block; background: #eff6ff;
        }
        .org-inisial {
            display: flex; align-items: center; justify-content: center;
            color: #0b4a8f; font-weight: 700; font-size: 1.4rem;
        }
        .org-nama { font-size: .82rem; font-weight: 600; color: #0b4a8f; line-height: 1.3; }
        .org-jabatan { font-size: .75rem; color: #64748b; margin-top: 2px; }
    </style>
</head>
<body>

    <!-- 1. Top Bar -->
    <div class="bg-navy text-white py-2 small">
        <div class="container d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <span class="me-3"><i class="bi bi-telephone-fill me-1"></i> TELP: <?= h($telepon) ?></span>
                <span><i class="bi bi-envelope-fill me-1"></i> EMAIL: <?= h($email) ?></span>
            </div>
            <div class="d-flex gap-3">
                <?php if ($media): ?>
                    <?php foreach ($media as $m): ?>
                        <a href="<?= h(pubprofil_url_aman((string)$m['link_media'])) ?>" target="_blank" rel="noopener noreferrer" class="text-white text-decoration-none"><?= h($m['nama_platform']) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="#" class="text-white text-decoration-none">Instagram</a>
                    <a href="#" class="text-white text-decoration-none">TikTok</a>
                    <a href="#" class="text-white text-decoration-none">YouTube</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 2. Navbar Utama -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="index.html">
                <img src="<?= h($logoUrl) ?>" alt="Logo SDN 18 Pandan" width="48" height="48" class="me-2" onerror="this.style.display='none'">
                <div>
                    <div class="fw-bold text-navy lh-1" style="font-size: 1.05rem;">SD NEGERI 18 PANDAN</div>
                    <small class="text-muted fst-italic" style="font-size: 0.75rem;">Berilmu, Berkarakter, Berprestasi</small>
                </div>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3 fw-medium small">
                    <li class="nav-item"><a class="nav-link" href="index.html">BERANDA</a></li>
                    <li class="nav-item"><a class="nav-link active text-danger fw-bold border-bottom border-danger border-2" href="profil.php">PROFIL</a></li>
                    <li class="nav-item"><a class="nav-link" href="berita.html">BERITA</a></li>
                    <li class="nav-item"><a class="nav-link" href="galeri.html">GALERI</a></li>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-red btn-sm px-4 fw-semibold" href="kontak.html">KONTAK</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- 3. Header Halaman Profil -->
    <header class="page-header">
        <div class="container">
            <nav aria-label="breadcrumb" class="small mb-2">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="index.html" class="text-white-50 text-decoration-none">Beranda</a></li>
                    <li class="breadcrumb-item active text-white" aria-current="page">Profil Sekolah</li>
                </ol>
            </nav>
            <h1 class="fw-bold mb-1">Profil Sekolah</h1>
            <p class="mb-0 opacity-75">Mengenal SD Negeri 18 Pandan lebih dekat.</p>
        </div>
    </header>

    <!-- 4. Sejarah & Identitas Sekolah -->
    <section class="py-5 bg-white">
        <div class="container">
            <div class="row g-4 align-items-center">
                <div class="col-lg-7">
                    <span class="text-danger fw-bold small text-uppercase">Tentang Sekolah</span>
                    <h3 class="fw-bold text-navy mt-1 mb-2">Sejarah &amp; Identitas Sekolah</h3>
                    <?php if ($sejarahDb === ''): ?>
                        <span class="badge bg-light text-secondary border fw-normal mb-3">Konten sementara · menunggu naskah resmi sekolah</span>
                    <?php endif; ?>

                    <h6 class="fw-bold text-navy mb-3">Sejarah SD Negeri 18 Pandan</h6>
                    <p class="text-muted small mb-4"><?= nl2br(h($sejarah)) ?></p>

                    <table class="table table-borderless table-sm small mb-0" style="max-width: 450px;">
                        <tbody>
                            <tr>
                                <td class="text-muted" width="140">Nama sekolah</td>
                                <td class="fw-semibold text-navy"><?= h($namaSekolahDb) ?></td>
                            </tr>
                            <tr>
                                <td class="text-muted">NPSN</td>
                                <td class="fw-semibold text-navy">30102756</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Lokasi</td>
                                <td class="fw-semibold text-navy"><?= h($alamat) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="col-lg-5">
                    <div class="card border shadow-sm rounded-4 overflow-hidden">
                        <img src="<?= h($fotoUrl) ?>" alt="SD Negeri 18 Pandan" class="img-fluid w-100" style="height: 260px; object-fit: cover;">
                        <div class="card-body p-3">
                            <h6 class="fw-bold text-navy mb-0">SD Negeri 18 Pandan</h6>
                            <small class="text-muted">Berilmu, Berkarakter, Berprestasi</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 5. Visi & Misi -->
    <section class="py-5" style="background-color: #eef4fb;">
        <div class="container">
            <h3 class="fw-bold text-navy mb-1">Visi &amp; Misi</h3>
            <p class="text-muted small mb-4">Arah pendidikan SD Negeri 18 Pandan.</p>

            <div class="row g-4">
                <!-- Kolom Visi -->
                <div class="col-lg-4">
                    <div class="visi-card shadow-sm">
                        <div class="small fw-semibold text-uppercase opacity-75 mb-3">Visi</div>
                        <p class="fs-5 fw-semibold lh-base mb-0">“<?= nl2br(h($visi)) ?>”</p>
                    </div>
                </div>

                <!-- Kolom Misi -->
                <div class="col-lg-8">
                    <div class="misi-card shadow-sm">
                        <div class="small fw-bold text-uppercase text-navy text-center mb-4">Misi</div>
                        <div class="d-flex flex-column gap-3 small text-secondary">
                            <?php foreach ($misi as $i => $butir): ?>
                            <div class="d-flex align-items-start gap-3">
                                <span class="misi-badge"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                <div><?= h($butir) ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 6. Struktur Organisasi -->
    <section class="py-5 bg-white">
        <div class="container">
            <h3 class="fw-bold text-navy mb-1">Struktur Organisasi</h3>
            <p class="text-muted small mb-4">Susunan jabatan dan hubungan kerja di SD Negeri 18 Pandan.</p>

            <?php if ($akar): ?>
                <div class="org-scroll">
                    <div class="org-tree">
                        <ul>
                            <?php
                            $terpakai = [];
                            foreach ($akar as $a) {
                                pubprofil_cetak_node($a, $anak, 0, $terpakai);
                            }
                            ?>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <div class="org-placeholder">
                    <h6 class="fw-bold text-navy mb-2">Bagan resmi belum tersedia</h6>
                    <p class="text-muted small mb-0">Data struktur organisasi sedang disiapkan oleh sekolah.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 7. Kenali Sekolah Lebih Dekat -->
    <section class="py-5" style="background-color: #eef4fb;">
        <div class="container">
            <h3 class="fw-bold text-navy mb-4">Kenali Sekolah Lebih Dekat</h3>
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="card border shadow-sm p-4 rounded-4 h-100">
                        <h6 class="fw-bold text-navy mb-1">Guru &amp; Tenaga Kependidikan</h6>
                        <p class="text-muted small mb-3">Informasi pendidik dan tenaga kependidikan sekolah.</p>
                        <a href="guru.html" class="text-danger fw-semibold small text-decoration-none">Lihat guru &amp; tendik &rarr;</a>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card border shadow-sm p-4 rounded-4 h-100">
                        <h6 class="fw-bold text-navy mb-1">Fasilitas Sekolah</h6>
                        <p class="text-muted small mb-3">Informasi sarana dan prasarana pendukung belajar.</p>
                        <a href="fasilitas.html" class="text-danger fw-semibold small text-decoration-none">Lihat fasilitas &rarr;</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 8. Footer -->
    <footer class="bg-navy text-white pt-4 pb-3">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center flex-wrap border-bottom border-secondary pb-3 mb-3">
                <div>
                    <h6 class="fw-bold mb-0">SD NEGERI 18 PANDAN</h6>
                    <small class="opacity-75">Berilmu, Berkarakter, Berprestasi</small>
                </div>
                <div class="small opacity-75 mt-2 mt-md-0">
                    Kontak: <?= h($telepon) ?> | <?= h($email) ?>
                </div>
            </div>
            <div class="text-center small opacity-75">
                &copy; <?= date('Y') ?> SD Negeri 18 Pandan. Semua hak dilindungi.
            </div>
        </div>
    </footer>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>