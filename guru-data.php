<?php
/**
 * guru-data.php (letakkan di folder utama web-sdn18pandan, sejajar guru.html)
 * Mengirim data guru yang berstatus aktif dalam format JSON,
 * untuk dipakai halaman publik guru.html.
 */
require_once __DIR__ . '/config/koneksi.php';

header('Content-Type: application/json; charset=utf-8');

/** Ubah 2015-12-28 menjadi 28-12-2015. Kosong menjadi null. */
function guru_data_tanggal(?string $t): ?string
{
    if (empty($t) || $t === '0000-00-00') {
        return null;
    }
    $ts = strtotime($t);
    return $ts === false ? null : date('d-m-Y', $ts);
}

/** URL foto: boleh nama file di folder unggahan atau alamat penuh. */
function guru_data_foto_url(?string $f): string
{
    $f = trim((string)$f);
    if ($f === '') return '';
    if (preg_match('#^https?://#i', $f)) return $f;
    if (strpos($f, 'assets/') === 0) return BASE_URL . '/' . $f;
    if ($f[0] === '/') return $f;
    return UPLOAD_URL . $f;
}

try {
    $st = $pdo->prepare(
        "SELECT id_guru, nama_guru, kategori, jenis_kelamin, pangkat_golongan,
                tempat_lahir, tanggal_lahir, jabatan, tmt, pendidikan,
                ijazah_tahun, foto, keterangan
         FROM guru
         WHERE status_aktif = 1
         ORDER BY (jabatan = 'Kepala Sekolah') DESC, id_guru ASC"
    );
    $st->execute();

    $hasil = [];
    foreach ($st->fetchAll() as $g) {
        $tglLahir = guru_data_tanggal($g['tanggal_lahir']);
        $tempatTgl = trim(implode(', ', array_filter([$g['tempat_lahir'], $tglLahir])));

        $hasil[] = [
            'id'                => (int)$g['id_guru'],
            'nama'              => $g['nama_guru'],
            'kategori'          => $g['kategori'],
            'jenis_kelamin'     => $g['jenis_kelamin'],
            'pangkat_golongan'  => $g['pangkat_golongan'],
            'tempat_tanggal_lahir' => $tempatTgl !== '' ? $tempatTgl : null,
            'ijazah_tahun'      => $g['ijazah_tahun'],
            'jabatan'           => $g['jabatan'],
            'tmt'               => guru_data_tanggal($g['tmt']),
            'pendidikan'        => $g['pendidikan'],
            'foto'              => guru_data_foto_url($g['foto']),
            'keterangan'        => $g['keterangan'],
        ];
    }

    echo json_encode(['data' => $hasil], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('guru-data gagal: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Data guru tidak bisa diambil.']);
}