<?php

/*
|--------------------------------------------------------------------------
| Bank & e-wallet untuk rekening pembayaran pengguna (users.payment_provider)
|--------------------------------------------------------------------------
| kode => [label, type, digits]
|   type   : 'bank' | 'ewallet' | 'other'
|   digits : [min, max] jumlah digit nomor rekening (khusus bank). E-wallet memakai nomor HP
|            (08… / 62…, 10–15 digit). 'lainnya' bebas 4–30 huruf/angka.
| Tambah bank / e-wallet baru cukup di sini. Bila tidak ada di daftar, pengguna memilih
| "Lainnya" lalu mengetik nama bank / e-wallet sendiri.
*/

return [
    // ---- Bank umum ----
    'bca' => ['label' => 'BCA', 'type' => 'bank', 'digits' => [10, 10]],
    'bni' => ['label' => 'BNI', 'type' => 'bank', 'digits' => [10, 10]],
    'bri' => ['label' => 'BRI', 'type' => 'bank', 'digits' => [15, 15]],
    'mandiri' => ['label' => 'Bank Mandiri', 'type' => 'bank', 'digits' => [13, 13]],
    'bsi' => ['label' => 'BSI (Bank Syariah Indonesia)', 'type' => 'bank', 'digits' => [10, 10]],
    'btn' => ['label' => 'BTN', 'type' => 'bank', 'digits' => [10, 16]],
    'cimb' => ['label' => 'CIMB Niaga', 'type' => 'bank', 'digits' => [10, 14]],
    'danamon' => ['label' => 'Bank Danamon', 'type' => 'bank', 'digits' => [9, 13]],
    'permata' => ['label' => 'Bank Permata', 'type' => 'bank', 'digits' => [10, 16]],
    'ocbc' => ['label' => 'OCBC', 'type' => 'bank', 'digits' => [9, 15]],
    'panin' => ['label' => 'Panin Bank', 'type' => 'bank', 'digits' => [9, 15]],
    'maybank' => ['label' => 'Maybank Indonesia', 'type' => 'bank', 'digits' => [9, 15]],
    'mega' => ['label' => 'Bank Mega', 'type' => 'bank', 'digits' => [9, 15]],
    'muamalat' => ['label' => 'Bank Muamalat', 'type' => 'bank', 'digits' => [9, 15]],
    'btpn' => ['label' => 'Bank BTPN / Jenius', 'type' => 'bank', 'digits' => [9, 15]],
    'uob' => ['label' => 'UOB Indonesia', 'type' => 'bank', 'digits' => [9, 15]],
    'hsbc' => ['label' => 'HSBC Indonesia', 'type' => 'bank', 'digits' => [9, 15]],
    'sinarmas' => ['label' => 'Bank Sinarmas', 'type' => 'bank', 'digits' => [9, 15]],
    'bukopin' => ['label' => 'KB Bukopin', 'type' => 'bank', 'digits' => [9, 15]],
    'mayapada' => ['label' => 'Bank Mayapada', 'type' => 'bank', 'digits' => [9, 15]],
    // ---- Bank digital ----
    'jago' => ['label' => 'Bank Jago', 'type' => 'bank', 'digits' => [9, 15]],
    'seabank' => ['label' => 'SeaBank', 'type' => 'bank', 'digits' => [9, 15]],
    'blu' => ['label' => 'blu by BCA Digital', 'type' => 'bank', 'digits' => [9, 15]],
    'allo' => ['label' => 'Allo Bank', 'type' => 'bank', 'digits' => [9, 16]],
    'neo' => ['label' => 'Bank Neo Commerce', 'type' => 'bank', 'digits' => [9, 15]],
    'raya' => ['label' => 'Bank Raya', 'type' => 'bank', 'digits' => [9, 15]],
    'superbank' => ['label' => 'Superbank', 'type' => 'bank', 'digits' => [9, 16]],
    'krom' => ['label' => 'Krom Bank', 'type' => 'bank', 'digits' => [9, 16]],
    // ---- Bank daerah (BPD) ----
    'bjb' => ['label' => 'Bank BJB', 'type' => 'bank', 'digits' => [9, 15]],
    'jatim' => ['label' => 'Bank Jatim', 'type' => 'bank', 'digits' => [9, 15]],
    'jateng' => ['label' => 'Bank Jateng', 'type' => 'bank', 'digits' => [9, 15]],
    'dki' => ['label' => 'Bank DKI', 'type' => 'bank', 'digits' => [9, 15]],
    'bpd_diy' => ['label' => 'BPD DIY', 'type' => 'bank', 'digits' => [9, 15]],
    'bpd_bali' => ['label' => 'BPD Bali', 'type' => 'bank', 'digits' => [9, 15]],
    'sumut' => ['label' => 'Bank Sumut', 'type' => 'bank', 'digits' => [9, 15]],
    'nagari' => ['label' => 'Bank Nagari', 'type' => 'bank', 'digits' => [9, 15]],
    'kalbar' => ['label' => 'Bank Kalbar', 'type' => 'bank', 'digits' => [9, 15]],
    'sulselbar' => ['label' => 'Bank Sulselbar', 'type' => 'bank', 'digits' => [9, 15]],
    'ntb' => ['label' => 'Bank NTB Syariah', 'type' => 'bank', 'digits' => [9, 15]],
    'aceh' => ['label' => 'Bank Aceh Syariah', 'type' => 'bank', 'digits' => [9, 15]],
    'riau' => ['label' => 'BRK Syariah (Riau Kepri)', 'type' => 'bank', 'digits' => [9, 15]],
    'sumsel' => ['label' => 'Bank Sumsel Babel', 'type' => 'bank', 'digits' => [9, 15]],
    'kaltimtara' => ['label' => 'Bankaltimtara', 'type' => 'bank', 'digits' => [9, 15]],
    'papua' => ['label' => 'Bank Papua', 'type' => 'bank', 'digits' => [9, 15]],
    // ---- E-wallet (nomor HP) ----
    'dana' => ['label' => 'DANA', 'type' => 'ewallet'],
    'gopay' => ['label' => 'GoPay', 'type' => 'ewallet'],
    'ovo' => ['label' => 'OVO', 'type' => 'ewallet'],
    'shopeepay' => ['label' => 'ShopeePay', 'type' => 'ewallet'],
    'linkaja' => ['label' => 'LinkAja', 'type' => 'ewallet'],
    'isaku' => ['label' => 'i.saku', 'type' => 'ewallet'],
    'sakuku' => ['label' => 'Sakuku', 'type' => 'ewallet'],
    'doku' => ['label' => 'DOKU', 'type' => 'ewallet'],
    'astrapay' => ['label' => 'AstraPay', 'type' => 'ewallet'],
    // ---- Lainnya (nama diketik sendiri) ----
    'lainnya' => ['label' => 'Lainnya', 'type' => 'other'],
];
