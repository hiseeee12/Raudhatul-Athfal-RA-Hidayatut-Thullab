# Website Profil RA

Website profil RA berbasis PHP native (tanpa framework dan tanpa database eksternal). Konten disimpan dalam berkas PHP terlindungi di folder `storage/`, sedangkan foto yang diunggah disimpan di folder `uploads/`.

## Fitur

- Halaman publik responsif: beranda, profil, visi-misi, program, guru, berita/kegiatan, galeri, PPDB, dan kontak.
- Panel admin untuk memperbarui profil/kontak serta menambah, mengedit, dan menghapus program, profil guru, dan berita.
- Pengelolaan galeri foto.
- Login admin dengan password hash, session, dan token CSRF.
- Unggahan gambar JPG, PNG, dan WEBP maksimal 5 MB.

## Menjalankan di komputer

1. Pastikan PHP 8.0 atau lebih baru tersedia.
2. Ekstrak folder `ra-website`.
3. Buka terminal pada folder tersebut.
4. Jalankan:

   ```bash
   php -S localhost:8000
   ```

5. Buka `http://localhost:8000/setup.php` untuk membuat akun admin pertama.
6. Setelah akun dibuat, buka `http://localhost:8000/admin.php` untuk mengelola konten dan `http://localhost:8000/` untuk melihat website.

## Mengunggah ke hosting

1. Pastikan hosting mendukung PHP 8.0+ dan mengizinkan PHP menulis ke folder `storage/` dan `uploads/`.
2. Unggah isi folder ini ke direktori website (misalnya `public_html`).
3. Buka `https://domain-kamu/setup.php`, lalu buat username dan password admin yang kuat.
4. Masuk ke `https://domain-kamu/admin.php`, kemudian isi semua data RA yang benar.
5. Hapus/backup folder proyek secara berkala dan simpan salinan `storage/site-data.php` serta foto di `uploads/`.
6. Gunakan HTTPS pada hosting.

## Data yang perlu diganti sebelum website dipublikasikan

- Nama resmi dan logo RA.
- Tagline, judul beranda, profil, visi, dan misi.
- Alamat lengkap, nomor telepon/WhatsApp, email, dan tautan Google Maps.
- Program yang benar-benar dijalankan RA.
- Nama/foto guru yang sudah mendapat persetujuan.
- Foto kegiatan dan lingkungan sekolah.
- Informasi serta jadwal PPDB yang berlaku.

Data awal disediakan sebagai contoh/placeholder, bukan keterangan faktual tentang lembaga tertentu.

## Catatan teknis

Versi awal ini menggunakan penyimpanan JSON di dalam berkas PHP yang dilindungi agar dapat dicoba tanpa mengatur MySQL. Untuk penggunaan besar dengan banyak admin atau data akademik siswa, sebaiknya tahap berikutnya dipindahkan ke basis data MySQL dan backend yang memiliki pengelolaan akun/izin lebih lengkap. Jangan memasukkan data pribadi anak ke versi awal ini.
