<?php

declare(strict_types=1);

return [
    // Payment method names for the codes stored on invoices (App\Domain\Payment\PaymentMethod). Upper-case keys:
    // Doku channel codes, old-system codes (va, cstore) and fake for simulated payments.
    'methods' => [
        'VIRTUAL_ACCOUNT_BCA' => 'BCA Virtual Account',
        'VIRTUAL_ACCOUNT_BANK_MANDIRI' => 'Mandiri Virtual Account',
        'VIRTUAL_ACCOUNT_BANK_SYARIAH_MANDIRI' => 'BSI Virtual Account',
        'VIRTUAL_ACCOUNT_BRI' => 'BRI Virtual Account',
        'VIRTUAL_ACCOUNT_BNI' => 'BNI Virtual Account',
        'VIRTUAL_ACCOUNT_DOKU' => 'DOKU Virtual Account',
        'VIRTUAL_ACCOUNT_BANK_PERMATA' => 'Permata Virtual Account',
        'VIRTUAL_ACCOUNT_BANK_CIMB' => 'CIMB Niaga Virtual Account',
        'VIRTUAL_ACCOUNT_BANK_DANAMON' => 'Danamon Virtual Account',
        'VIRTUAL_ACCOUNT_BTN' => 'BTN Virtual Account',
        'VIRTUAL_ACCOUNT_BNC' => 'Bank Neo Commerce Virtual Account',
        'VIRTUAL_ACCOUNT_BSS' => 'Bank Sahabat Sampoerna Virtual Account',
        'VIRTUAL_ACCOUNT_BJB' => 'BJB Virtual Account',
        'VIRTUAL_ACCOUNT_SINARMAS' => 'Bank Sinarmas Virtual Account',
        'CREDIT_CARD' => 'Credit card',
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
        'DIRECT_DEBIT_BRI' => 'BRI Direct Debit',
        'PEER_TO_PEER_AKULAKU' => 'Akulaku PayLater',
        'PEER_TO_PEER_KREDIVO' => 'Kredivo',
        'PEER_TO_PEER_INDODANA' => 'Indodana PayLater',
        'JENIUS_PAY' => 'Jenius Pay',
        'VA' => 'Virtual Account',
        'CSTORE' => 'Convenience store',
        'FAKE' => 'Simulated payment',
    ],
];
