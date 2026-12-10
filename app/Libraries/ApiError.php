<?php

namespace App\Libraries;

use RuntimeException;

/** Error yang boleh ditampilkan ke pengguna; ditangkap ApiController::run() jadi respon standar. */
class ApiError extends RuntimeException
{
    public const NO_ACCESS = 'Anda tidak punya akses untuk tindakan ini.';

    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
