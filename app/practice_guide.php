<?php
declare(strict_types=1);

function practice_guide(string $role): array
{
    $chapters = [
        'Terima barang' => [
            'pick' => ['in', 'page=in', 'Cari barang', 'Ketik Susu Contoh, lalu pilih Susu Contoh 400 g. Kamu juga bisa membuka Lihat daftar barang.', '[data-receive-row] [data-item-picker]', '[data-receive-item]'],
            'date' => ['in', 'page=in&item=1', 'Isi jumlah dan tanggal', 'Masukkan jumlah dan tanggal kedaluwarsa. Tanggal terima sudah diisi hari ini dan bisa diganti.', '[data-receive-row] .receive-stock-fields', '[data-expiry]'],
            'copy' => ['in', 'page=in&item=1', 'Coba tanggal yang berbeda', 'Tekan Tambah tanggal lain untuk susu yang sama, lalu isi tanggal kedaluwarsa pada baris kedua. Kalau jenisnya berbeda, pilih Tambah barang.', '[data-copy-receive]', '[data-copy-receive]'],
            'photo' => ['in', 'page=in&item=1', 'Tambahkan foto satuan', 'Buka Tambah foto (opsional), lalu pilih foto pada satuan yang ingin dicatat. Kamu bisa mengunduh foto contoh di bawah untuk latihan.', '[data-receive-photo-panel], [data-receive-photo-toggle]', null, ['photo']],
            'receive' => ['in', 'page=in&item=1', 'Simpan penerimaan', 'Isi Sumber barang dengan Donasi Latihan. Pastikan tiap baris punya jumlah dan tanggal yang sesuai, lalu tekan Simpan semua.', '.receive-work .work-submit, .unit-gallery', null, ['receive']],
        ],
        'Ambil barang' => [
            'find' => ['out', 'page=out', 'Cari barang atau rak', 'Ketik Susu Contoh atau Rak Contoh 1. Buka kartu susu, lalu cocokkan tanggal pada kemasan dengan daftar.', '#find-stock', '.take-summary'],
            'take' => ['out', 'page=out&q=LAT-SUSU&item=1', 'Coba ambil satu', 'Di kartu Susu Contoh 400 g, tekan Ambil 1 pada salah satu tanggal yang masih layak. Jika kartunya tertutup, tekan nama barang untuk membukanya.', '#barang-1 .take-actions form:has(input[name="method"][value="one"]) button, #barang-1 .take-summary', null, ['take']],
            'undo' => ['out', 'page=out&q=LAT-SUSU&item=1', 'Urungkan pengambilan', 'Di kartu Susu Contoh 400 g, tekan Urungkan dalam 30 detik. Jika tombolnya belum muncul atau sudah hilang, tekan Ambil 1 lagi.', '#barang-1 .work-undo button, #barang-1 .take-actions form:has(input[name="method"][value="one"]) button, #barang-1 .take-summary', null, ['undo']],
        ],
        'Cek stok' => [
            'stock' => ['check', 'page=check&q=LAT-SUSU', 'Cek sisa dan lokasi', 'Bandingkan jumlah layak pakai, lokasi rak, dan tanggal kedaluwarsa terdekat. Coba juga cari Popok Contoh.', '.stock-card, #check-query', null, ['stock']],
        ],
        'Mode Lanjutan' => [
            'new' => ['items', 'page=items&new=1', 'Buat barang baru', 'Coba isi nama, kategori, dan satuan pada formulir Barang Baru, lalu simpan. Babyhome akan memilih barang itu di penerimaan.', 'form[action$="do=item.save"] input[name="name"]', null, ['new']],
            'bulk' => ['out', 'page=out&item=1', 'Ambil beberapa barang', 'Pilih tanggal dan jumlah pada baris susu. Tekan Tambah barang untuk memilih Popok Contoh, lalu tekan Simpan semua.', '[data-bulk-row] [data-bulk-date], [data-bulk] .work-submit', null, ['bulk']],
            'history' => ['history', 'page=history&kind=in', 'Buka foto dari riwayat', 'Tekan Lihat foto satuan pada catatan penerimaan. Penerimaan contoh susu dari Donasi Latihan sudah memiliki satu foto.', 'a[href$="view_batch=2"], a[href*="view_batch="], .unit-photo-image', null, ['history']],
        ],
    ];
    if ($role === 'admin') {
        $chapters['Mode Lanjutan'] = array_slice($chapters['Mode Lanjutan'], 0, 1, true) + [
            'rack' => ['item', 'page=item&id=1', 'Ubah lokasi rak', 'Isi Lokasi rak, misalnya Rak Contoh 3, lalu simpan di bagian bawah. Lokasi baru bisa dilihat di Cek stok dan Ambil barang.', '#item-location', null, ['rack']],
        ] + $chapters['Mode Lanjutan'];
        $chapters['Pengelolaan akun'] = [
            'account' => ['settings', 'page=settings', 'Tambah akun petugas', 'Di Tambah Akun, isi nama dan username contoh, buat kata sandi latihan minimal enam karakter, lalu pilih Petugas dan tekan Buat Akun.', 'form[action$="do=user.save"] input[name="name"]', null, ['account']],
        ];
    }

    $steps = [];
    foreach ($chapters as $chapter => $rows) {
        foreach ($rows as $id => [$page, $query, $title, $text, $target, $observe]) {
            $steps[$id] = [
                'chapter' => $chapter, 'number' => count($steps) + 1,
                'mode' => in_array($chapter, ['Mode Lanjutan', 'Pengelolaan akun'], true) ? 'advanced' : 'easy',
                'page' => $page, 'query' => $query, 'title' => $title, 'text' => $text,
                'target' => $target, 'observe' => $observe, 'events' => $rows[$id][6] ?? [],
            ];
        }
    }
    return $steps;
}
