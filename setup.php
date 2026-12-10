<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

if (is_file(ADMIN_FILE)) {
    header('Location: admin.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9._-]{4,32}$/', $username)) $error = 'Username harus 4–32 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    elseif (strlen($password) < 10) $error = 'Kata sandi minimal 10 karakter.';
    elseif ($password !== $confirm) $error = 'Konfirmasi kata sandi belum sama.';
    else {
        $record = ['username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)];
        $adminPhp = "<?php\nif (!defined('RA_APP_BOOTSTRAPPED')) { http_response_code(404); exit; }\nreturn " . var_export($record, true) . ";\n";
        if (file_put_contents(ADMIN_FILE, $adminPhp, LOCK_EX) === false) $error = 'Tidak dapat menyimpan akun admin. Periksa izin folder storage.';
        else {
            @chmod(ADMIN_FILE, 0600);
            session_regenerate_id(true);
            $_SESSION['ra_admin'] = $username;
            header('Location: admin.php');
            exit;
        }
    }
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Pengaturan Awal Admin · Website RA</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="admin-body"><main class="setup-wrap"><a class="brand brand-dark" href="index.php"><span class="brand-mark">✿</span><span>Website RA<small>Pengaturan awal</small></span></a><section class="admin-card setup-card"><span class="eyebrow">LANGKAH PERTAMA</span><h1>Buat akun pengelola</h1><p class="muted">Akun ini digunakan untuk mengubah profil, program, guru, berita, dan galeri RA.</p><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?><form method="post" class="form-stack"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><label>Username<input name="username" minlength="4" maxlength="32" required autocomplete="username" placeholder="contoh: adminra"></label><label>Kata sandi<input type="password" name="password" minlength="10" required autocomplete="new-password" placeholder="Minimal 10 karakter"></label><label>Ulangi kata sandi<input type="password" name="confirm" minlength="10" required autocomplete="new-password"></label><button class="btn btn-primary btn-full" type="submit">Buat akun dan masuk</button></form><p class="tiny-note">Setelah akun dibuat, halaman pengaturan awal ini otomatis tidak dapat digunakan lagi.</p></section></main></body></html>
