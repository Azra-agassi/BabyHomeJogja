# Memasang hardening Babyhome di InfinityFree

## Siapkan cadangan

1. Buka **InfinityFree → Manage → File Manager** untuk `babyhomedata.rf.gd`. Masuk ke folder `htdocs` situs itu. Tampilkan file tersembunyi supaya `.htaccess` terlihat.
2. Unduh file yang akan diubah ke satu folder cadangan di komputermu. Ambil `.htaccess`, `index.php`, `training.php`, `app/helpers.php`, `assets/app.js`, dan empat halaman di bawah ini. Kalau `.htaccess` belum ada, catat bahwa file itu baru.
3. Bandingkan file hosting dengan diff hardening sebelum mengunggah. Kalau isinya berbeda, terapkan hanya bagian yang berubah di diff. Pertahankan logo, CSS, dan tampilan serta teks login milik situs yang sudah berjalan. Siapkan hasil gabungan di komputer, lalu gunakan **Upload** atau buka file di File Manager, pilih **Edit**, tempel perubahan, dan pilih **Save & Close**.

## Pasang perubahan

1. Unggah file baru `app/security.php` dan `app/login_limit.php` ke folder `htdocs/app`. Kata sandi database tetap disimpan di konfigurasi hosting yang sudah dipakai situs.
2. Terapkan diff ke `assets/app.js` terlebih dahulu, lalu ke `pages/login.php`, `pages/expiry.php`, `pages/item.php`, `pages/settings.php`, dan `app/helpers.php`. Terapkan perubahan bootstrap ke `training.php` dan `index.php` setelah semua file di langkah ini siap. Untuk login produksi, gabungkan pembungkus kolom kata sandi dan tombol **Lihat** ke form yang ada, lalu muat `assets/app.js` sekali menggunakan tag skrip eksternal.
3. Gabungkan blok aturan di `.htaccess` patch dengan aturan yang sudah ada. Letakkan aturan HTTPS dan blokir file setelah `RewriteEngine On` dan sebelum aturan yang mengarahkan semua URL ke satu halaman. Kalau `.htaccess` belum ada, buat file bernama persis `.htaccess` dari File Manager lalu salin seluruh isinya dari patch.
4. Biarkan bagian `Header` di `.htaccess` tetap komentar secara bawaan. PHP memasang header pada halaman aplikasi. Jika staging di hosting yang sama sudah membuktikan bagian `Header` bisa dipakai, aktifkan empat header biasa di Apache dan ubah `BABYHOME_APACHE_HEADERS` ke `true`. Kalau hasilnya `500` atau `502`, kembalikan bagian itu ke komentar dan nilai PHP ke `false`.
5. Untuk pemasangan baru, mulai dengan `R=302` pada redirect GET/HEAD dan `BABYHOME_HSTS_MAX_AGE = null`. Setelah HTTPS terverifikasi, gunakan nilai produksi dalam patch, yaitu `R=301` dan `BABYHOME_HSTS_MAX_AGE = 300`. Jika memakai opsi Apache, aktifkan baris HSTS di Apache sebagai gantinya. Pilih satu sumber HSTS. Gunakan `max-age=0` lewat HTTPS jika perlu mencabut kebijakan dari browser.
6. Batas login per sesi langsung berfungsi. Aktifkan `BABYHOME_TRUST_REMOTE_ADDR` hanya bila InfinityFree mengonfirmasi bahwa `REMOTE_ADDR` untuk situs ini adalah alamat pengunjung, serta folder sementara PHP berada di luar web root dan bisa ditulis. Jika alamat yang tersedia adalah IP proxy bersama, biarkan nilai bawaan `false`; batas berlaku per sesi.

Untuk **FTPS**, pekerjaan file sama seperti di atas. Hubungkan dengan FTP melalui TLS eksplisit ke host dan port dari panel InfinityFree, masuk ke `htdocs` Babyhome, unduh cadangan, lalu unggah hanya file dalam patch yang sudah digabung. Masukkan kata sandi baru di klien FTPS atau melalui akses lokal yang disiapkan untuk pemasangan.

## Cek hasil

- **Staging saja.** Pakai akun contoh. Kirim lima login salah dalam satu sesi. Percobaan berikutnya harus mendapat `429` dan header `Retry-After` di tab **Network**. Cek bahwa batas berakhir setelah 10 menit. Jika batas IP aktif, ulangi pemeriksaan di browser baru dengan IP yang sama. Pastikan login normal tetap berhasil.
- **Produksi.** Ketik `http://babyhomedata.rf.gd/index.php?page=login` di tab baru. Alamat akhir harus memakai HTTPS, halaman harus terbuka, dan tab **Network** harus menunjukkan redirect tanpa pengulangan.
- Di **Network → Headers**, buka permintaan halaman login. Cek `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, dan `Content-Security-Policy`. Periksa `Strict-Transport-Security` setelah HSTS diaktifkan. Cek cookie sesi untuk `Secure`, `HttpOnly`, dan `SameSite=Lax` di **Application → Cookies**.
- Buka `/demo.html`, `/README.md`, dan `/tests/smoke.php`. Ketiganya harus mengembalikan `403` atau `404`.
- Tekan **Lihat** lalu **Sembunyikan** pada halaman login. Saat login normal, **Network** harus mencatat metode `POST` dengan URL yang tidak memuat username atau kata sandi. Cek dashboard, buka Mode Latihan, dan lihat contoh foto yang sudah ada. Lakukan lima percobaan gagal hanya di staging.

## Kembalikan jika terjadi gangguan

Jika HTTPS mengalami loop atau situs menampilkan `500` atau `502`, buka File Manager dan pulihkan `.htaccess` dari cadangan. Kalau sebelumnya belum ada `.htaccess`, ganti nama file baru untuk menonaktifkannya. Jika masalah berasal dari PHP atau tampilan, pulihkan file lama bersama-sama, dengan `index.php` dan `training.php` dipulihkan sebelum helper baru dinonaktifkan. Untuk mencabut HSTS yang sudah diterima browser, kirim `max-age=0` saat HTTPS tersedia.
