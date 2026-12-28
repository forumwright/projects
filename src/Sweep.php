<?php

namespace Forumwright\Projects;

/** Once a day: what nobody needs anymore goes. */
final class Sweep
{
    /** Days an account may wait to be proven. */
    public const WAITS = 7;

    /** Days what we've read stays after the service has stopped knowing the account. */
    public const KEEPS = 30;

    public function run(): void
    {
        Account::query()->where('state', Account::WAITING)->where('updated_at', '<', now()->subDays(self::WAITS))->limit(500)->get()->each->forget();
        Account::query()->where('state', Account::GONE)->where('gone_at', '<', now()->subDays(self::KEEPS))->limit(500)->get()->each->forget();
        Repository::query()->where('own', false)->where('shown', false)->where('seen_at', '<', now()->subDays(Year::DAYS))->limit(2000)->get(['id'])->chunk(500)->each(fn ($some) => Repository::query()->whereKey($some->modelKeys())->delete());
    }
}
