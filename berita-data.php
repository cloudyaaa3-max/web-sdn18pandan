<?php
/**
 * berita-data.php - Endpoint JSON untuk halaman publik Berita & Pengumuman.
 * Hanya mengirim berita berstatus terbit dan pengumuman terbit yang sedang berlaku.
 */
require_once __DIR__ . '/config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

/* Ubah nama file dari database menjadi alamat yang bisa dibuka di browser */
function berita_data_url($f)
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

/* Ringkas teks: buang tag HTML, rapikan spasi, potong bila terlalu panjang */
function berita_data_ringkas($teks, $maks)
{
    $teks = html_entity_decode(strip_tags((string)$teks), ENT_QUOTES, 'UTF-8');
    $teks = trim(preg_replace('/\s+/', ' ', $teks));
    if (mb_strlen($teks) > $maks) {
        $teks = mb_substr($teks, 0, $maks - 1) . '…';
    }
    return $teks;
}

try {
    $sekarang = date('Y-m-d H:i:s');
    $hariIni  = date('Y-m-d');

    /* Kategori */
    $kategori = [];
    $rows = $pdo->query(
        'SELECT nama_kategori, slug FROM kategori_berita ORDER BY nama_kategori ASC'
    )->fetchAll();
    foreach ($rows as $r) {
        $kategori[] = ['nama' => $r['nama_kategori'], 'slug' => $r['slug']];
    }

    /* Berita terbit */
    $st = $pdo->prepare(
        'SELECT b.id_berita, b.judul, b.slug, b.ringkasan, b.isi_berita,
                b.gambar_utama, b.tanggal_publikasi,
                k.nama_kategori, k.slug AS slug_kategori
         FROM berita b
         LEFT JOIN kategori_berita k ON k.id_kategori = b.id_kategori
         WHERE b.status = :status
           AND (b.tanggal_publikasi IS NULL OR b.tanggal_publikasi <= :sekarang)
         ORDER BY b.tanggal_publikasi DESC, b.id_berita DESC'
    );
    $st->execute([':status' => 'terbit', ':sekarang' => $sekarang]);

    $berita = [];
    foreach ($st->fetchAll() as $b) {
        $ringkas = trim((string)$b['ringkasan']) !== ''
            ? berita_data_ringkas($b['ringkasan'], 220)
            : berita_data_ringkas($b['isi_berita'], 220);
        $berita[] = [
            'id'            => (int)$b['id_berita'],
            'judul'         => $b['judul'],
            'slug'          => $b['slug'],
            'ringkasan'     => $ringkas,
            'gambar'        => berita_data_url($b['gambar_utama']),
            'tanggal'       => $b['tanggal_publikasi'],
            'kategori'      => $b['nama_kategori'] ?? '',
            'slug_kategori' => $b['slug_kategori'] ?? '',
        ];
    }

    /* Pengumuman terbit yang sedang berlaku */
    $st = $pdo->prepare(
        'SELECT id_pengumuman, judul, isi_pengumuman, tanggal_dibuat,
                tanggal_mulai, tanggal_selesai, lampiran
         FROM pengumuman
         WHERE status = :status
           AND (tanggal_mulai IS NULL OR tanggal_mulai <= :hari1)
           AND (tanggal_selesai IS NULL OR tanggal_selesai >= :hari2)
         ORDER BY tanggal_dibuat DESC, id_pengumuman DESC'
    );
    $st->execute([':status' => 'terbit', ':hari1' => $hariIni, ':hari2' => $hariIni]);

    $pengumuman = [];
    foreach ($st->fetchAll() as $p) {
        $pengumuman[] = [
            'id'      => (int)$p['id_pengumuman'],
            'judul'   => $p['judul'],
            'isi'     => berita_data_ringkas($p['isi_pengumuman'], 300),
            'tanggal' => $p['tanggal_dibuat'],
            'mulai'   => $p['tanggal_mulai'],
            'selesai' => $p['tanggal_selesai'],
            'lampiran' => berita_data_url($p['lampiran']),
        ];
    }

    echo json_encode(
        ['berita' => $berita, 'pengumuman' => $pengumuman, 'kategori' => $kategori],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $e) {
    error_log('berita-data.php gagal: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Data tidak bisa dimuat.']);
}