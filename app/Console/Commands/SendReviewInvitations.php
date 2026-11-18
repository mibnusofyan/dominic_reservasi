<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Booking\ReviewInvitations;
use Illuminate\Console\Command;

/**
 * Dijalankan penjadwal setiap hari (routes/console.php).
 */
final class SendReviewInvitations extends Command
{
    protected $signature = 'reviews:invite';

    protected $description = 'Mengirim undangan ulasan untuk booking lunas yang tanggal check-out-nya baru lewat.';

    public function handle(ReviewInvitations $invitations): int
    {
        $this->info('Undangan ulasan terkirim: '.$invitations->send());

        return self::SUCCESS;
    }
}
