<?php

namespace Forumwright\Projects;

use DateTimeImmutable;
use DateTimeZone;
use Forumwright\Members\Zones;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Looks at the accounts whose turn it is, a few questions at a time. Each step does one thing and writes down what comes next, so
 * a run that's cut off goes on where it was. In order: who it is, their projects, what's shown of them, the year, private work that
 * counts for a project, and the rest.
 */
final class Round
{
    /** In one run. The search lets us ask ten a minute, and gets impatient before that when the answers are big. */
    public const QUESTIONS = 6;

    private const SECONDS = 20;

    /** Pages of projects, the ones worked on last first. */
    private const PAGES = 5;

    /** When it last had something to do, for the owner's page. */
    public const RAN = 'forumwright-projects:ran';

    public const TOOK = 'forumwright-projects:took';

    /** So often in a row, then it goes on without: one thing that never answers doesn't stop everything behind it. */
    private const FAILS = 3;

    /** Days a project may be missing before what its member has chosen for it is deleted, too. Nobody else sees it in the meantime. */
    private const MISSES = 3;

    /** How private work is counted. A project that was counted by an older one is read again, day by day, and shows its number meanwhile. */
    private const RULE = 1;

    /** So much is asked for in one step at a server without a limit, and in the first look, when somebody is waiting. */
    private const STEP = 6;

    /** Somebody else has it until then: a run that was killed gives it back by itself. */
    private const MINE = 120;

    public function __construct(private readonly Services $services, private readonly Pace $pace, private readonly Zones $zones) {}

    public function run(?float $until = null): void
    {
        $began = microtime(true);
        if ($this->go($until ?? $began + self::SECONDS)) {
            Cache::put(self::TOOK, (int) round(microtime(true) - $began), 86400 * 7);
        }
    }

    /** @return bool whether there was something to do */
    private function go(float $until): bool
    {
        $did = false;
        $this->pace->begin();
        for ($n = 0; $n < 60 && microtime(true) < $until; $n++) {
            $account = $this->pace->left() === 0 ? null : Account::query()->where('state', '!=', Account::WAITING)->whereIn('service', array_keys($this->services->open()))->where('next_at', '<=', now())->orderBy('next_at')->orderBy('id')->first();
            if ($account === null) {
                break;
            }
            $did = true;
            if ($n === 0) {
                Cache::put(self::RAN, now()->getTimestamp(), 86400 * 7);
            }
            [$was, $wants] = [$account->next_at, $account->wants];
            $account->next_at = now()->addSeconds(self::MINE);
            $this->wanted($account); // in the same moment, or it would be forgotten when this run is killed
            if (Account::query()->whereKey($account->id)->where('next_at', $was)->where('wants', $wants)->toBase()->update($account->getDirty()) === 0) {
                continue; // another run was quicker, or its member has just asked for something
            }
            $account->syncOriginal(); // or putting next_at back to now looks like no change
            $on = $this->step($account);
            Account::query()->whereKey($account->id)->where('wants', '>', 0)->toBase()->update(['next_at' => now()]); // asked for while we were at it
            if (! $on) {
                break;
            }
        }

        return $did;
    }

    /** Right after somebody has proven an account, while they wait: enough to suggest what to show. The rest comes with the next runs. */
    public function begin(Account $account): void
    {
        $account->fill(['stage' => 'list', 'page' => 1, 'round_at' => now(), 'fails' => 0, 'trouble' => null, 'failed_at' => null]);
        try {
            $this->list($account);
            $next = $account->stage;
            $this->year($account, 1);
            $account->stage = $next;
        } catch (Wait|Gone|NoAnswer|Refused) { // it'll be done by the next run
        }
        $this->suggest($account);
        $account->forceFill(['next_at' => now()])->save();
    }

    /** The next run looks at it: at everything, at what's new on the page, or at private work. */
    public static function soon(Account $account, int $what): void
    {
        DB::transaction(function () use ($account, $what): void {
            $wants = (int) Account::query()->whereKey($account->id)->lockForUpdate()->value('wants');
            Account::query()->whereKey($account->id)->toBase()->update(['wants' => $wants | $what, 'next_at' => now()]);
        }, 3);
    }

