<?php

namespace App\Models;

use Ds\Notification\Models\NotificationGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Grup tujuan notifikasi per kategori (kolom `untuk`). Logika kirim WhatsApp/Telegram
 * ada di package chandraes/ds-notification; gunakan GroupWa::notify('kas-besar', $pesan).
 */
class GroupWa extends NotificationGroup
{
    use HasFactory;
}
