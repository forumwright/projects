<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Whose account is it? Whoever can write on its profile, or has a key for it. So a member puts their own address there, and we
 * look. That needs no password and no key. What's kept in the end is the service's own number for the account, not its name.
 */
final class Connect
{
    /** Tries in ten minutes. Each costs the whole site one of the few questions it has. */
    private const TRIES = 12;

    public function __construct(private readonly Services $services, private readonly Round $round, private readonly Pace $pace) {}

    /** The first step: there is such an account. Nobody else hears of it before it's proven. */
    public function start(User $member, string $service, string $said): Account
    {
        $at = $this->services->on($service) ? $this->services->get($service) : throw self::no('service');
        $name = $at->nameIn($said) ?? throw self::no('name', ['service' => $at->label()]);
        if (Account::query()->where('user_id', $member->id)->where('service', $service)->where('state', '!=', Account::WAITING)->exists()) {
            throw self::no('one', ['service' => $at->label()]);
        }
        $person = $this->ask($member, $at, function () use ($at, $name): Person {
            try {
                return $at->person($name);
            } catch (Refused $e) { // it shows nobody without signing in: their key will say who they are
                return $e->why === Refused::SHUT ? new Person('', $name, []) : throw $e;
            }
        });
        $person->human ?: throw self::no('organization');
        Member::of($member);
        // A new one each time. Another tab may be proving the one before: whose that is never changes under its feet
        Account::query()->where('user_id', $member->id)->where('state', Account::WAITING)->delete();

        return Account::query()->create(['user_id' => $member->id, 'service' => $service, 'state' => Account::WAITING, 'remote_id' => $person->id === '' ? null : $person->id, 'name' => $person->name]);
    }

    /** The second one: is the address there? */
    public function look(User $member, Account $account): void
    {
        $at = $this->services->on($account->service) ? $account->at() : throw self::no('service');
        $person = $this->ask($member, $at, fn (): Person => $at->person($account->name));
        $person->human ?: throw self::no('organization');
        if (! self::says($person, Member::of($member)->address())) {
            throw self::no('not_there', ['service' => $at->label()]);
        }
        $this->claim($member, $account, $person);
    }

    /** Or a key of theirs: it proves the account, and then private work counts, too, as numbers. The key is looked at before it's kept. */
    public function key(User $member, Account $account, #[SensitiveParameter] string $key): void
    {
        $at = $this->services->on($account->service) ? $account->at() : throw self::no('service', on: 'key');
        $key = trim($key);
        if (! $at instanceof TakesKey || preg_match('~^[A-Za-z0-9_-]{20,255}$~D', $key) !== 1) {
            throw self::no('key.shape', on: 'key');
        }
        $asks = $at->as($key);
        $person = $this->ask($member, $at, fn (): Person => $asks instanceof TakesKey ? $asks->whose() : throw new Refused(Refused::WRONG), 'key');
        if ($account->remote_id === null ? strcasecmp($person->name, $account->name) !== 0 : $person->id !== $account->remote_id) {
            throw self::no('key.other', ['name' => $person->name, 'wanted' => $account->name], 'key');
        }
        [$new, $sees] = [$account->state === Account::WAITING, $account->secret === null ? Account::YEAR : 0];
        $account->lock($key);
        $this->claim($member, $account, $person, $new);
        $new ?: Round::soon($account, Account::ALL | $sees);
    }

    /** It's theirs. Whoever has shown that last has it now: an account can change hands, and a proof that's old says little. */
    private function claim(User $member, Account $account, Person $person, bool $begin = true): void
    {
        $label = $account->at()->label();
        [$claim, $on] = [$account->service.':'.$person->id, $account->isDirty('secret') ? 'key' : 'account'];
        // Due in two minutes, in case nobody gets further than this
        $now = ['remote_id' => $person->id, 'name' => $person->name, 'claim' => $claim, 'secret' => $account->secret, 'state' => Account::PROVEN, 'proven_at' => $account->proven_at ?? now(), 'trouble' => null, 'fails' => 0, 'failed_at' => null, 'gone_at' => null, 'next_at' => now()->addMinutes(2)];
        try {
            DB::transaction(function () use ($account, $person, $claim, $label, $now): void {
                // Not locked while nobody has it: MySQL and MariaDB lock the gap then, and twenty at once wait for each other. The unique claim decides
                $before = Account::query()->where('claim', $claim)->whereKeyNot($account->id)->first();
                if ($before !== null && Account::query()->whereKey($before->id)->where('claim', $claim)->lockForUpdate()->exists()) {
                    $holder = Member::query()->find($before->user_id);
                    if ($account->secret === null && $holder !== null && self::says($person, $holder->address())) {
                        throw self::no('taken', ['service' => $label]); // both addresses stand there
                    }
                    $holder?->update(['moved' => mb_substr($before->name.' · '.$label, 0, 160)]);
                    $before->forget();
                }
                if (Account::query()->whereKey($account->id)->update($now) === 0) {
                    throw self::no('gone', on: $account->secret === null ? 'account' : 'key'); // another tab has begun with something else
                }
                Member::query()->whereKey($account->user_id)->update(['moved' => null]);
            }, 5);
            $account->refresh();
        } catch (UniqueConstraintViolationException) { // somebody else in this very moment
            throw self::no('taken', ['service' => $label], $on);
        }
        if ($begin) {
            $this->pace->whose($member->id);
            $this->round->begin($account);
        }
    }

    /** One that isn't proven yet. */
    public static function waiting(User $member): ?Account
    {
        return Account::query()->where('user_id', $member->id)->where('state', Account::WAITING)->orderByDesc('id')->first();
    }

    /** @return Collection<int, Account> the others, also ones that are gone there */
    public static function accounts(User $member): Collection
    {
        return Account::query()->where('user_id', $member->id)->where('state', '!=', Account::WAITING)->orderBy('id')->get();
    }

    /** They want us to look before it's due: what to tell them. */
    public function again(User $member): string
    {
        $key = 'forumwright-projects:again:'.$member->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return __('projects::own.on.often', ['minutes' => (string) max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]);
        }
        RateLimiter::hit($key, 900);
        self::accounts($member)->each(fn (Account $a) => Round::soon($a, Account::ALL));

        return __('projects::own.on.soon');
    }