    /** What its member has asked for since the last step. */
    private function wanted(Account $account): void
    {
        $wants = $account->wants;
        $account->wants = 0;
        if ($wants & (Account::WORK | Account::ALL)) {
            $account->fill(['work_to' => null, 'work_from' => null]); // there may be another project to count: from the beginning
        }
        if ($wants & Account::YEAR) {
            $account->fill(['filled' => false, 'fill_to' => null, 'fill_from' => null, 'fill_at' => null, 'fill_part' => null, 'feed' => null]);
        }
        $account->stage = match (true) {
            ($wants & Account::ALL) > 0 => null,
            ($wants & Account::DETAILS) > 0 => $account->stage === 'list' ? 'list' : 'details',
            ($wants & Account::WORK) > 0 => in_array($account->stage, [null, 'rest'], true) ? 'work' : $account->stage,
            default => $account->stage,
        };
    }

    /** @return bool whether this run goes on */
    private function step(Account $account): bool
    {
        $this->pace->whose($account->user_id);
        $left = $this->pace->left();
        $on = true;
        $began = $account->stage;
        try {
            $on = match ($account->stage) {
                'list' => $this->list($account),
                'details' => $this->details($account, $left),
                'year' => $this->year($account, $left),
                'work' => $this->work($account),
                'rest' => $this->rest($account),
                default => $this->person($account),
            };
            $still = $account->stage === null && $account->skipped; // it's at its end, but something is missing in it
            $account->fill($still ? ['fails' => 0, 'trouble' => 'silent', 'failed_at' => $account->failed_at ?? now()] : ['fails' => 0, 'trouble' => null, 'failed_at' => null]);
            if ($account->stage !== null) {
                // First in line when it needs a run of its own, else behind whoever is waiting
                $account->next_at = $on ? now() : now()->subDays(2);
            }
        } catch (Wait $e) {
            $account->next_at = Carbon::createFromTimestamp($e->until);
        } catch (Gone|Refused|NoAnswer $e) {
            if ($e instanceof NoAnswer || $began !== null) { // a moment ago it knew them: then it's only this part that it doesn't tell
                $this->missed($account, 'silent');
                $this->without($account);
            } else {
                $this->missed($account, $e instanceof Gone ? 'gone' : 'key');
            }
        } catch (QueryException $e) {
            if (Account::query()->whereKey($account->id)->exists()) {
                throw $e;
            }

            return $on; // they've disconnected it while we were asking
        }
        $account->save();

        return $on;
    }

    private function missed(Account $account, string $what): void
    {
        $account->fails = $account->trouble === $what ? min(200, $account->fails + 1) : 1;
        $account->failed_at = $account->trouble === $what ? $account->failed_at : now();
        $account->trouble = $what;
        if ($what !== 'silent') { // three days in a row, in case it's the service that's wrong
            $account->stage = null;
            $account->next_at = now()->addDay();
            if (($account->fails >= 3 && $account->failed_at?->lt(now()->subHours(40))) || $account->state === Account::GONE) {
                $account->gone_at ??= $account->failed_at;
                $account->state = Account::GONE;
                $account->next_at = now()->addDays($what === 'key' ? 1 : 7);
            }
        } else { // a minute, three, seven … up to a day, and a server without a limit is asked each hour
            $account->next_at = now()->addMinutes(min($account->at()->unlimited() ? 60 : 1440, 2 ** min(11, $account->fails) - 1));
        }
    }

    /** Every part can wait for another round. Where it has stopped is written down. */
    private function without(Account $account): void
    {
        $next = match ($account->stage) {
            'list' => $account->fails >= self::FAILS ? 'details' : null,
            'year' => $account->fails >= self::FAILS + 2 ? 'work' : null, // the service itself says that a page isn't complete: that one is asked more often
            'work' => $account->fails >= self::FAILS ? 'rest' : null,
            'rest' => $account->fails >= self::FAILS ? 'end' : null,
            default => null,
        };
        if ($next !== null) {
            $account->fill(['skipped' => true, 'stage' => $next === 'end' ? null : $next, 'next_at' => $next === 'end' ? $this->next($account) : $account->next_at]);
        }
    }

    /** A day later, more or less. When something was missing, a server without a limit is asked again soon. */
    private function next(Account $account): Carbon
    {
        return $account->skipped && $account->at()->unlimited() ? now()->addMinutes(random_int(50, 80)) : now()->addMinutes(random_int(20 * 60, 28 * 60));
    }

    private function person(Account $account): bool
    {
        $person = $account->asks()->again((string) $account->remote_id, $account->name);
        $account->fill(['name' => $person->name, 'state' => Account::PROVEN, 'gone_at' => null, 'stage' => 'list', 'page' => 1, 'round_at' => now(), 'skipped' => false]);
        $account->fill(['work_to' => null, 'work_from' => null]); // what an earlier round has left begins with today again
        Repository::query()->where('account_id', $account->id)->where('fails', '>', 0)->update(['fails' => 0]);

        return true;
    }

