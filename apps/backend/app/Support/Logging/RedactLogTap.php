<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger;

/** `tap` channel log: pasang processor redaksi pada setiap channel. */
class RedactLogTap
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(new RedactSensitiveData);
    }
}
