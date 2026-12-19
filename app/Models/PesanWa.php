<?php

namespace App\Models;

use Ds\Notification\Models\NotificationMessage;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Histori notifikasi per kanal. Status kirim dikelola package chandraes/ds-notification.
 */
class PesanWa extends NotificationMessage
{
    use HasFactory;

    public function short_pesan(): string
    {
        return substr($this->pesan, 0, 100).'.............';
    }
}