    private function list(Account $account): bool
    {
        [$found, $more] = $account->asks()->projects($account->name, $account->page);
        $this->note($account, array_map(fn (Found $f): array => [$f, 0], $found), true);
        if ($more && $account->page < self::PAGES) {
            $account->page++;

            return true;
        }
        if (! $more) { // deleted there, or not for everybody anymore: hidden now, and gone when it isn't back in a few days
            $missing = fn () => Repository::query()->where('account_id', $account->id)->where('own', true)->where('seen_at', '<', $account->round_at);
            $missing()->where('missing_at', '<', now()->subDays(self::MISSES))->delete();
            $missing()->whereNull('missing_at')->update(['missing_at' => now()]);
        }
        $account->stage = 'details';

        return true;
    }

    /** One project on the page: what it's written in, its versions, and for somebody else's, how much of it is theirs. */
    private function details(Account $account, int $left): bool
    {
        $shown = fn () => Repository::query()->where('account_id', $account->id)->where('shown', true);
        $r = $shown()->where('fails', '<', self::FAILS)->where(fn ($q) => $q->whereNull('asked_at')
            ->orWhere(fn ($w) => $w->where('own', true)->whereColumn('pushed_at', '>', 'asked_at'))
            ->orWhere(fn ($w) => $w->where(fn ($o) => $o->where('own', false)->orWhereNotNull('missing_at')->orWhere('seen_at', '<', $account->round_at ?? now()))->where('asked_at', '<', $account->round_at ?? now())) // also theirs when the list was too long to have it
            ->orWhere('asked_at', '<', now()->subWeek()))->orderBy('place')->orderBy('id')->first();
        if ($r === null) {
            $account->stage = 'year';
            $account->skipped = $account->skipped || $shown()->where('fails', '>=', self::FAILS)->exists();

            return true;
        }
        if ($left < ($r->own ? 2 : 5)) {
            return false;
        }
        $at = $account->asks();
        $new = $r->own;
        try {
            if (! $r->own || $r->missing_at !== null || ($account->round_at !== null && $r->seen_at->lt($account->round_at))) {
                $now = $at->project($r->path);
                if ($now->id !== $r->remote_id) {
                    throw new Gone; // another one has its name now
                }
                $r->missing_at = null;
                $new = $r->asked_at === null || $now->pushed === null || $now->pushed->gt($r->asked_at);
                $r->fill(['path' => $now->path, 'about' => $now->about, 'language' => $now->language, 'copy' => $now->copy, 'pushed_at' => $now->pushed, 'seen_at' => now()]);
                if ($new && ! $r->own) {
                    [$mine, $all] = $at->share($account->name, $now->path);
                    $r->fill(['changes' => $mine, 'role' => $mine * 2 > $all ? Repository::MADE : ($mine > 0 ? Repository::HELPS : null)]);
                }
            }
            if ($new) {
                $r->languages = $at->languages($r->path);
                $r->versions = self::merge($at->versions($r->path), $r->versions ?? []);
            }
            $r->asked_at = now();
            $r->fails = 0;
            $r->save();
        } catch (Gone) {
            $since = $r->refresh()->missing_at;
            $since !== null && $since->lt(now()->subDays(self::MISSES)) ? $r->delete() : $r->update(['missing_at' => $since ?? now(), 'asked_at' => now()]);
        } catch (NoAnswer $e) {
            Repository::query()->whereKey($r->id)->increment('fails');
            throw $e;
        }

        return true;
    }

    /**
     * The feed only has the last ten. The ones we've seen before stay.
     *
     * @param  list<array{0: string, 1: string}>  $new
     * @param  list<array{0: string, 1: string}>  $old
     * @return list<array{0: string, 1: string}>
     */
    private static function merge(array $new, array $old): array
    {
        if (count($new) < 10) {
            return $new;
        }
        $end = $new[count($new) - 1][1];

        return array_slice([...$new, ...array_values(array_filter($old, fn (array $v): bool => $v[1] < $end))], 0, 40); // one that's missing among the ten was taken back
    }

    private function year(Account $account, int $most): bool
    {
        $at = $account->asks();

        return match (true) {
            $at instanceof SearchesWork => $this->searched($account, $at, $most),
            $at instanceof TellsPushes => $this->pushed($account, $at, min(self::STEP, 3 * $most)),
            default => false,
        };
    }

