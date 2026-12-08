<?php
/**
- profil.php (halaman publik, folder paling luar)
- Membaca: profil_sekolah, struktur_organisasi, kontak_sekolah, media_sosial
- Kalau data di database masih kosong, tampil teks bawaan dari profil.html lama.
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

/** Cetak satu cabang bagan (rekursif dengan gaya mewah & bouncing) */
function pubprofil_cetak_node(array $node, array $anak, int $dalam, array &$terpakai): void
{
    $id = (int)$node['id_struktur'];
    if (isset($terpakai[$id]) || $dalam > 12) {
        return;
    }
    $terpakai[$id] = true;
    $foto = pubprofil_gambar_url($node['foto'] ?? '');
    $huruf = mb_strtoupper(mb_substr(trim((string)$node['nama_personel']), 0, 1));
    $levelClass = $dalam === 0 ? 'level-1' : ($dalam === 1 ? 'level-2' : '');
    $delayClass = 'delay-' . min($dalam + 1, 6);
    ?>
    <li>
      <div class="org-card <?= $levelClass ?> reveal-bounce <?= $delayClass ?>">
        <?php if ($foto): ?>
          <img src="<?= h($foto) ?>" alt="<?= h($node['nama_personel']) ?>" class="org-foto">
        <?php else: ?>
          <div class="org-foto org-inisial"><?= h($huruf) ?></div>
        <?php endif; ?>
        <div class="org-jabatan"><?= h($node['jabatan']) ?></div>
        <div class="org-nama"><?= h($node['nama_personel']) ?></div>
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
$bawaanSejarah = 'SD Negeri 18 Pandan berdiri sejak 17 November 1988 sebagai institusi pendidikan dasar yang berkomitmen melayani dan mencerdaskan masyarakat di wilayah Dusun Landau Tuan dan sekitarnya.';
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
$alamat  = trim((string)($profil['alamat'] ?? '')) ?: 'Dusun Landau Tuan, Kec. Tempunak, Kab. Sintang';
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
    <title>Profil Sekolah - <?= h($namaSekolahDb) ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Google Fonts: Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy-dark: #062346;
            --navy-main: #0b4a8f;
            --navy-soft: #eef4fb;
            --gold-accent: #d97706;
            --gold-light: #f59e0b;
            --red-accent: #dc2626;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            overflow-x: hidden;
        }
        .bg-navy { background-color: var(--navy-main); }
        .text-navy { color: var(--navy-main); }
        .text-navy-dark { color: var(--navy-dark); }

        .btn-red {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: #ffffff;
            border-radius: 50px;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25);
            transition: all 0.25s ease;
        }
        .btn-red:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(220, 38, 38, 0.35);
            color: #ffffff;
        }

        /* Animasi Scroll-Reveal Bouncing */
        .reveal-bounce {
            opacity: 0;
            transform: translateY(34px) scale(0.97);
            transition: opacity 0.65s ease, transform 0.75s cubic-bezier(0.34, 1.56, 0.64, 1);
            will-change: opacity, transform;
        }
        .reveal-bounce.is-visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .delay-1 { transition-delay: 0.08s; }
        .delay-2 { transition-delay: 0.16s; }
        .delay-3 { transition-delay: 0.24s; }
        .delay-4 { transition-delay: 0.32s; }
        .delay-5 { transition-delay: 0.40s; }
        .delay-6 { transition-delay: 0.48s; }

        @media (prefers-reduced-motion: reduce) {
            .reveal-bounce {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }

        /* Section Pill Label */
        .section-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background-color: #eef4fb;
            color: var(--navy-main);
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 6px 14px;
            border-radius: 50px;
            border: 1px solid rgba(11, 74, 143, 0.12);
        }

        /* Page Header Mewah */
        .page-header {
            background: linear-gradient(135deg, #051c38 0%, #0b4a8f 65%, #125eb3 100%);
            color: #ffffff;
            padding: 56px 0 64px;
            position: relative;
            overflow: hidden;
        }
        .page-header::after {
            content: '';
            position: absolute;
            right: -80px;
            top: -80px;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245, 158, 11, 0.18) 0%, transparent 70%);
            pointer-events: none;
        }

        /* Kartu Identitas & Foto */
        .identity-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 20px 24px;
            transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.25s ease;
        }
        .identity-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(6, 35, 70, 0.06);
        }
        .photo-frame {
            position: relative;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 18px 36px rgba(6, 35, 70, 0.12);
            border: 1px solid #e2e8f0;
            background: #ffffff;
            transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        .photo-frame:hover {
            transform: translateY(-4px);
        }
        .photo-frame img {
            transition: transform 0.5s ease;
        }
        .photo-frame:hover img {
            transform: scale(1.03);
        }
        .photo-frame-badge {
            position: absolute;
            top: 14px;
            left: 14px;
            z-index: 2;
            background: rgba(6, 35, 70, 0.85);
            backdrop-filter: blur(6px);
            color: #ffffff;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 50px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        /* Kartu Visi & Misi Mewah */
        .visi-card {
            background: linear-gradient(155deg, #062346 0%, #0b4a8f 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 36px 32px;
            height: 100%;
            position: relative;
            overflow: hidden;
            box-shadow: 0 16px 32px rgba(6, 35, 70, 0.15);
            border-top: 4px solid var(--gold-light);
        }
        .visi-quote-icon {
            font-size: 2.5rem;
            color: var(--gold-light);
            opacity: 0.85;
            line-height: 1;
        }
        .misi-card {
            background-color: #ffffff;
            border-radius: 20px;
            padding: 36px 32px;
            border: 1px solid #e2e8f0;
            height: 100%;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.04);
        }
        .misi-item {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 12px 14px;
            border-radius: 12px;
            background-color: #f8fafc;
            border: 1px solid #eef2f6;
            transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1), background-color 0.2s ease, border-color 0.2s ease;
        }
        .misi-item:hover {
            transform: translateX(4px);
            background-color: #eff6ff;
            border-color: #bfdbfe;
        }
        .misi-badge {
            background: linear-gradient(135deg, #0b4a8f 0%, #062346 100%);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.72rem;
            padding: 5px 9px;
            border-radius: 8px;
            min-width: 34px;
            text-align: center;
            flex-shrink: 0;
        }

        /* Kotak kosong struktur */
        .org-placeholder {
            border: 2px dashed #cbd5e1;
            background-color: #f8fafc;
            border-radius: 16px;
            padding: 40px 24px;
            text-align: center;
        }

        /* Bagan Struktur Organisasi Dinamis + Desain Mewah */
        .org-public-wrap {
            background: radial-gradient(circle at top, #ffffff 0%, #f1f5fb 100%);
            border: 1px solid #dbe4f0;
            border-radius: 22px;
            padding: 40px 24px;
            box-shadow: 0 14px 32px rgba(6, 35, 70, 0.05);
        }
        .org-scroll { overflow-x: auto; padding-bottom: 12px; }
        .org-tree { display: flex; justify-content: center; min-width: max-content; margin: 0 auto; }
        .org-tree ul {
            padding: 24px 0 0 0; position: relative; display: flex;
            justify-content: center; list-style: none; margin: 0;
        }
        .org-tree > ul { padding-top: 0; }
        .org-tree li { position: relative; padding: 24px 12px 0 12px; text-align: center; }
        .org-tree > ul > li { padding-top: 0; }
        .org-tree li::before, .org-tree li::after {
            content: ''; position: absolute; top: 0; right: 50%;
            border-top: 2px solid #94a3b8; width: 50%; height: 24px;
        }
        .org-tree li::after { right: auto; left: 50%; border-left: 2px solid #94a3b8; }
        .org-tree > ul > li::before, .org-tree > ul > li::after { display: none; }
        .org-tree li:only-child::before, .org-tree li:only-child::after { display: none; }
        .org-tree li:only-child { padding-top: 24px; }
        .org-tree > ul > li:only-child { padding-top: 0; }
        .org-tree li:first-child::before, .org-tree li:last-child::after { border: 0 none; }
        .org-tree li:last-child::before { border-right: 2px solid #94a3b8; border-radius: 0 8px 0 0; }
        .org-tree li:first-child::after { border-radius: 8px 0 0 0; }
        .org-tree ul ul::before {
            content: ''; position: absolute; top: 0; left: 50%;
            border-left: 2px solid #94a3b8; height: 24px;
        }

        .org-card {
            display: inline-block;
            background: #ffffff;
            border: 1px solid #dbe4f0;
            border-top: 4px solid var(--navy-main);
            border-radius: 16px;
            padding: 18px 20px;
            min-width: 210px;
            max-width: 250px;
            box-shadow: 0 8px 20px rgba(6, 35, 70, 0.06);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.25s ease;
        }
        .org-card:hover {
            transform: translateY(-5px) scale(1.02);
            box-shadow: 0 14px 28px rgba(6, 35, 70, 0.13);
        }
        .org-card.level-1 {
            background: linear-gradient(135deg, #062346 0%, #0b4a8f 100%);
            color: #ffffff;
            border: none;
            border-top: 4px solid var(--gold-light);
            min-width: 240px;
            box-shadow: 0 12px 26px rgba(6, 35, 70, 0.18);
        }
        .org-card.level-2 {
            border-top-color: var(--gold-light);
        }
        .org-foto {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            object-fit: cover;
            margin: 0 auto 12px auto;
            display: block;
            border: 3px solid var(--gold-light);
            background: #eef4fb;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
        }
        .org-inisial {
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--navy-main);
            font-weight: 700;
            font-size: 1.35rem;
        }
        .org-card.level-1 .org-inisial {
            background: rgba(255, 255, 255, 0.15);
            color: #fcd34d;
        }
        .org-jabatan {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: var(--navy-main);
            opacity: 0.85;
            margin-bottom: 4px;
        }
        .org-card.level-1 .org-jabatan {
            color: #fcd34d;
            opacity: 0.95;
        }
        .org-nama {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--navy-dark);
            line-height: 1.35;
        }
        .org-card.level-1 .org-nama {
            color: #ffffff;
        }

        /* Kartu Kenali Sekolah Lebih Dekat */
        .explore-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 28px;
            height: 100%;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.04);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), border-color 0.25s ease, box-shadow 0.25s ease;
        }
        .explore-card:hover {
            transform: translateY(-5px);
            border-color: #bfdbfe;
            box-shadow: 0 14px 28px rgba(11, 74, 143, 0.1);
        }
        .explore-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background-color: #eef4fb;
            color: var(--navy-main);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>

    <!-- 1. Top Bar -->
    <div class="bg-navy text-white py-2 small">
        <div class="container d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span class="me-3"><i class="bi bi-telephone-fill me-1"></i> TELP: <?= h($telepon) ?></span>
                <span><i class="bi bi-envelope-fill me-1"></i> EMAIL: <?= h($email) ?></span>
            </div>
            <div class="d-flex gap-3">
                <?php if ($media): ?>
                    <?php foreach ($media as $m): ?>
                        <a href="<?= h(pubprofil_url_aman((string)$m['link_media'])) ?>" target="_blank" rel="noopener noreferrer" class="text-white text-decoration-none opacity-75"><?= h($m['nama_platform']) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="#" class="text-white text-decoration-none opacity-75">Instagram</a>
                    <a href="#" class="text-white text-decoration-none opacity-75">TikTok</a>
                    <a href="#" class="text-white text-decoration-none opacity-75">YouTube</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 2. Navbar Utama -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top py-2">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="index.html">
                <img src="<?= h($logoUrl) ?>" alt="Logo SDN 18 Pandan" width="48" height="48" class="me-2" onerror="this.style.display='none'">
                <div>
                    <div class="fw-bold text-navy lh-1" style="font-size: 1.05rem;">SD NEGERI 18 PANDAN</div>
                    <small class="text-muted fst-italic" style="font-size: 0.74rem;">Berilmu, Berkarakter, Berprestasi</small>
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
                        <a class="btn btn-red btn-sm px-4 py-2 fw-semibold" href="kontak.html">KONTAK</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- 3. Header Halaman Profil -->
    <header class="page-header">
        <div class="container position-relative reveal-bounce is-visible">
            <nav aria-label="breadcrumb" class="small mb-2">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="index.html" class="text-white-50 text-decoration-none">Beranda</a></li>
                    <li class="breadcrumb-item active text-white fw-semibold" aria-current="page">Profil Sekolah</li>
                </ol>
            </nav>
            <h1 class="fw-bold display-6 mb-2">Profil Sekolah</h1>
            <p class="mb-0 text-white-50" style="max-width: 560px;">Mengenal sejarah, identitas resmi, visi misi, serta tata kelola SD Negeri 18 Pandan lebih dekat.</p>
        </div>
    </header>

    <!-- 4. Sejarah & Identitas Sekolah -->
    <section class="py-5 bg-white">
        <div class="container py-2">
            <div class="row g-5 align-items-center">
                <div class="col-lg-7 reveal-bounce">
                    <span class="section-pill mb-3"><i class="bi bi-building"></i> Tentang Sekolah</span>
                    <h2 class="fw-bold text-navy-dark mb-2">Sejarah &amp; Identitas Sekolah</h2>
                    <?php if ($sejarahDb === ''): ?>
                        <span class="badge bg-light text-secondary border fw-normal mb-3">Konten sementara · menunggu naskah resmi sekolah</span>
                    <?php endif; ?>

                    <p class="text-secondary small lh-lg mb-4"><?= nl2br(h($sejarah)) ?></p>

                    <div class="identity-box">
                        <table class="table table-borderless table-sm small mb-0">
                            <tbody>
                                <tr>
                                    <td class="text-muted py-2" width="150"><i class="bi bi-mortarboard text-navy me-2"></i>Nama Sekolah</td>
                                    <td class="fw-bold text-navy-dark py-2"><?= h($namaSekolahDb) ?></td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-2"><i class="bi bi-hash text-navy me-2"></i>NPSN</td>
                                    <td class="fw-bold text-navy-dark py-2">30102756</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-2"><i class="bi bi-geo-alt text-navy me-2"></i>Lokasi</td>
                                    <td class="fw-bold text-navy-dark py-2"><?= h($alamat) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-lg-5 reveal-bounce delay-2">
                    <div class="photo-frame">
                        <span class="photo-frame-badge"><i class="bi bi-patch-check-fill text-warning me-1"></i> NPSN 30102756</span>
                        <img src="<?= h($fotoUrl) ?>" alt="SD Negeri 18 Pandan" class="img-fluid w-100" style="height: 290px; object-fit: cover;">
                        <div class="p-3 d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="fw-bold text-navy-dark mb-0"><?= h($namaSekolahDb) ?></h6>
                                <small class="text-muted">Berilmu, Berkarakter, Berprestasi</small>
                            </div>
                            <span class="badge rounded-pill" style="background-color: #eef4fb; color: #0b4a8f;">Sejak 1988</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 5. Visi & Misi -->
    <section class="py-5" style="background-color: #eef4fb;">
        <div class="container py-2">
            <div class="text-center mb-5 reveal-bounce">
                <span class="section-pill bg-white mb-2"><i class="bi bi-compass"></i> Arah Pendidikan</span>
                <h2 class="fw-bold text-navy-dark mb-1">Visi &amp; Misi Sekolah</h2>
                <p class="text-muted small mb-0">Landasan pembentukan karakter dan prestasi peserta didik SD Negeri 18 Pandan.</p>
            </div>

            <div class="row g-4">
                <!-- Kolom Visi -->
                <div class="col-lg-4 reveal-bounce delay-1">
                    <div class="visi-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="badge rounded-pill px-3 py-2" style="background: rgba(255,255,255,0.14); color: #fcd34d; letter-spacing: 1px;">VISI SEKOLAH</span>
                            <i class="bi bi-quote visi-quote-icon"></i>
                        </div>
                        <p class="fs-5 fw-semibold lh-base mb-0">“<?= nl2br(h($visi)) ?>”</p>
                    </div>
                </div>

                <!-- Kolom Misi -->
                <div class="col-lg-8 reveal-bounce delay-2">
                    <div class="misi-card">
                        <div class="d-flex align-items-center justify-content-between mb-4">
                            <h6 class="fw-bold text-uppercase text-navy-dark mb-0" style="letter-spacing: 0.8px;">Misi Sekolah</h6>
                            <span class="small text-muted"><?= count($misi) ?> Pilar Utama</span>
                        </div>
                        <div class="d-flex flex-column gap-3 small text-secondary">
                            <?php foreach ($misi as $i => $butir): ?>
                            <div class="misi-item reveal-bounce delay-<?= min($i + 1, 6) ?>">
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
    <section id="struktur-organisasi" class="py-5 bg-white">
        <div class="container py-2">
            <div class="text-center mb-4 reveal-bounce">
                <span class="section-pill mb-2"><i class="bi bi-diagram-3"></i> Tata Kelola</span>
                <h2 class="fw-bold text-navy-dark mb-1">Struktur Organisasi</h2>
                <p class="text-muted small mb-0">Susunan jabatan dan hubungan kerja di SD Negeri 18 Pandan.</p>
            </div>

            <?php if ($akar): ?>
                <div class="org-public-wrap reveal-bounce delay-1">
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
                </div>
            <?php else: ?>
                <div class="org-placeholder reveal-bounce delay-1">
                    <h6 class="fw-bold text-navy mb-2">Bagan resmi belum tersedia</h6>
                    <p class="text-muted small mb-0">Data struktur organisasi sedang disiapkan oleh sekolah.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 7. Kenali Sekolah Lebih Dekat -->
    <section class="py-5" style="background-color: #eef4fb;">
        <div class="container py-2">
            <h3 class="fw-bold text-navy-dark mb-4 reveal-bounce">Kenali Sekolah Lebih Dekat</h3>
            <div class="row g-4">
                <div class="col-md-6 reveal-bounce delay-1">
                    <div class="explore-card">
                        <div class="explore-icon"><i class="bi bi-people-fill"></i></div>
                        <h6 class="fw-bold text-navy-dark mb-1">Guru &amp; Tenaga Kependidikan</h6>
                        <p class="text-muted small mb-3">Informasi profil pendidik dan tenaga kependidikan SD Negeri 18 Pandan.</p>
                        <a href="guru.html" class="text-danger fw-bold small text-decoration-none">Lihat guru &amp; tendik &rarr;</a>
                    </div>
                </div>
                <div class="col-md-6 reveal-bounce delay-2">
                    <div class="explore-card">
                        <div class="explore-icon"><i class="bi bi-building-check"></i></div>
                        <h6 class="fw-bold text-navy-dark mb-1">Fasilitas Sekolah</h6>
                        <p class="text-muted small mb-3">Informasi sarana dan prasarana pendukung kegiatan belajar mengajar.</p>
                        <a href="fasilitas.html" class="text-danger fw-bold small text-decoration-none">Lihat fasilitas &rarr;</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 8. Footer -->
    <footer class="bg-navy text-white pt-4 pb-3">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center flex-wrap border-bottom border-white border-opacity-25 pb-3 mb-3">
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
    <script>
        // Animasi Bouncing saat Scroll
        document.addEventListener('DOMContentLoaded', function () {
            const revealElements = document.querySelectorAll('.reveal-bounce');

            if (!('IntersectionObserver' in window)) {
                revealElements.forEach(el => el.classList.add('is-visible'));
                return;
            }

            const observer = new IntersectionObserver((entries, obs) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        obs.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.12,
                rootMargin: '0px 0px -30px 0px'
            });

            revealElements.forEach(el => observer.observe(el));
        });
    </script>
</body>
</html>