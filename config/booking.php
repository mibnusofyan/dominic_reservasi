<?php

declare(strict_types=1);

return [

    /*
    | Batas satu booking. Tujuh malam adalah keputusan hotel; lima kamar adalah angka sementara
    | yang menunggu konfirmasi hotel (matriks fitur, pertanyaan 5).
    */
    'max_nights' => 7,
    'max_rooms' => 5,
    'max_guests' => 10,

    // Extrabed per booking, sama dengan batas yang dikonfirmasi hotel untuk aplikasi mobile.
    'max_extrabeds' => 5,

    // Panjang catatan permintaan khusus (matriks fitur C-10).
    'max_special_request' => 500,

    /*
    | Undangan ulasan (matriks fitur D-07): dikirim sehari setelah tanggal check-out (MATRIKS-FITUR.md A.7). Hanya
    | check-out dalam tujuh hari terakhir yang diundang, supaya penjadwal yang sempat berhenti masih menyusul, tanpa
    | mengundang ribuan booking lama hasil impor sekaligus.
    */
    'review_invite_after_days' => 1,
    'review_invite_window_days' => 7,

    // Panjang komentar ulasan.
    'max_review_comment' => 2000,

];