    /** A year from what was pushed: a day of the server's after the other, from today back. A day of ours is complete when the ones beside it are read, too. */
    private function pushed(Account $account, TellsPushes $at, int $most): bool
    {
        $today = gmdate('Y-m-d', now()->getTimestamp());
        if ($account->fill_at === null) {
            if ($account->filled && $account->counted !== Year::read($account->id)?->mark()) { // counted in another way: by 0.1.0, after going back to it
                DB::table('forumwright_projects_years')->where('account_id', $account->id)->delete();
                $account->filled = false;
            }
            $since = Year::back($account->day('swept_on') ?? $today, 3); // from the day the last one began: it can have taken long
            $account->fill(['fill_to' => Year::back($today, -1), 'fill_at' => self::noon(Year::back($today, -1)), 'fill_part' => [], 'fill_from' => max(Year::back($today, Year::DAYS - 1), $account->filled ? $since : ''), 'swept_on' => $today]);
        }
        [$to, $from, $part, $day] = [(string) $account->day('fill_to'), (string) $account->day('fill_from'), $account->fill_part ?? [], (string) $account->fill_at?->utc()->format('Y-m-d')];
        $end = Year::back($from, 2);
        $zone = new DateTimeZone($this->zones->of($account->user));
        [$day, $why] = $this->days($account, $at, 'year', $day, $end, $most, function (string $day, Pushes $of) use (&$part, $zone): void {
            foreach ($of->changes(true) as [, $when, $n]) {
                $its = (new DateTimeImmutable('@'.$when))->setTimezone($zone)->format('Y-m-d');
                $part[$its] = ($part[$its] ?? 0) + $n;
            }
        });
        $down = $day < $end ? $from : max($from, Year::back($day, -3)); // everything the server has after $day is known
        $this->write($account, $down, $to, $part, $day < $end);
        $account->counted = Year::read($account->id)?->mark();
        $day < $end ?: $account->fill_at = self::noon($day);
        if ($why instanceof Gone && $account->fails >= self::FAILS) { // it has no such list: then there's no year to read for now. The next round begins where this one did
            $account->fill(['fill_to' => null, 'fill_from' => null, 'fill_at' => null, 'fill_part' => null, 'filled' => true, 'skipped' => true, 'stage' => 'work', 'swept_on' => Year::back($from, -3)]);
        } elseif ($why !== null) {
            throw $why;
        }

        return true;
    }

    /**
     * Days of the server's, the newest first, as far as the questions go. What's been read before something goes wrong stays.
     *
     * @param  \Closure(string, Pushes|null): void  $each  a day that's complete, and what was pushed on it
     * @return array{0: string, 1: Wait|Gone|Refused|NoAnswer|null} where to go on, a day before $end when that's all, and what went wrong
     */
    private function days(Account $account, TellsPushes $at, string $for, string $day, string $end, int $most, \Closure $each, bool $quiet = false): array
    {
        $busy = $at->busy($account->name);
        $aside = null;
        for (; $day >= $end; $day = Year::back($day, 1)) {
            if ($busy !== null && ! isset($busy[$day])) {
                $quiet && $each($day, null);

                continue;
            }
            try {
                [$sofar, $most] = $this->day($account, $at, $day, $for, $most);
            } catch (Wait|Gone|Refused|NoAnswer $e) {
                if ($aside === null && $e instanceof NoAnswer && $account->fails >= self::FAILS) {
                    $aside = $day; // is it only this one? The day before will tell

                    continue;
                }

                return [$aside ?? $day, $e];
            }
            if ($aside !== null) { // it is: that one counts for nothing, and the rest goes on
                [$account->skipped, $aside] = [true, null];
            }
            if ($sofar === null) {
                break;
            }
            $each($day, $sofar);
        }
        $account->skipped = $account->skipped || $aside !== null;

        return [$day, null];
    }

    /**
     * One of the server's days, or as much of it as there are questions left.
     *
     * @return array{0: Pushes|null, 1: int} null when there's more of it: the next step goes on there
     */
    private function day(Account $account, TellsPushes $at, string $day, string $for, int $most): array
    {
        $sofar = Pushes::on($day, $for, $account->feed);
        if ($most < 1) {
            return [null, 0];
        }
        $page = $sofar->page;
        if ($account->trouble === 'silent') {
            $sofar->smaller();
        }
        $all = $at->pushed($account->name, $day, $sofar, $most);
        $account->feed = $all ? null : $sofar->keep();

        return [$all ? $sofar : null, $all ? $most - max(1, $sofar->page - $page) : 0];
    }

