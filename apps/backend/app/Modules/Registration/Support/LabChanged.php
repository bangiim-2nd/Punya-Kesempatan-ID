<?php

namespace App\Modules\Registration\Support;

use RuntimeException;

/** @internal Lab registrasi pending berubah di sela baca & lock — LabLock mengulang. */
final class LabChanged extends RuntimeException {}
