<?php
/**
 * detail-berita-data.php - Endpoint JSON untuk satu berita (berdasarkan slug).
 * Hanya mengirim berita berstatus terbit yang tanggal publikasinya sudah lewat.
 */
require_once __DIR__ . '/config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

function detail_berita_data_url($f)
{
    $f = trim((string)$f);
    if ($f === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $f)) {
        return $f;
    }
    if (strpos($f, 'assets/') === 0) {
        return BASE_URL . '/' . $f;
    }
    if ($f[0] === '/') {
        return $f;
    }
    return UPLOAD_URL . $f;
}

/* Ubah isi berita menjadi teks biasa, dipecah per paragraf */
function detail_berita_data_paragraf($isi)
{
    $isi = preg_replace('#<\s*br\s*/?>#i', "\n", (string)$isi);
    $isi = preg_replace('#</\s*(p|div|li|h[1-6])\s*>#i', "\n\n", $isi);
    $isi = html_entity_decode(strip_tags($isi), ENT_QUOTES, 'UTF-8');
    $isi = str_replace(["\r\n", "\r"], "\n", $isi);
    $hasil = [];
    foreach (preg_split('/\n\s*\n|\n/', $isi) as $baris) {
        $baris = trim(preg_replace('/[ \t]+/', ' ', $baris));
        if ($baris !== '') {
            $hasil[] = $baris;
        }
    }
    return $hasil;
}

$slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
if ($slug === '' || strlen($slug) > 200 || !preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
    http_response_code(404);
    echo json_encode(['error' => 'Berita tidak ditemukan.']);
    exit;
}

try {
    $st = $pdo->prepare(
        'SELECT b.judul, b.slug, b.ringkasan, b.isi_berita, b.gambar_utama,
                b.tanggal_publikasi,
                k.nama_kategori
         FROM berita b
         LEFT JOIN kategori_berita k ON k.id_kategori = b.id_kategori
         WHERE b.slug = :slug
           AND b.status = :status
           AND (b.tanggal_publikasi IS NULL OR b.tanggal_publikasi <= :sekarang)
         LIMIT 1'
    );
    $st->execute([
        ':slug'     => $slug,
        ':status'   => 'terbit',
        ':sekarang' => date('Y-m-d H:i:s'),
    ]);
    $b = $st->fetch();

    if (!$b) {
        http_response_code(404);
        echo json_encode(['error' => 'Berita tidak ditemukan.']);
        exit;
    }

    echo json_encode([
        'berita' => [
            'judul'     => $b['judul'],
            'slug'      => $b['slug'],
            'ringkasan' => trim((string)$b['ringkasan']),
            'isi'       => detail_berita_data_paragraf($b['isi_berita']),
            'gambar'    => detail_berita_data_url($b['gambar_utama']),
            'tanggal'   => $b['tanggal_publikasi'],
            'kategori'  => $b['nama_kategori'] ?? '',
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('detail-berita-data.php gagal: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Data tidak bisa dimuat.']);
}