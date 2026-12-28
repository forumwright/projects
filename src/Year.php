<?php

namespace Forumwright\Projects;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** One number for each day, the newest first. Kept in one small row, because a profile reads all of it and nothing else does. */
final class Year
{
    /** 53 weeks, so that the first one is a whole one. */
    public const DAYS = 371;

    /** @param  list<int>  $days */
    private function __construct(public readonly string $last, private array $days) {}

    /** @param  list<int>  $days  the newest first */
    public static function of(string $last, array $days = []): self
    {
        preg_match('~^\d{4}-\d\d-\d\d$~D', $last) || throw new InvalidArgumentException($last);

        return new self($last, array_slice(array_map(fn (mixed $n): int => max(0, (int) $n), $days), 0, self::DAYS));
    }

    public static function read(int $account): ?self
    {
        $row = DB::table('forumwright_projects_years')->where('account_id', $account)->first(['last_on', 'days']);

        return $row === null ? null : self::from($row);
    }

    public static function from(object $row): self
    {
        return self::of(substr((string) $row->last_on, 0, 10), $row->days === '' ? [] : array_map(intval(...), explode(',', (string) $row->days)));
    }

    /** Whether it's still the same one. */
    public function mark(): string
    {
        return substr(sha1($this->pack()), 0, 16);
    }

    public function pack(): string
    {
        return $this->last.'|'.implode(',', $this->days);
    }

    public static function unpack(string $said): self
    {
        [$last, $days] = explode('|', $said, 2);

        return self::from((object) ['last_on' => $last, 'days' => $days]);
    }

    public function keep(Account $account): void
    {
        DB::table('forumwright_projects_years')->updateOrInsert(['account_id' => $account->id], ['user_id' => $account->user_id, 'last_on' => $this->last, 'days' => implode(',', $this->days)]);
    }

    /** @return array<string, int> day => changes, without the empty ones, the newest first */
    public function all(): array
    {
        $out = [];
        foreach ($this->days as $i => $n) {
            $n === 0 ?: $out[self::back($this->last, $i)] = $n;
        }

        return $out;
    }

    public function at(string $day): int
    {
        return $this->days[self::between($day, $this->last)] ?? 0;
    }

    /**
     * These days as they are now: what was there for them before is replaced, so reading them twice changes nothing.
     *
     * @param  array<string, int>  $days
     */
    public function with(string $from, string $to, array $days): self
    {
        $last = max($this->last, $to);
        $out = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $day = self::back($last, $i);
            $out[] = $day >= $from && $day <= $to ? max(0, $days[$day] ?? 0) : $this->at($day);
        }

        return new self($last, $out);
    }

    /** Two services: each day takes the busier one. Work that's pushed to both counts once, and nobody is made busier than they were. */
    public function busier(self $other): self
    {
        $last = max($this->last, $other->last);

        return new self($last, array_map(fn (int $i): int => max($this->at($day = self::back($last, $i)), $other->at($day)), range(0, self::DAYS - 1)));
    }

    /** Changes in the 365 days that end on this one. */
    public function total(string $today): int
    {
        return $this->since($today, 365);
    }

    public function since(string $today, int $days): int
    {
        $n = 0;
        for ($i = 0; $i < $days; $i++) {
            $n += $this->at(self::back($today, $i));
        }

        return $n;
    }

    /** @return array<string, int> month such as 2026-11 => changes, the oldest first, for the 365 days that end on this one */
    public function months(string $today): array
    {
        $out = [];
        for ($i = 364; $i >= 0; $i--) {
            $day = self::back($today, $i);
            $out[$m = substr($day, 0, 7)] = ($out[$m] ?? 0) + $this->at($day);
        }

        return $out;
    }

    /**
     * Whole weeks up to this day, for the squares: each day with a level from 0 to 4. The levels are this person's own quarters, so
     * a quiet year has dark squares, too.
     *
     * @return list<array{0: string, 1: int, 2: int}> day, changes, level
     */
    public function squares(string $today, int $weeks): array
    {
        $first = self::back($today, (int) gmdate('w', self::time($today)) + 7 * ($weeks - 1)); // a Sunday
        $busy = array_values(array_filter($this->days));
        sort($busy);
        $quarter = fn (int $q): int => $busy === [] ? 0 : $busy[(int) floor((count($busy) - 1) * $q / 4)];
        [$a, $b, $c] = [$quarter(1), $quarter(2), $quarter(3)];
        $out = [];
        for ($day = $first; $day <= $today; $day = self::back($day, -1)) {
            $n = $this->at($day);
            $out[] = [$day, $n, match (true) { $n === 0 => 0, $n <= $a => 1, $n <= $b => 2, $n <= $c => 3, default => 4 }];
        }

        return $out;
    }

    public static function back(string $day, int $by): string
    {
        return gmdate('Y-m-d', self::time($day) - $by * 86400);
    }

    /** Days from one to the other, below zero when the first is the later one. */
    private static function between(string $a, string $b): int
    {
        return intdiv(self::time($b) - self::time($a), 86400);
    }

    private static function time(string $day): int
    {
        return (int) gmmktime(0, 0, 0, (int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4));
    }
}
