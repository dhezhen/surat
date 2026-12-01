<?php

namespace App\Services\Drive;

use RuntimeException;

class DriveException extends RuntimeException
{
    /** $permanen: mencoba ulang tanpa campur tangan Super Admin tidak akan berhasil. */
    public function __construct(string $pesan, public readonly bool $permanen = false)
    {
        parent::__construct($pesan);
    }
}
