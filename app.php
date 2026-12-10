<?php
declare(strict_types=1);

if (!defined('RA_APP_BOOTSTRAPPED')) define('RA_APP_BOOTSTRAPPED', true);
date_default_timezone_set('Asia/Jakarta');

const STORAGE_DIR = __DIR__ . '/storage';
const SITE_FILE = STORAGE_DIR . '/site-data.php';
const ADMIN_FILE = STORAGE_DIR . '/admin-data.php';
const UPLOAD_DIR = __DIR__ . '/uploads';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function site_data(): array {
    if (!is_file(SITE_FILE)) {
        return ['settings' => [], 'programs' => [], 'teachers' => [], 'news' => [], 'gallery' => []];
    }
    $decoded = include SITE_FILE;
    return is_array($decoded) ? $decoded : ['settings' => [], 'programs' => [], 'teachers' => [], 'news' => [], 'gallery' => []];
}

function save_site_data(array $data): bool {
    if (!is_dir(STORAGE_DIR) && !mkdir(STORAGE_DIR, 0755, true)) return false;
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;
    $php = "<?php\nif (!defined('RA_APP_BOOTSTRAPPED')) { http_response_code(404); exit; }\nreturn json_decode(" . var_export($json, true) . ", true);\n";
    $tmp = SITE_FILE . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false) return false;
    return rename($tmp, SITE_FILE);
}

function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function verify_csrf(): void {
    $sent = (string)($_POST['_csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Permintaan kedaluwarsa. Silakan kembali dan muat ulang halaman.');
    }
}

function is_admin(): bool {
    return !empty($_SESSION['ra_admin']);
}

function require_admin(): void {
    if (!is_admin()) {
        header('Location: admin.php');
        exit;
    }
}

function flash(string $message, string $type = 'success'): void {
    $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array {
    $item = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($item) ? $item : null;
}

function new_id(): string {
    return bin2hex(random_bytes(6));
}

function upload_image(string $field): ?string {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) throw new RuntimeException('Unggahan gagal. Coba pilih gambar lain.');
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Ukuran gambar maksimal 5 MB.');
    $tmp = (string)($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmp)) throw new RuntimeException('File unggahan tidak valid.');
    $info = @getimagesize($tmp);
    if ($info === false) throw new RuntimeException('File harus berupa gambar.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Format yang didukung: JPG, PNG, atau WEBP.');
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) throw new RuntimeException('Folder unggahan tidak dapat dibuat.');
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($tmp, UPLOAD_DIR . '/' . $filename)) throw new RuntimeException('Gambar tidak berhasil disimpan.');
    return 'uploads/' . $filename;
}

function delete_image(?string $path): void {
    if (!$path || !str_starts_with($path, 'uploads/')) return;
    $full = __DIR__ . '/' . $path;
    if (is_file($full)) @unlink($full);
}

function clean_text(string $value, int $max = 5000): string {
    $value = trim($value);
    if (function_exists('mb_substr')) return mb_substr($value, 0, $max);
    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    return $characters === false ? substr($value, 0, $max) : implode('', array_slice($characters, 0, $max));
}

function wa_link(string $number): string {
    $digits = preg_replace('/[^0-9]/', '', $number) ?? '';
    if (str_starts_with($digits, '0')) $digits = '62' . substr($digits, 1);
    return $digits ? 'https://wa.me/' . $digits : '#kontak';
}
