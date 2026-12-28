<?php

namespace Forumwright\Projects;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Sleep;

/**
 * How much a service still lets us ask. Without a key GitHub answers 60 questions an hour for the whole address of a site, and
 * Forumwright's own extension manager downloads from the same place: so a part of them is left alone.
 */
final class Pace
{
    /** Questions of this run. */
    private float $asked = 0;

    /** In the background there's a second between two questions: GitHub asks for that, and stops who doesn't listen. */
    private bool $calm = false;

    private float $last = 0;

    /** Whose questions these are. */
    private ?int $member = null;

    /** Before the name of a server that isn't GitHub: it has no limit we know of, but it can be away. */
    public const HOST = 'host:';

    /** Of a limit everybody here shares, one member uses this many in an hour, whatever they do: connect, disconnect, switch things on and off. */
    public const EACH = 20;

    /** The background leaves a few for somebody who's just connecting. */
    private const NEW = 5;

    public function __construct(private readonly Cache $cache) {}

    public function whose(int $member): void
    {
        $this->member = $member;
    }

    public function begin(): void
    {
        $this->asked = 0;
        $this->calm = true;
    }

    /** How many this run may still ask. */
    public function left(): int
    {
        return max(0, (int) floor(Round::QUESTIONS - $this->asked + .001));
    }

    /**
     * @param  int  $leave  of a shared limit, how many stay for others
     * @param  float  $cost  a run may ask six that cost one
     *
     * @throws Wait|NoAnswer
     */
    public function before(string $what, int $leave = 0, float $cost = 1): void
    {
        if ((int) $this->cache->get($this->name($what).':away', 0) > now()->getTimestamp()) {
            throw new NoAnswer; // it wasn't there a moment ago: that costs ten seconds each time, and others are waiting
        }
        $now = $this->now($what);
        if ($now !== null && $now['left'] <= $leave + ($leave > 0 && $this->calm ? self::NEW : 0) && $now['until'] > now()->getTimestamp()) {
            throw new Wait($now['until'] + random_int(1, 20)); // everybody comes back at that second
        }
        if ($leave > 0 && $this->member !== null) {
            $this->spend($this->member);
        }
        $this->asked += $cost;
        $since = microtime(true) - $this->last;
        if ($this->calm && $since < 1) {
            Sleep::for((int) ((1 - $since) * 1e6))->microseconds();
        }
        $this->last = microtime(true);
    }

    /** @throws Wait */
    private function spend(int $member): void
    {
        $spent = $this->cache->get($name = 'forumwright-projects:spent:'.$member);
        [$n, $until] = is_array($spent) && ($spent[1] ?? 0) > now()->getTimestamp() ? $spent : [0, now()->getTimestamp() + 3600];
        if ($n >= self::EACH) {
            throw new Wait($until + random_int(1, 20), true);
        }
        $this->cache->put($name, [$n + 1, $until], $until - now()->getTimestamp());
    }

    /** Twice in a row nobody was there: everybody leaves it alone for a minute, then two, up to a quarter of an hour. */
    private function away(string $what, Answer $answer): void
    {
        [$quiet, $away] = [$this->name($what).':quiet', $this->name($what).':away'];
        if ($answer->status !== 0 && $answer->status < 500) {
            $this->cache->forget($quiet);
            $this->cache->forget($away);

            return;
        }
        $n = min(9, (int) $this->cache->get($quiet, 0)) + 1;
        $this->cache->put($quiet, $n, 3600);
        if ($n > 1) {
            $wait = min(900, 60 * 2 ** ($n - 2));
            $this->cache->put($away, now()->getTimestamp() + $wait, $wait);
        }
    }

    /** Until when a server is left alone because it wasn't there. */
    public function awayUntil(string $host): ?int
    {
        $until = (int) $this->cache->get($this->name(self::HOST.$host).':away', 0);

        return $until > now()->getTimestamp() ? $until : null;
    }

    /** @throws Wait when the answer is "not now" */
    public function after(string $what, Answer $answer): void
    {
        if (str_starts_with($what, self::HOST)) {
            $this->away($what, $answer);
        }
        $limit = $answer->number('x-ratelimit-limit');
        $left = $answer->number('x-ratelimit-remaining');
        $until = min($answer->number('x-ratelimit-reset') ?? 0, now()->getTimestamp() + 2 * 3600); // a clock that's wrong doesn't stop us for days
        if ($limit !== null && $left !== null && $until > now()->getTimestamp()) {
            $this->cache->put($this->name($what), ['limit' => $limit, 'left' => $left, 'until' => $until], $until - now()->getTimestamp());
        }
        if ($answer->status === 429 || ($answer->status === 403 && ($left === 0 || $answer->number('retry-after') !== null))) {
            $wait = min(2 * 3600, max($answer->number('retry-after') ?? 0, $left === 0 ? $until - now()->getTimestamp() : 0, 60));
            $this->stop($what, $limit ?? 0, $wait);
        }
        $strikes = $this->name($what).':strikes';
        if ($answer->status === 403 && str_contains($answer->body, 'secondary rate limit')) { // too much in too short a time, whatever is left of the hour
            $n = min(6, (int) $this->cache->get($strikes, 0));
            $this->cache->put($strikes, $n + 1, 6 * 3600);
            $this->stop($what, $limit ?? 0, 60 * 2 ** $n); // a minute, two, four … an hour
        }
        if ($answer->ok()) {
            $this->cache->forget($strikes);
        }
    }

    /** @throws Wait */
    private function stop(string $what, int $limit, int $seconds): never
    {
        $until = now()->getTimestamp() + $seconds;
        $this->cache->put($this->name($what), ['limit' => $limit, 'left' => 0, 'until' => $until], $seconds);
        throw new Wait($until + random_int(1, 20));
    }

    /** @return array{limit: int, left: int, until: int}|null null when nobody has asked lately */
    public function now(string $what): ?array
    {
        $said = $this->cache->get($this->name($what));

        return is_array($said) && isset($said['limit'], $said['left'], $said['until']) ? $said : null;
    }

    private function name(string $what): string
    {
        return 'forumwright-projects:pace:'.$what;
    }
}
