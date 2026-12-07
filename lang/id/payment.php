<?php

declare(strict_types=1);

return [
    // Nama metode bayar untuk kode yang tersimpan di tagihan (App\Domain\Payment\PaymentMethod). Kunci huruf besar:
    // kode kanal Doku, kode sistem lama (va, cstore) dan fake untuk pembayaran tiruan.
    'methods' => [
        'VIRTUAL_ACCOUNT_BCA' => 'Virtual Account BCA',
        'VIRTUAL_ACCOUNT_BANK_MANDIRI' => 'Virtual Account Mandiri',
        'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI' => 'Virtual Account BSI',
        'VIRTUAL_ACCOUNT_BRI' => 'Virtual Account BRI',
        'VIRTUAL_ACCOUNT_BNI' => 'Virtual Account BNI',
        'VIRTUAL_ACCOUNT_DOKU' => 'Virtual Account DOKU',
        'VIRTUAL_ACCOUNT_BANK_PERMATA' => 'Virtual Account Permata',
        'VIRTUAL_ACCOUNT_BANK_CIMB' => 'Virtual Account CIMB Niaga',
        'VIRTUAL_ACCOUNT_BANK_DANAMON' => 'Virtual Account Danamon',
        'VIRTUAL_ACCOUNT_BTN' => 'Virtual Account BTN',
        'VIRTUAL_ACCOUNT_BNC' => 'Virtual Account Bank Neo Commerce',
        'VIRTUAL_ACCOUNT_BSS' => 'Virtual Account Bank Sahabat Sampoerna',
        'VIRTUAL_ACCOUNT_BJB' => 'Virtual Account BJB',
        'VIRTUAL_ACCOUNT_SINARMAS' => 'Virtual Account Bank Sinarmas',
        'CREDIT_CARD' => 'Kartu kredit',
        'KARTU_KREDIT_INDONESIA' => 'Kartu Kredit Indonesia',
        'GOOGLE_PAY' => 'Google Pay',
        'QRIS' => 'QRIS',
        'QRIS_DOKU' => 'QRIS (Doku)',
        'ONLINE_TO_OFFLINE_ALFA' => 'Alfa Group (Alfamart, Alfamidi, Dan+Dan)',
        'ONLINE_TO_OFFLINE_INDOMARET' => 'Indomaret',
        'EMONEY_SHOPEE_PAY' => 'ShopeePay',
        'EMONEY_OVO' => 'OVO',
        'EMONEY_DANA' => 'DANA',
        'EMONEY_DOKU' => 'DOKU Wallet',
        'EMONEY_LINKAJA' => 'LinkAja',
        'DIRECT_DEBIT_BRI' => 'Direct Debit BRI',
        'PEER_TO_PEER_AKULAKU' => 'Akulaku PayLater',
        'PEER_TO_PEER_KREDIVO' => 'Kredivo',
        'PEER_TO_PEER_INDODANA' => 'Indodana PayLater',
        'JENIUS_PAY' => 'Jenius Pay',
        'VA' => 'Virtual Account',
        'CSTORE' => 'Gerai ritel',
        'FAKE' => 'Pembayaran tiruan',
    ],
];
