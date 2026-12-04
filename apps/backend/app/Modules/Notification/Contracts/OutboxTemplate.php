<?php

namespace App\Modules\Notification\Contracts;

use App\Models\User;
use Illuminate\Mail\Mailable;

/** Penyusun email untuk satu template outbox; dipanggil tepat sebelum kirim. */
interface OutboxTemplate
{
    public function build(User $recipient): Mailable;
}
