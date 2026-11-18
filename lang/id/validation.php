<?php

declare(strict_types=1);

/*
| Pesan validasi berbahasa Indonesia untuk formulir situs. Aturan yang tidak tercantum di sini memakai pesan
| bahasa Inggris bawaan Laravel; tambahkan pesannya di sini saat aturan itu mulai dipakai formulir.
*/

return [
    'accepted' => ':Attribute harus disetujui.',
    'after_or_equal' => ':Attribute paling awal :date.',
    'array' => ':Attribute harus berupa daftar pilihan.',
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
        'string' => ':Attribute harus antara :min dan :max karakter.',
    ],
    'boolean' => ':Attribute harus berupa ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Password salah.',
    'date_format' => ':Attribute harus berformat :format.',
    'different' => ':Attribute harus berbeda dari :other.',
    'email' => ':Attribute harus berupa alamat email yang benar.',
    'enum' => ':Attribute yang dipilih tidak tersedia.',
    'exists' => ':Attribute yang dipilih tidak tersedia.',
    'in' => ':Attribute yang dipilih tidak tersedia.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'numeric' => ':Attribute paling besar :max.',
        'string' => ':Attribute paling banyak :max karakter.',
    ],
    'min' => [
        'numeric' => ':Attribute paling kecil :min.',
        'string' => ':Attribute paling sedikit :min karakter.',
        'array' => ':Attribute paling sedikit :min pilihan.',
    ],
    'password' => [
        'letters' => ':Attribute harus memuat setidaknya satu huruf.',
        'mixed' => ':Attribute harus memuat setidaknya satu huruf besar dan satu huruf kecil.',
        'numbers' => ':Attribute harus memuat setidaknya satu angka.',
        'symbols' => ':Attribute harus memuat setidaknya satu simbol.',
        'uncompromised' => ':Attribute ini pernah muncul dalam kebocoran data. Pilih :attribute lain.',
    ],
    'regex' => 'Format :attribute tidak benar.',
    'required' => ':Attribute wajib diisi.',
    'same' => ':Attribute dan :other harus sama.',
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah terdaftar.',

    'attributes' => [
        'email' => 'email',
        'password' => 'password',
        'first_name' => 'nama depan',
        'last_name' => 'nama belakang',
        'phone' => 'nomor telepon',
        'country_id' => 'negara',
        'privacy' => 'persetujuan kebijakan privasi',
        'accepts_marketing' => 'pilihan email promosi',
        'new_email' => 'email baru',
        'email_password' => 'password saat ini',
        'current_password' => 'password saat ini',
        'guest_name' => 'nama tamu',
        'special_request' => 'permintaan khusus',
        'pickup_point' => 'penjemputan',
        'check_in' => 'tanggal check-in',
        'nights' => 'jumlah malam',
        'guests' => 'jumlah tamu',
        'rooms' => 'jumlah kamar',
        'extrabeds' => 'jumlah extrabed',
        'rating' => 'penilaian',
        'comment' => 'komentar',
        'reason' => 'alasan pembatalan',
        'price' => 'harga',
        'allotment' => 'jatah',
        'date' => 'tanggal',
        'from' => 'tanggal awal',
        'to' => 'tanggal akhir',
        'days' => 'hari',
        'name' => 'nama',
        'room_type_id' => 'tipe kamar',
        'description' => 'deskripsi',
        'capacity' => 'kapasitas',
        'bed_type' => 'jenis kasur',
        'base_price' => 'harga normal',
        'direction' => 'arah',
        'images' => 'gambar',
        'images.*' => 'gambar',
    ],
];
