<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Payload notifikasi Midtrans lolos signature tetapi tidak valid untuk
 * diproses terhadap data lokal. Tidak membawa data sensitif dalam pesan.
 */
class MidtransNotificationException extends RuntimeException {}
