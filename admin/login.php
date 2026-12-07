<?php
/**
 * admin/login.php
 * Login admin memakai password_verify() + prepared statement.
 */
require_once __DIR__ . '/../config/koneksi.php';

// Kalau sudah login, langsung ke dashboard
if (sudah_login()) {
    redirect(BASE_URL . '/admin/index.php');
}

$error      = '';
$info       = isset($_GET['logout']) ? 'Anda telah berhasil keluar.' : '';
$maks_gagal = 5;     // batas percobaan gagal
$waktu_kunci = 300;  // kunci 5 menit

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kunci_sampai = $_SESSION['kunci_sampai'] ?? 0;

    if ($kunci_sampai > time()) {
        $sisa  = (int)ceil(($kunci_sampai - time()) / 60);
        $error = "Terlalu banyak percobaan gagal. Coba lagi dalam {$sisa} menit.";

    } elseif (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';

    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id_admin, nama_admin, username, password
                 FROM admin WHERE username = ? LIMIT 1'
            );
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            // Hash cadangan agar waktu proses sama walau username tidak ada
            $hash = $admin['password']
                ?? '$2y$10$abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0';

            if ($admin && password_verify($password, $hash)) {
                // Login berhasil
                session_regenerate_id(true);
                unset($_SESSION['gagal_login'], $_SESSION['kunci_sampai']);
                $_SESSION['id_admin']   = (int)$admin['id_admin'];
                $_SESSION['nama_admin'] = $admin['nama_admin'];
                $_SESSION['username']   = $admin['username'];
                redirect(BASE_URL . '/admin/index.php');
            }

            // Login gagal (pesan sengaja umum)
            $_SESSION['gagal_login'] = ($_SESSION['gagal_login'] ?? 0) + 1;
            if ($_SESSION['gagal_login'] >= $maks_gagal) {
                $_SESSION['kunci_sampai'] = time() + $waktu_kunci;
                $_SESSION['gagal_login']  = 0;
                $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam 5 menit.';
            } else {
                $error = 'Username atau password salah.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin - SD Negeri 18 Pandan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --navy: #0b4a8f; --merah: #dc2626; }
        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0b4a8f 0%, #082f5c 100%);
            padding: 1rem;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            border: 0;
            border-radius: 16px;
            border-top: 5px solid var(--merah);
            box-shadow: 0 15px 40px rgba(0, 0, 0, .25);
        }
        .text-navy { color: var(--navy); }
        .btn-navy {
            background: var(--navy);
            border-color: var(--navy);
            color: #fff;
            font-weight: 600;
        }
        .btn-navy:hover { background: #083a70; border-color: #083a70; color: #fff; }
        .form-control:focus {
            border-color: var(--navy);
            box-shadow: 0 0 0 .2rem rgba(11, 74, 143, .2);
        }
    </style>
</head>
<body>
    <div class="card login-card">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <h4 class="fw-bold text-navy mb-1">Login Admin</h4>
                <p class="text-muted small mb-0">Website Profil SD Negeri 18 Pandan</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($info): ?>
                <div class="alert alert-success py-2 small" role="alert"><?= e($info) ?></div>
            <?php endif; ?>

            <form method="post" action="" autocomplete="off">
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label for="username" class="form-label small fw-medium">Username</label>
                    <input type="text" class="form-control" id="username" name="username"
                           value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-medium">Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" required>
                        <button class="btn btn-outline-secondary" type="button" id="toggle-pw">Lihat</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-navy w-100 py-2">Masuk</button>
            </form>

            <div class="text-center mt-4">
                <a href="<?= BASE_URL ?>/index.html" class="small text-decoration-none text-muted">&larr; Kembali ke website</a>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('toggle-pw').addEventListener('click', function () {
            var input = document.getElementById('password');
            var tampil = input.type === 'password';
            input.type = tampil ? 'text' : 'password';
            this.textContent = tampil ? 'Sembunyi' : 'Lihat';
        });
    </script>
</body>
</html>