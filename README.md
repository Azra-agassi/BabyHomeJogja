# Baby Home Inventory

Aplikasi pencatatan stok gudang untuk Jogja Baby Home.
PHP + MySQL, tanpa framework. Cocok untuk XAMPP maupun hosting biasa.

Pengembangan aplikasi ini dibantu oleh [OpenAI Codex](https://github.com/codex).

## Menjalankan di XAMPP

1. Start **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Buat folder `C:\xampp\htdocs\babyhome` (sudah ada jika memakai build ini).
3. Buka `http://localhost/babyhome/seed.php` sekali.
   - Tabel dibuat otomatis, akun admin dibuat otomatis.
   - Tambahkan `?demo=1` untuk mengisi contoh data percobaan: `http://localhost/babyhome/seed.php?demo=1`
4. Buka `http://localhost/babyhome/`

Akun admin bawaan: `admin` / `admin123`.
Ganti kata sandi lewat menu **Pengaturan → Tambah Akun** (buat akun baru, lalu hapus akun lama).

## Mode demo tanpa database

`http://localhost/babyhome/demo.html` — versi statis dengan data contoh. Berguna untuk presentasi
atau saat MySQL belum hidup. Tidak menyimpan perubahan.

## Mode Latihan dari menu Bantuan

Secara bawaan, Mode Latihan memakai satu database SQLite per sesi di folder sementara yang berada di luar web root. PHP memerlukan `pdo_sqlite` dan akses tulis ke folder sementara. Mode ini bisa dipakai di hosting yang membatasi pembuatan database MySQL dari PHP, seperti InfinityFree.

Data contoh, termasuk foto yang diunggah saat latihan, dihapus saat selesai, keluar, atau putar ulang. Sesi yang ditinggalkan kedaluwarsa setelah dua jam dan dibersihkan saat sesi berikutnya dimulai. Jika server mendukung tugas terjadwal, perintah `php scripts/practice.php cleanup` bisa menjalankan pembersihan secara berkala.

Untuk memakai MySQL sebagai penyimpanan latihan di XAMPP, jalankan sekali dari folder proyek:

    C:\xampp\php\php.exe scripts\practice.php setup-local

Perintah membuat akun MySQL latihan dengan akses terbatas dan menyimpan konfigurasinya di luar folder web, secara bawaan di `C:/xampp/babyhome-practice.php`. Untuk hosting, siapkan akun MySQL tersendiri di server yang sama. Jalankan `php scripts/practice.php scope` untuk melihat pola nama database. Berikan SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, dan REFERENCES hanya pada pola tersebut. Pasang `BH_PRACTICE_USER` dan `BH_PRACTICE_PASS` pada PHP web dan CLI, atau arahkan `BH_PRACTICE_CONFIG` ke file konfigurasi di luar web root.

Jadwalkan `php /path/to/babyhome/scripts/practice.php cleanup` setiap 15 menit, tanpa perlu membuka web. Di Windows, gunakan Task Scheduler. Di Linux, gunakan cron. Jalankan dengan konfigurasi MySQL latihan yang sama seperti web.

## Aturan pengambilan stok

1. **Mode Mudah** menampilkan stok per rak dan tanggal. Tekan **−1** di tanggal yang sesuai dengan kemasan. Pengambilan terakhir bisa diurungkan dalam 30 detik.
2. **Mode Lanjutan** menerima beberapa pilihan barang, tanggal, dan jumlah dalam satu pencatatan.
3. Untuk tanggal yang sama atau barang tanpa tanggal, kiriman yang paling lama masuk dikurangi lebih dulu. Stok kedaluwarsa tampil sebagai peringatan.

Penerimaan di Mode Mudah bisa menyimpan beberapa baris sekaligus. Gunakan **Tambah tanggal lain** untuk barang yang sama dan pilih **Ambil foto** atau **Pilih dari galeri** setelah menyimpan. Satu foto disimpan per barang dan varian. Instalasi lama ditingkatkan otomatis saat pertama kali database dipakai.

## Struktur

```
babyhome/
├── index.php            front controller (routing + login)
├── actions.php          semua aksi POST + export CSV
├── seed.php             setup awal / data demo
├── demo.html            versi statis tanpa database
├── app/
│   ├── config.php       konfigurasi DB, zona waktu, format
│   ├── helpers.php      escape HTML, CSRF, input
│   ├── db.php           koneksi PDO + skema tabel
│   ├── auth.php         login/session/peran
│   ├── stock.php        stok, FEFO, transaksi pengeluaran
│   ├── icons.php        ikon SVG
│   └── layout_*.php     kerangka halaman
├── pages/               halaman aplikasi
├── assets/              CSS + JS
└── tests/smoke.php      uji otomatis
```

## Tabel database

| Tabel | Isi |
|---|---|
| `items` | data induk barang (kode, nama, varian, kategori, satuan, lokasi) |
| `batches` | kelompok penerimaan (jumlah masuk, sisa, tanggal masuk, kedaluwarsa, sumber) |
| `stock_out` | catatan pengeluaran per kelompok |
| `users` | akun pengguna (admin / petugas) |
| `settings` | preferensi (nama lembaga, batas hari kedaluwarsa) |

Sisa stok tidak disimpan di tabel `items`, tetapi dihitung dari `SUM(batches.qty_remaining)`.
Dengan begitu stok selalu konsisten dan bisa diaudit dari riwayat.

## Uji otomatis

```
C:\xampp\php\php.exe tests\smoke.php
```

Butuh Apache + MySQL hidup. Uji membuat barang percobaan lalu menghapusnya kembali.

## Menuju hosting

1. Upload seluruh isi folder `babyhome/` ke hosting.
2. Ubah konstanta database di `app/config.php` (atau lewat environment `BH_DB_HOST`, `BH_DB_NAME`, `BH_DB_USER`, `BH_DB_PASS`).
3. Buka `seed.php` sekali, lalu **hapus `seed.php`**.
4. Aktifkan HTTPS dan atur backup database harian.

## Data pribadi penerima manfaat

Aplikasi ini **tidak menyimpan data anak atau data kesehatan**. Hanya stok barang.
Jangan menambahkan catatan berisi nama penerima manfaat di kolom catatan/notes.
