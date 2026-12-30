<?php

namespace App\Exceptions;

use RuntimeException;

/** Provider AI tidak dikonfigurasi / tidak dapat diakses / jawabannya tidak dapat dipakai. Dirender 503 oleh bootstrap/app.php. */
class AiUnavailableException extends RuntimeException
{
}