    private static function noon(string $day): Carbon
    {
        return Carbon::parse($day.' 12:00:00', 'UTC');
    }

    /**
     * Days go into the year once they're complete. Until then they're kept beside it, and a run that's cut off counts nothing twice.
     *
     * @param  array<string, int>  $part
     */
    private function write(Account $account, string $down, string $to, array $part, bool $end): void
    {
        if ($down <= $to) {
            DB::transaction(fn () => (Year::read($account->id) ?? Year::of($to))->with($down, $to, $part)->keep($account));
        }
        $account->fill($end ? ['fill_to' => null, 'fill_from' => null, 'fill_at' => null, 'fill_part' => null, 'filled' => true, 'stage' => 'work']
            : ['fill_to' => min($to, Year::back($down, 1)), 'fill_part' => array_filter($part, fn (string $day): bool => $day < $down, ARRAY_FILTER_USE_KEY)]);
    }

    private function searched(Account $account, SearchesWork $at, int $most): bool
    {
        $today = gmdate('Y-m-d', now()->getTimestamp());
        if ($account->fill_at === null) {
            $sweep = $account->filled && ($account->swept_on === null || $account->day('swept_on') <= Year::back($today, 7));
            $since = $account->looked_at === null ? $today : Year::back($account->looked_at->utc()->format('Y-m-d'), 7); // after a long break, everything since then
            $account->fill([
                'fill_to' => Year::back($today, -1), 'fill_at' => now()->utc()->addDay()->endOfDay(), 'fill_part' => [], // it's tomorrow already for some
                'fill_from' => ! $account->filled ? Year::back($today, Year::DAYS - 1) : max(Year::back($today, Year::DAYS - 1), min($since, Year::back($today, $sweep ? 35 : 7))),
            ]);
            if ($sweep || ! $account->filled) {
                $account->swept_on = $today;
            }
        }
        [$to, $from] = [(string) $account->day('fill_to'), (string) $account->day('fill_from')];
        try {
            $filled = $at->fill((string) $account->remote_id, $account->name, (int) $account->fill_at?->getTimestamp(), $from, $most, $account->trouble === 'silent' ? $account->fails : 0);
        } catch (Renamed $e) {
            $account->name = $e->name;

            return true;
        }
        if ($filled->at === $account->fill_at?->getTimestamp()) {
            return false; // it needs a run of its own
        }
        $part = $account->fill_part ?? [];
        foreach ($filled->days as $day => $n) {
            $part[$day] = ($part[$day] ?? 0) + $n;
        }
        $down = $filled->at === null ? $from : max($from, Filled::whole($filled->at));
        $this->note($account, array_values($filled->projects), false); // first, while the account isn't marked as read: that's when what we've come across counts
        $this->write($account, $down, $to, $part, $filled->at === null);
        $filled->at === null ?: $account->fill_at = Carbon::createFromTimestamp($filled->at, 'UTC');

        return true;
    }

    /** Private projects that count for one that's shown: a few days in each step, from today back to where they began. Each day is replaced, never added to. */
    private function work(Account $account): bool
    {
        $for = Repository::query()->where('user_id', $account->user_id)->where('work_account', $account->id)->get();
        $at = $account->asks();
        $today = gmdate('Y-m-d', now()->getTimestamp());
        if ($for->isEmpty() || ! $at instanceof TakesKey || $account->secret === null) {
            $account->fill(['work_to' => null, 'work_from' => null, 'stage' => 'rest']);

            return true;
        }
        if ($account->work_to === null || $account->work_from === null) {
            $new = $for->filter(fn (Repository $r): bool => ! $r->work_done || $r->work_rule < self::RULE)->map(fn (Repository $r): string => Year::back(substr((string) $r->work_since, 0, 10), 1));
            $since = $account->looked_at === null ? $today : $account->looked_at->utc()->format('Y-m-d');
            $account->fill(['work_to' => Year::back($today, -1), 'work_from' => max(Year::back($today, Year::DAYS - 1), min(Year::back($since, 2), $new->min() ?? $today))]);
        }
        [$day, $from] = [(string) $account->day('work_to'), (string) $account->day('work_from')];
        [$day, $why] = $this->days($account, $at, 'work', $day, $from, self::STEP, function (string $day, ?Pushes $of) use ($for): void {
            $has = [];
            foreach ($of?->changes(false) ?? [] as [$project, , $n]) {
                $has[$project] = ($has[$project] ?? 0) + $n;
            }
            foreach ($for as $r) {
                $r->work = ($r->work === null ? Year::of($day) : Year::unpack($r->work))->with($day, $day, [$day => $has[(int) $r->work_id] ?? 0])->pack();
            }
        }, true);
        $done = $day < $from;
        foreach ($for as $r) { // only when it's still the same one: they can change it while we ask
            Repository::query()->whereKey($r->id)->where('work_account', $r->work_account)->where('work_id', $r->work_id)->update(['work' => $r->work] + ($done ? ['work_done' => true, 'work_rule' => self::RULE] : []));
        }
        $account->fill($done ? ['work_to' => null, 'work_from' => null, 'stage' => 'rest'] : ['work_to' => $day]);

        return $why === null ? true : throw $why;
    }

