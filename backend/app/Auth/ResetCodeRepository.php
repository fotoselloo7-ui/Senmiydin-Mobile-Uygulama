<?php

namespace App\Auth;

use Illuminate\Auth\Passwords\DatabaseTokenRepository;

/** Short codes people can read and type; only their hash is stored, as with Laravel's own tokens. */
class ResetCodeRepository extends DatabaseTokenRepository
{
    public function createNewToken()
    {
        return str_pad((string) random_int(0, 10 ** ResetCode::DIGITS - 1), ResetCode::DIGITS, '0', STR_PAD_LEFT);
    }
}
