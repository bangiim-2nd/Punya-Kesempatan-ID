<?php

namespace App\Modules\Notification\Support;

use RuntimeException;

/**
 * Template memutuskan email tidak perlu dikirim lagi (mis. registrasi sudah tidak
 * pending). Dispatcher menandai baris outbox `failed` tanpa retry.
 */
final class NotificationNoLongerRelevant extends RuntimeException {}