    private function rest(Account $account): bool
    {
        $but = Repository::query()->where('account_id', $account->id)->where('own', false)->where('role', Repository::MADE)->where('shown', true)->pluck('path')->map(fn (string $p): string => explode('/', $p, 2)[0])->unique()->values()->all();
        $new = Repository::query()->where('account_id', $account->id)->where('shown', true)->whereNull('asked_at')->where('fails', '<', self::FAILS)->exists(); // picked while we were reading
        $account->fill(['elsewhere' => $account->asks()->elsewhere($account->name, Year::back(gmdate('Y-m-d', now()->getTimestamp()), 364), $but), 'stage' => null, 'looked_at' => $account->skipped ? $account->looked_at : ($account->round_at ?? now()), 'next_at' => $this->next($account)]);
        if ($new) {
            $account->stage = 'details';
        }

        return true;
    }

    /**
     * Writes down projects we've heard of.
     *
     * @param  list<array{0: Found, 1: int}>  $heard  each with how many of their changes we've just seen in it
     */
    private function note(Account $account, array $heard, bool $own): void
    {
        $there = Repository::query()->where('account_id', $account->id)->whereIn('remote_id', array_map(fn (array $h): string => $h[0]->id, $heard))->get()->keyBy('remote_id');
        $new = [];
        foreach ($heard as [$f, $n]) {
            $mine = $own || strcasecmp(explode('/', $f->path, 2)[0], $account->name) === 0;
            $r = $there[$f->id] ?? null;
            if ($r === null) {
                $new[$f->id] = ['account_id' => $account->id, 'user_id' => $account->user_id, 'remote_id' => $f->id, 'path' => $f->path, 'about' => $f->about, 'language' => $f->language, 'own' => $mine, 'copy' => $f->copy, 'changes' => $n, 'shown' => false, 'place' => 0, 'pushed_at' => $f->pushed, 'seen_at' => now()];

                continue;
            }
            $r->fill(['path' => $f->path, 'about' => $f->about, 'copy' => $f->copy, 'own' => $mine, 'seen_at' => now(), 'missing_at' => null] + ($own ? ['language' => $f->language, 'pushed_at' => $f->pushed] : []));
            if (! $account->filled && $r->asked_at === null) { // until we've asked for the exact number, what we've come across
                $r->changes += $n;
            }
            $r->save();
        }
        foreach (array_chunk(array_values($new), 100) as $rows) {
            DB::transaction(fn () => DB::table('forumwright_projects_repositories')->insertOrIgnore($rows));
        }
    }

    /** The eight they've been busiest with lately. A choice they've already made stays. */
    private function suggest(Account $account): void
    {
        if (Repository::query()->where('user_id', $account->user_id)->where('shown', true)->exists() || Member::query()->whereKey($account->user_id)->where('open', true)->exists()) {
            return; // nothing gets on a page that others see already before its member has looked at it
        }
        $all = Repository::query()->where('account_id', $account->id)->orderByDesc('changes')->orderByRaw('case when pushed_at is null then 1 else 0 end')->orderByDesc('pushed_at')->orderBy('id')->limit(60)->get();
        $pick = $all->filter(fn (Repository $r): bool => ! $r->copy && ! str_starts_with($r->folder(), '.') && strcasecmp($r->folder(), $account->name) !== 0)->take(8)->values();
        foreach ($pick as $i => $r) {
            $r->update(['shown' => true, 'place' => $i + 1]);
        }
    }
}
