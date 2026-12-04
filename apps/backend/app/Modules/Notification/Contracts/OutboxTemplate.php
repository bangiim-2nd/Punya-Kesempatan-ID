<?php

namespace App\Modules\Notification\Contracts;

use App\Models\User;
use Illuminate\Mail\Mailable;

/** Penyusun email untuk satu template outbox; dipanggil tepat sebelum kirim. */
interface OutboxTemplate
{
    /** @param  ?string  $subjectId  id entitas terkait (mis. registrasi), bukan data pribadi */
    public function build(User $recipient, ?string $subjectId = null): Mailable;
}
