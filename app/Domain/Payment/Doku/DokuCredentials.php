<?php

declare(strict_types=1);

namespace App\Domain\Payment\Doku;

use SensitiveParameter;

/**
 * Client ID dan secret key satu akun Doku. Secret key tidak ikut tampil di dump atau jejak galat.
 */
final readonly class DokuCredentials
{
    /**
     * @param  int|null  $accountId  akun di payment_accounts; kosong untuk kredensial sandbox dari .env
     */
    public function __construct(
        public string $clientId,
        #[SensitiveParameter] public string $secretKey,
        public ?int $accountId = null,
    ) {}

    /**
     * @return array{clientId: string, accountId: int|null}
     */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'accountId' => $this->accountId];
    }
}
