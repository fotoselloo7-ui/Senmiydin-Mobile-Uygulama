<?php

namespace App\Website;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The registered-member figure on the public home page. Accounts can only be created in the mobile apps (the website
 * has no sign-up), so one row in `users` is one registered mobile user, however many devices they sign in from.
 * It is a plain count of live rows: nothing is added, rounded or simulated.
 */
final class MemberCount
{
    public const CACHE_KEY = 'website:member-count:v1';

    /** Our own mailboxes (store review), development fixtures, erased accounts and Google Play's test robots. */
    private const INTERNAL_DOMAINS = ['senmiydin.tr', 'senmiydin.local', 'example.test', 'example.com', 'deleted.invalid', 'cloudtestlabaccounts.com'];

    public function get(): int
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(2), fn (): int => $this->query()->count());
    }

    public function query(): Builder
    {
        $query = User::query()->where('account_status', 'active')->whereNull('erased_at')
            ->whereNotIn('email', DB::table('admins')->select('email'));
        foreach (self::INTERNAL_DOMAINS as $domain) {
            $query->where('email', 'not like', '%@'.$domain);
        }
        // Store-test and team accounts on ordinary addresses are listed in the server's .env, never in the repository.
        $excluded = config('website.counter_excluded');

        return $query->when($excluded, fn ($items) => $items->whereNotIn('email', $excluded)->whereNotIn('username', $excluded));
    }
}