    public function end(Account $account): string
    {
        $account->forget();

        return __('projects::own.gone_now');
    }

    /** A name of their own for the server an account is at. An empty one brings the address back. */
    public function call(Account $account, string $name): void
    {
        $name = Text::line($name, 4 * OwnName::MOST);
        if (! $this->services->nameable($account->service)) {
            return;
        }
        if ($name !== null && strcasecmp($name, $account->service) !== 0) {
            $why = OwnName::why($name, $account->service);
            if ($why !== null) {
                throw self::no('called.'.$why, ['host' => $account->service, 'most' => (string) OwnName::MOST], 'called');
            }
        } else {
            $name = null;
        }
        Account::query()->whereKey($account->id)->update(['called' => $name]);
    }

    /**
     * A private project counts for one that's shown: only how much. They type its name, we find its number there, and the name is
     * forgotten again. An empty one ends it.
     */
    public function count(User $member, Repository $for, string $path): void
    {
        $path = trim((string) preg_replace('~^https?://[^/]+/|\.git$|/$~', '', trim($path)));
        if ($path === '') {
            Repository::query()->whereKey($for->id)->update(Repository::NO_WORK);

            return;
        }
        if (preg_match('~^[\w.-]{1,100}/[\w.-]{1,100}$~D', $path) !== 1) {
            throw self::no('work.shape', on: 'work');
        }
        foreach (self::accounts($member) as $account) {
            $asks = $account->asks();
            if ($account->secret === null || ! $asks instanceof TakesKey || ! $this->services->on($account->service)) {
                continue;
            }
            $found = $this->ask($member, $asks, fn (): ?array => $asks->find($account->name, $path), 'work');
            if ($found === null) {
                continue;
            }
            if (! $found['private']) {
                throw self::no('work.open', on: 'work');
            }
            if (Repository::query()->where('user_id', $member->id)->whereKeyNot($for->id)->where('work_account', $account->id)->where('work_id', $found['id'])->exists()) {
                throw self::no('work.twice', on: 'work');
            }
            Repository::query()->whereKey($for->id)->update(['work_account' => $account->id, 'work_id' => $found['id'], 'work_since' => $found['since']] + Repository::NO_WORK); // all of it, also what looks the same as when we read it
            Round::soon($account, Account::WORK);

            return;
        }
        throw self::no('work.nowhere', on: 'work');
    }

    /** Their own address here, whole: the same word behind another site's name isn't ours, and half of one is somebody else's. */
    public static function says(Person $person, string $address): bool
    {
        $bare = (string) preg_replace('~^https?://~i', '', $address);
        foreach ($person->words as $line) {
            if (preg_match('~(?:^|https?://|[\s(<"\'\[])'.preg_quote($bare, '~').'(?![0-9a-z])~i', $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $do
     * @return T
     */
    private function ask(User $member, Service $at, \Closure $do, string $on = 'account'): mixed
    {
        $key = 'forumwright-projects:ask:'.$member->id;
        if (RateLimiter::tooManyAttempts($key, self::TRIES)) {
            throw self::no('often', ['minutes' => (string) max(1, (int) ceil(RateLimiter::availableIn($key) / 60))], $on);
        }
        RateLimiter::hit($key, 600);
        $this->pace->whose($member->id);
        try {
            return $do();
        } catch (Gone) {
            throw self::no('nobody', ['service' => $at->label()], $on);
        } catch (Wait $e) {
            throw self::no($e->own ? 'often' : 'wait', ['service' => $at->label(), 'minutes' => (string) max(1, (int) ceil(($e->until - now()->getTimestamp()) / 60))], $on);
        } catch (Refused $e) {
            throw self::no('key.'.$e->why, ['service' => $at->label()], $on);
        } catch (NoAnswer) {
            throw self::no('silent', ['service' => $at->label()], $on);
        }
    }

    /** @param  array<string, string>  $with */
    private static function no(string $why, array $with = [], string $on = 'account'): ValidationException
    {
        return ValidationException::withMessages([$on => __('projects::own.no.'.$why, $with)]);
    }
}
