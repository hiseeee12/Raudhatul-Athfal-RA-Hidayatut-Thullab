<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

if (!is_file(ADMIN_FILE)) {
    header('Location: setup.php');
    exit;
}
$data = site_data();
$settings = $data['settings'] ?? [];
$tab = (string)($_GET['tab'] ?? 'overview');
$allowedTabs = ['overview', 'profile', 'programs', 'teachers', 'news', 'gallery'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'overview';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'login') {
        verify_csrf();
        $admin = include ADMIN_FILE;
        if (!is_array($admin)) $admin = [];
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $blockedUntil = (int)($_SESSION['login_blocked_until'] ?? 0);
        if ($blockedUntil > time()) {
            $error = 'Terlalu banyak percobaan masuk. Coba lagi beberapa menit kemudian.';
        } elseif (hash_equals((string)($admin['username'] ?? ''), $username) && password_verify($password, (string)($admin['password_hash'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['ra_admin'] = $username;
            unset($_SESSION['login_failures'], $_SESSION['login_blocked_until']);
            flash('Berhasil masuk. Selamat mengelola website RA.');
            header('Location: admin.php'); exit;
        } else {
            $_SESSION['login_failures'] = (int)($_SESSION['login_failures'] ?? 0) + 1;
            if ($_SESSION['login_failures'] >= 6) {
                $_SESSION['login_blocked_until'] = time() + 300;
                $_SESSION['login_failures'] = 0;
            }
            $error = 'Username atau kata sandi tidak sesuai.';
        }
    } elseif ($action === 'logout') {
        verify_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        header('Location: admin.php'); exit;
    } else {
        require_admin();
        verify_csrf();
        try {
            switch ($action) {
                case 'change_password':
                    $admin = include ADMIN_FILE;
                    $current = (string)($_POST['current_password'] ?? '');
                    $newPassword = (string)($_POST['new_password'] ?? '');
                    $confirmPassword = (string)($_POST['confirm_password'] ?? '');
                    if (!is_array($admin) || !password_verify($current, (string)($admin['password_hash'] ?? ''))) throw new RuntimeException('Kata sandi saat ini tidak sesuai.');
                    if (strlen($newPassword) < 10) throw new RuntimeException('Kata sandi baru minimal 10 karakter.');
                    if ($newPassword !== $confirmPassword) throw new RuntimeException('Konfirmasi kata sandi baru belum sama.');
                    $admin['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
                    $adminPhp = "<?php\nif (!defined('RA_APP_BOOTSTRAPPED')) { http_response_code(404); exit; }\nreturn " . var_export($admin, true) . ";\n";
                    $adminTmp = ADMIN_FILE . '.tmp';
                    if (file_put_contents($adminTmp, $adminPhp, LOCK_EX) === false || !rename($adminTmp, ADMIN_FILE)) throw new RuntimeException('Kata sandi baru tidak dapat disimpan.');
                    @chmod(ADMIN_FILE, 0600);
                    flash('Kata sandi admin berhasil diperbarui.');
                    break;
                case 'save_profile':
                    $keys = ['name','tagline','hero_title','hero_text','about','vision','address','phone','whatsapp','email','ppdb_text','facebook','instagram','maps_url'];
                    foreach ($keys as $key) $data['settings'][$key] = clean_text((string)($_POST[$key] ?? ''), $key === 'about' || $key === 'hero_text' || $key === 'ppdb_text' ? 3000 : 500);
                    $missions = preg_split('/\r\n|\r|\n/', (string)($_POST['mission'] ?? '')) ?: [];
                    $data['settings']['mission'] = implode("\n", array_filter(array_map(fn($v) => clean_text($v, 300), $missions), fn($v) => $v !== ''));
                    $newLogo = upload_image('logo_image');
                    $oldLogo = (string)($data['settings']['logo'] ?? '');
                    if ($newLogo) $data['settings']['logo'] = $newLogo;
                    if (!empty($_POST['clear_maps'])) $data['settings']['maps_url'] = '';
                    if (save_site_data($data)) {
                        if ($newLogo && $oldLogo) delete_image($oldLogo);
                        flash('Profil dan informasi kontak berhasil diperbarui.');
                    } else {
                        if ($newLogo) delete_image($newLogo);
                        throw new RuntimeException('Perubahan tidak dapat disimpan.');
                    }
                    break;
                case 'save_program':
                    $id = clean_text((string)($_POST['id'] ?? ''), 40);
                    $item = ['id' => $id ?: new_id(), 'title' => clean_text((string)($_POST['title'] ?? ''), 100), 'description' => clean_text((string)($_POST['description'] ?? ''), 500), 'icon' => clean_text((string)($_POST['icon'] ?? '✦'), 8) ?: '✦'];
                    if ($item['title'] === '') throw new RuntimeException('Nama program wajib diisi.');
                    $found = false;
                    foreach ($data['programs'] as $i => $old) if (($old['id'] ?? '') === $id && $id !== '') { $data['programs'][$i] = $item; $found = true; break; }
                    if (!$found) $data['programs'][] = $item;
                    if (!save_site_data($data)) throw new RuntimeException('Program tidak dapat disimpan.');
                    flash($found ? 'Program berhasil diperbarui.' : 'Program berhasil ditambahkan.');
                    break;
                case 'delete_program':
                    $id = (string)($_POST['id'] ?? '');
                    $data['programs'] = array_values(array_filter($data['programs'], fn($x) => ($x['id'] ?? '') !== $id));
                    if (!save_site_data($data)) throw new RuntimeException('Program tidak dapat dihapus.');
                    flash('Program berhasil dihapus.');
                    break;
                case 'save_teacher':
                    $id = clean_text((string)($_POST['id'] ?? ''), 40);
                    $existing = null;
                    foreach ($data['teachers'] as $old) if (($old['id'] ?? '') === $id) $existing = $old;
                    $image = upload_image('image');
                    $item = ['id' => $id ?: new_id(), 'name' => clean_text((string)($_POST['name'] ?? ''), 100), 'role' => clean_text((string)($_POST['role'] ?? ''), 100), 'bio' => clean_text((string)($_POST['bio'] ?? ''), 500), 'image' => $image ?: ($existing['image'] ?? '')];
                    if ($item['name'] === '') { if ($image) delete_image($image); throw new RuntimeException('Nama guru wajib diisi.'); }
                    $found = false;
                    foreach ($data['teachers'] as $i => $old) if (($old['id'] ?? '') === $id && $id !== '') { $data['teachers'][$i] = $item; $found = true; break; }
                    if (!$found) $data['teachers'][] = $item;
                    if (!save_site_data($data)) throw new RuntimeException('Data guru tidak dapat disimpan.');
                    if ($image && !empty($existing['image'])) delete_image($existing['image']);
                    flash($found ? 'Data guru berhasil diperbarui.' : 'Data guru berhasil ditambahkan.');
                    break;
                case 'delete_teacher':
                    $id = (string)($_POST['id'] ?? '');
                    foreach ($data['teachers'] as $old) if (($old['id'] ?? '') === $id) delete_image($old['image'] ?? '');
                    $data['teachers'] = array_values(array_filter($data['teachers'], fn($x) => ($x['id'] ?? '') !== $id));
                    if (!save_site_data($data)) throw new RuntimeException('Data guru tidak dapat dihapus.');
                    flash('Data guru berhasil dihapus.');
                    break;
                case 'save_news':
                    $id = clean_text((string)($_POST['id'] ?? ''), 40);
                    $existing = null;
                    foreach ($data['news'] as $old) if (($old['id'] ?? '') === $id) $existing = $old;
                    $image = upload_image('image');
                    $item = ['id' => $id ?: new_id(), 'title' => clean_text((string)($_POST['title'] ?? ''), 150), 'date' => clean_text((string)($_POST['date'] ?? date('Y-m-d')), 20), 'excerpt' => clean_text((string)($_POST['excerpt'] ?? ''), 300), 'body' => clean_text((string)($_POST['body'] ?? ''), 5000), 'image' => $image ?: ($existing['image'] ?? '')];
                    if ($item['title'] === '') { if ($image) delete_image($image); throw new RuntimeException('Judul berita wajib diisi.'); }
                    $found = false;
                    foreach ($data['news'] as $i => $old) if (($old['id'] ?? '') === $id && $id !== '') { $data['news'][$i] = $item; $found = true; break; }
                    if (!$found) $data['news'][] = $item;
                    if (!save_site_data($data)) throw new RuntimeException('Berita tidak dapat disimpan.');
                    if ($image && !empty($existing['image'])) delete_image($existing['image']);
                    flash($found ? 'Berita berhasil diperbarui.' : 'Berita berhasil ditambahkan.');
                    break;
                case 'delete_news':
                    $id = (string)($_POST['id'] ?? '');
                    foreach ($data['news'] as $old) if (($old['id'] ?? '') === $id) delete_image($old['image'] ?? '');
                    $data['news'] = array_values(array_filter($data['news'], fn($x) => ($x['id'] ?? '') !== $id));
                    if (!save_site_data($data)) throw new RuntimeException('Berita tidak dapat dihapus.');
                    flash('Berita berhasil dihapus.');
                    break;
                case 'add_gallery':
                    $image = upload_image('image');
                    if (!$image) throw new RuntimeException('Pilih gambar terlebih dahulu.');
                    $data['gallery'][] = ['id' => new_id(), 'image' => $image, 'caption' => clean_text((string)($_POST['caption'] ?? ''), 150)];
                    if (!save_site_data($data)) { delete_image($image); throw new RuntimeException('Foto tidak dapat disimpan.'); }
                    flash('Foto berhasil ditambahkan ke galeri.');
                    break;
                case 'delete_gallery':
                    $id = (string)($_POST['id'] ?? '');
                    foreach ($data['gallery'] as $old) if (($old['id'] ?? '') === $id) delete_image($old['image'] ?? '');
                    $data['gallery'] = array_values(array_filter($data['gallery'], fn($x) => ($x['id'] ?? '') !== $id));
                    if (!save_site_data($data)) throw new RuntimeException('Foto tidak dapat dihapus.');
                    flash('Foto berhasil dihapus.');
                    break;
                default: throw new RuntimeException('Aksi tidak dikenali.');
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
        $data = site_data();
        $settings = $data['settings'] ?? [];
        $tab = (string)($_GET['tab'] ?? 'overview');
        if (!in_array($tab, $allowedTabs, true)) $tab = 'overview';
    }
}

$flash = take_flash();
if (!is_admin()):
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Masuk Admin · Website RA</title><link rel="stylesheet" href="assets/style.css"></head><body class="admin-body"><main class="setup-wrap"><a class="brand brand-dark" href="index.php"><span class="brand-mark">✿</span><span>Website RA<small>Panel pengelola</small></span></a><section class="admin-card setup-card"><span class="eyebrow">AREA PENGELOLA</span><h1>Selamat datang kembali</h1><p class="muted">Masuk untuk memperbarui informasi website RA.</p><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?><?php if ($flash): ?><div class="alert <?=e($flash['type'])?>"><?=e($flash['message'])?></div><?php endif; ?><form method="post" class="form-stack"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="login"><label>Username<input name="username" required autocomplete="username"></label><label>Kata sandi<input type="password" name="password" required autocomplete="current-password"></label><button class="btn btn-primary btn-full" type="submit">Masuk ke dashboard</button></form><a class="back-link" href="index.php">← Kembali ke website</a></section></main></body></html>
<?php exit; endif;
$editId = (string)($_GET['edit'] ?? '');
$editItem = null;
if ($editId !== '') {
    $collection = $tab === 'programs' ? 'programs' : ($tab === 'teachers' ? 'teachers' : ($tab === 'news' ? 'news' : ''));
    if ($collection) foreach (($data[$collection] ?? []) as $item) if (($item['id'] ?? '') === $editId) $editItem = $item;
}
$nav = ['overview'=>'Ringkasan','profile'=>'Profil & kontak','programs'=>'Program','teachers'=>'Guru','news'=>'Berita','gallery'=>'Galeri'];
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Dashboard Admin · <?=e($settings['name'] ?? 'Website RA')?></title><link rel="stylesheet" href="assets/style.css"></head><body class="admin-layout">
<aside class="admin-sidebar"><a class="brand brand-light" href="index.php"><span class="brand-mark">✿</span><span>Website RA<small>Panel pengelola</small></span></a><div class="sidebar-label">MENU UTAMA</div><nav class="side-nav"><?php foreach ($nav as $key=>$label): ?><a class="<?= $tab===$key?'active':'' ?>" href="admin.php?tab=<?=e($key)?>"><span class="nav-dot"></span><?=e($label)?></a><?php endforeach; ?></nav><div class="sidebar-bottom"><a href="index.php" target="_blank" rel="noopener">↗ Lihat website</a><form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="logout"><button type="submit" class="logout-btn">Keluar akun</button></form></div></aside>
<main class="admin-main"><header class="admin-topbar"><div><span class="eyebrow">PENGELOLAAN WEBSITE</span><h1><?=e($nav[$tab])?></h1></div><div class="admin-user"><span class="avatar-small">✿</span><span><?=e($_SESSION['ra_admin'])?></span></div></header><div class="admin-content">
<?php if ($flash): ?><div class="alert <?=e($flash['type'])?>"><?=e($flash['message'])?></div><?php endif; ?><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?>
<?php if ($tab==='overview'): ?>
<div class="welcome-panel"><div><span class="eyebrow">DASHBOARD</span><h2>Halo, <?=e($_SESSION['ra_admin'])?> 👋</h2><p>Kelola informasi RA dari satu tempat. Perubahan yang disimpan akan tampil pada website publik.</p><a class="btn btn-light" href="index.php" target="_blank" rel="noopener">Buka website <span>↗</span></a></div><div class="welcome-flower">✿</div></div>
<div class="stat-grid"><a href="admin.php?tab=programs" class="stat-card"><span>PROGRAM</span><strong><?=count($data['programs'] ?? [])?></strong><small>Item program pembelajaran</small></a><a href="admin.php?tab=teachers" class="stat-card"><span>TENAGA PENDIDIK</span><strong><?=count($data['teachers'] ?? [])?></strong><small>Profil guru dan staf</small></a><a href="admin.php?tab=news" class="stat-card"><span>BERITA</span><strong><?=count($data['news'] ?? [])?></strong><small>Informasi dan kegiatan</small></a><a href="admin.php?tab=gallery" class="stat-card"><span>GALERI</span><strong><?=count($data['gallery'] ?? [])?></strong><small>Foto dokumentasi</small></a></div>
<div class="admin-panel"><div class="panel-heading"><div><h3>Mulai dari sini</h3><p>Lengkapi data dasar sebelum membagikan tautan website.</p></div></div><div class="todo-list"><a href="admin.php?tab=profile"><span>01</span><div><b>Perbarui identitas dan kontak RA</b><small>Nama lembaga, deskripsi, alamat, dan WhatsApp</small></div><i>→</i></a><a href="admin.php?tab=teachers"><span>02</span><div><b>Tambahkan profil guru</b><small>Perkenalkan tenaga pendidik kepada pengunjung</small></div><i>→</i></a><a href="admin.php?tab=gallery"><span>03</span><div><b>Unggah foto kegiatan</b><small>Gunakan foto asli lingkungan dan kegiatan RA</small></div><i>→</i></a></div></div>
<?php elseif ($tab==='profile'): ?>
<div class="admin-panel"><div class="panel-heading"><div><h3>Informasi utama website</h3><p>Gunakan informasi yang benar dan sudah disetujui pihak RA.</p></div></div><form method="post" enctype="multipart/form-data" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_profile"><label>Nama RA<input name="name" required value="<?=e($settings['name'] ?? '')?>"></label><label>Logo RA <small class="field-help">Opsional · JPG, PNG, atau WEBP · maks. 5 MB</small><input type="file" name="logo_image" accept="image/jpeg,image/png,image/webp"><?php if(!empty($settings['logo'])): ?><img class="edit-preview" src="<?=e($settings['logo'])?>" alt="Logo saat ini"><?php endif; ?></label><label>Tagline singkat<input name="tagline" value="<?=e($settings['tagline'] ?? '')?>"></label><label class="span-2">Judul utama beranda<input name="hero_title" value="<?=e($settings['hero_title'] ?? '')?>"></label><label class="span-2">Deskripsi singkat beranda<textarea name="hero_text" rows="3"><?=e($settings['hero_text'] ?? '')?></textarea></label><label class="span-2">Profil / tentang RA<textarea name="about" rows="5"><?=e($settings['about'] ?? '')?></textarea></label><label>Visi<textarea name="vision" rows="3"><?=e($settings['vision'] ?? '')?></textarea></label><label>Misi <small class="field-help">Satu poin per baris.</small><textarea name="mission" rows="5"><?=e($settings['mission'] ?? '')?></textarea></label><div class="span-2 form-divider"><b>Kontak dan pendaftaran</b></div><label>Alamat lengkap<textarea name="address" rows="3"><?=e($settings['address'] ?? '')?></textarea></label><label>Informasi PPDB<textarea name="ppdb_text" rows="3"><?=e($settings['ppdb_text'] ?? '')?></textarea></label><label>Nomor telepon<input name="phone" value="<?=e($settings['phone'] ?? '')?>" placeholder="(opsional)"></label><label>WhatsApp<input name="whatsapp" value="<?=e($settings['whatsapp'] ?? '')?>" placeholder="Contoh: 62812xxxxxxxx"></label><label>Email<input type="email" name="email" value="<?=e($settings['email'] ?? '')?>"></label><label>Link Google Maps<input type="url" name="maps_url" value="<?=e($settings['maps_url'] ?? '')?>" placeholder="https://maps.app.goo.gl/..."></label><label>Instagram<input name="instagram" value="<?=e($settings['instagram'] ?? '')?>" placeholder="https://instagram.com/..."></label><label>Facebook<input name="facebook" value="<?=e($settings['facebook'] ?? '')?>" placeholder="https://facebook.com/..."></label><div class="span-2"><button class="btn btn-primary" type="submit">Simpan perubahan</button></div></form></div>
<div class="admin-panel"><div class="panel-heading"><div><h3>Keamanan akun admin</h3><p>Ganti kata sandi secara berkala dan jangan membagikannya kepada orang lain.</p></div></div><form method="post" class="form-grid password-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="change_password"><label>Kata sandi saat ini<input type="password" name="current_password" required autocomplete="current-password"></label><label>Kata sandi baru<input type="password" name="new_password" minlength="10" required autocomplete="new-password"></label><label>Ulangi kata sandi baru<input type="password" name="confirm_password" minlength="10" required autocomplete="new-password"></label><div><button class="btn btn-primary" type="submit">Perbarui kata sandi</button></div></form></div>
<?php elseif ($tab==='programs'): ?>
<div class="two-col-admin"><section class="admin-panel"><div class="panel-heading"><div><h3><?= $editItem?'Edit program':'Tambah program' ?></h3><p>Masukkan kegiatan atau program yang memang ada di RA.</p></div></div><form method="post" class="form-stack"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_program"><input type="hidden" name="id" value="<?=e($editItem['id'] ?? '')?>"><label>Nama program<input name="title" required value="<?=e($editItem['title'] ?? '')?>"></label><label>Deskripsi<textarea name="description" rows="4"><?=e($editItem['description'] ?? '')?></textarea></label><label>Ikon / simbol<input name="icon" maxlength="8" value="<?=e($editItem['icon'] ?? '✦')?>"></label><button class="btn btn-primary" type="submit"><?= $editItem?'Simpan program':'Tambah program' ?></button><?php if($editItem): ?><a class="back-link" href="admin.php?tab=programs">Batal edit</a><?php endif; ?></form></section><section class="admin-panel"><div class="panel-heading"><div><h3>Daftar program</h3><p><?=count($data['programs'] ?? [])?> program ditampilkan di website.</p></div></div><?php if(empty($data['programs'])): ?><p class="empty-state">Belum ada program. Tambahkan melalui formulir.</p><?php else: ?><div class="manage-list"><?php foreach($data['programs'] as $item): ?><div class="manage-item"><span class="manage-icon"><?=e($item['icon'] ?? '✦')?></span><div class="manage-copy"><b><?=e($item['title'] ?? '')?></b><small><?=e($item['description'] ?? '')?></small></div><a class="mini-action" href="admin.php?tab=programs&edit=<?=e($item['id'])?>">Edit</a><form method="post" onsubmit="return confirm('Hapus program ini?')"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_program"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="mini-delete" type="submit" aria-label="Hapus">×</button></form></div><?php endforeach; ?></div><?php endif; ?></section></div>
<?php elseif ($tab==='teachers'): ?>
<div class="two-col-admin"><section class="admin-panel"><div class="panel-heading"><div><h3><?= $editItem?'Edit profil guru':'Tambah profil guru' ?></h3><p>Foto bersifat opsional. Maksimal 5 MB, format JPG/PNG/WEBP.</p></div></div><form method="post" enctype="multipart/form-data" class="form-stack"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_teacher"><input type="hidden" name="id" value="<?=e($editItem['id'] ?? '')?>"><label>Nama lengkap<input name="name" required value="<?=e($editItem['name'] ?? '')?>"></label><label>Jabatan / peran<input name="role" value="<?=e($editItem['role'] ?? '')?>" placeholder="Contoh: Kepala RA / Guru kelas"></label><label>Deskripsi singkat<textarea name="bio" rows="3"><?=e($editItem['bio'] ?? '')?></textarea></label><label>Foto profil<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><?php if(!empty($editItem['image'])): ?><img class="edit-preview" src="<?=e($editItem['image'])?>" alt="Foto saat ini"><?php endif; ?><button class="btn btn-primary" type="submit"><?= $editItem?'Simpan perubahan':'Tambah guru' ?></button><?php if($editItem): ?><a class="back-link" href="admin.php?tab=teachers">Batal edit</a><?php endif; ?></form></section><section class="admin-panel"><div class="panel-heading"><div><h3>Daftar tenaga pendidik</h3><p><?=count($data['teachers'] ?? [])?> profil di website.</p></div></div><?php if(empty($data['teachers'])): ?><p class="empty-state">Belum ada profil guru yang ditambahkan.</p><?php else: ?><div class="manage-list"><?php foreach($data['teachers'] as $item): ?><div class="manage-item"><?php if(!empty($item['image'])): ?><img class="manage-thumb" src="<?=e($item['image'])?>" alt=""><?php else: ?><span class="manage-icon">♙</span><?php endif; ?><div class="manage-copy"><b><?=e($item['name'] ?? '')?></b><small><?=e($item['role'] ?? '')?></small></div><a class="mini-action" href="admin.php?tab=teachers&edit=<?=e($item['id'])?>">Edit</a><form method="post" onsubmit="return confirm('Hapus profil ini?')"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_teacher"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="mini-delete" type="submit">×</button></form></div><?php endforeach; ?></div><?php endif; ?></section></div>
<?php elseif ($tab==='news'): ?>
<div class="two-col-admin"><section class="admin-panel"><div class="panel-heading"><div><h3><?= $editItem?'Edit berita':'Tambah berita / kegiatan' ?></h3><p>Bagikan informasi kegiatan, pengumuman, atau kabar terbaru RA.</p></div></div><form method="post" enctype="multipart/form-data" class="form-stack"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_news"><input type="hidden" name="id" value="<?=e($editItem['id'] ?? '')?>"><label>Judul berita<input name="title" required value="<?=e($editItem['title'] ?? '')?>"></label><label>Tanggal<input type="date" name="date" value="<?=e($editItem['date'] ?? date('Y-m-d'))?>"></label><label>Ringkasan<textarea name="excerpt" rows="2"><?=e($editItem['excerpt'] ?? '')?></textarea></label><label>Isi berita<textarea name="body" rows="5"><?=e($editItem['body'] ?? '')?></textarea></label><label>Foto berita<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><?php if(!empty($editItem['image'])): ?><img class="edit-preview" src="<?=e($editItem['image'])?>" alt="Foto saat ini"><?php endif; ?><button class="btn btn-primary" type="submit"><?= $editItem?'Simpan perubahan':'Terbitkan berita' ?></button><?php if($editItem): ?><a class="back-link" href="admin.php?tab=news">Batal edit</a><?php endif; ?></form></section><section class="admin-panel"><div class="panel-heading"><div><h3>Berita yang tersimpan</h3><p><?=count($data['news'] ?? [])?> berita / kegiatan.</p></div></div><?php if(empty($data['news'])): ?><p class="empty-state">Belum ada berita. Konten akan muncul di halaman utama setelah ditambahkan.</p><?php else: ?><div class="manage-list"><?php foreach(array_reverse($data['news']) as $item): ?><div class="manage-item"><?php if(!empty($item['image'])): ?><img class="manage-thumb" src="<?=e($item['image'])?>" alt=""><?php else: ?><span class="manage-icon">▤</span><?php endif; ?><div class="manage-copy"><b><?=e($item['title'] ?? '')?></b><small><?=e($item['date'] ?? '')?></small></div><a class="mini-action" href="admin.php?tab=news&edit=<?=e($item['id'])?>">Edit</a><form method="post" onsubmit="return confirm('Hapus berita ini?')"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_news"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="mini-delete" type="submit">×</button></form></div><?php endforeach; ?></div><?php endif; ?></section></div>
<?php elseif ($tab==='gallery'): ?>
<section class="admin-panel"><div class="panel-heading"><div><h3>Tambah foto galeri</h3><p>Unggah dokumentasi asli kegiatan dan lingkungan RA. Maksimal 5 MB per foto.</p></div></div><form method="post" enctype="multipart/form-data" class="gallery-upload-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_gallery"><label class="file-drop"><span>＋</span><b>Pilih foto</b><small>JPG, PNG, WEBP</small><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><label class="gallery-caption">Keterangan foto<input name="caption" placeholder="Contoh: Kegiatan belajar bersama"></label><button class="btn btn-primary" type="submit">Unggah foto</button></form></section>
<section class="admin-panel"><div class="panel-heading"><div><h3>Foto galeri</h3><p><?=count($data['gallery'] ?? [])?> foto tersimpan.</p></div></div><?php if(empty($data['gallery'])): ?><p class="empty-state">Galeri masih kosong. Foto yang diunggah akan ditampilkan di website.</p><?php else: ?><div class="gallery-admin-grid"><?php foreach(array_reverse($data['gallery']) as $item): ?><div class="gallery-admin-item"><img src="<?=e($item['image'])?>" alt="<?=e($item['caption'] ?? '')?>"><div><span><?=e($item['caption'] ?? 'Dokumentasi RA')?></span><form method="post" onsubmit="return confirm('Hapus foto ini?')"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_gallery"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="mini-delete" type="submit">×</button></form></div></div><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<footer class="admin-footer">Website Profil RA · Panel pengelola</footer></div></main></body></html>
