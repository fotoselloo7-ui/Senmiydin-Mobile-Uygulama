<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits that make a short numeric reset code safe: a code dies after a few wrong tries, and an address only gets a few
 * codes per hour and day. Callers answer exactly as usual when a limit is reached, so nothing about an account leaks.
 */
final class ResetCode
{
    public const DIGITS = 5;

    public const TRIES = 5;

    public const PER_HOUR = 5;

    public const PER_DAY = 10;

    public static function maySend(string $email): bool
    {
        return ! RateLimiter::tooManyAttempts(self::key('hour', $email), self::PER_HOUR)
            && ! RateLimiter::tooManyAttempts(self::key('day', $email), self::PER_DAY);
    }

    public static function sent(string $email): void
    {
        RateLimiter::hit(self::key('hour', $email), 3600);
        RateLimiter::hit(self::key('day', $email), 86400);
    }

    /** Counts one try against the current code. Call it while the user's row is locked; false when no try is left. */
    public static function attempt(User $user): bool
    {
        $stored = self::table()->where('email', $user->email)->value('token');
        if ($stored === null) {
            return false;
        }
        if (RateLimiter::hit(self::key('try', $user->email.'|'.$stored), 3600) <= self::TRIES) {
            return true;
        }
        self::table()->where('email', $user->email)->delete();

        return false;
    }

    private static function table()
    {
        return DB::table(config('auth.passwords.users.table'));
    }

    private static function key(string $kind, string $value): string
    {
        return 'reset-code:'.$kind.':'.hash('sha256', $value);
    }
}
