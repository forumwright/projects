<?php

namespace Forumwright\Projects;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** What one viewer may see of one member's work. There's nothing in it that isn't meant for them. */
final readonly class Code
{
    /**
     * @param  Collection<int, Account>  $accounts
     * @param  Collection<int, Repository>  $projects  only the shown ones, in the member's own order
     */
    public function __construct(public Collection $accounts, public Year $year, public Collection $projects, public string $today, public bool $indexed) {}

    public function changes(): int
    {
        $since = $this->readingSince(); // until all of it is read, only the days that are drawn

        return $since === null ? $this->year->total($this->today) : $this->year->since($this->today, max(1, 1 + (int) round((strtotime($this->today) - (int) strtotime($since)) / 86400)));
    }

    /** Changes in other people's projects. */
    public function elsewhere(): int
    {
        return min($this->changes(), (int) $this->accounts->max('elsewhere'));
    }

    /** The year isn't read to its end yet: the day we've come to. */
    public function readingSince(): ?string
    {
        $days = $this->accounts->reject(fn (Account $a): bool => $a->filled)->map(fn (Account $a): string => $a->day('fill_to') === null ? $this->today : Year::back((string) $a->day('fill_to'), -1));

        return $days->isEmpty() ? null : min($this->today, (string) $days->max());
    }

    /** How much of the year has been read, in percent. */
    public function readSoFar(): int
    {
        $since = $this->readingSince();

        return $since === null ? 100 : (int) min(99, max(2, round((strtotime($this->today) - (int) strtotime($since)) / 864 / Year::DAYS)));
    }

    /** @return array{0: string, 1: int}|null the busiest month and its changes, once there's something to compare */
    public function busiest(): ?array
    {
        $months = array_filter($this->year->months($this->today));
        if (count($months) < 2) {
            return null;
        }
        arsort($months);

        return [(string) array_key_first($months), reset($months)];
    }

    /**
     * What they've released, the newest first. A version of a project they only help with isn't theirs.
     *
     * @return list<array{project: Repository, name: string, at: Carbon}>
     */
    public function versions(): array
    {
        $out = [];
        foreach ($this->projects->filter(self::theirs(...)) as $p) {
            foreach ($p->versions ?? [] as [$name, $at]) {
                $out[] = ['project' => $p, 'name' => $name, 'at' => Carbon::parse($at)];
            }
        }
        usort($out, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return $out;
    }

    /**
     * One for each project, its newest: six rows are six projects, however often one of them brings something new.
     *
     * @return list<array{project: Repository, name: string, at: Carbon}>
     */
    public function newest(int $most): array
    {
        $out = [];
        foreach ($this->versions() as $v) {
            $out[$v['project']->id] ??= $v;
        }

        return array_slice(array_values($out), 0, $most);
    }

    /**
     * For the card: the newest version of each project, in the member's order.
     *
     * @return list<array{project: Repository, name: string, at: Carbon}>
     */
    public function first(int $most): array
    {
        return $this->projects->filter(fn (Repository $p): bool => self::theirs($p) && ($p->versions ?? []) !== [])->take($most)
            ->map(fn (Repository $p): array => ['project' => $p, 'name' => $p->versions[0][0], 'at' => Carbon::parse($p->versions[0][1])])->values()->all();
    }

    private static function theirs(Repository $p): bool
    {
        return $p->part() === Repository::MADE;
    }

    public function versionsIn(int $days): int
    {
        $since = now()->subDays($days);

        return count(array_filter($this->versions(), fn (array $v): bool => $v['at']->gte($since)));
    }

    /** @return array{0: list<array{0: string|null, 1: int}>, 1: int} the biggest five and the rest (null) in percent of what they made themselves, and how many there are in all */
    public function languages(): array
    {
        $sizes = [];
        $made = $this->projects->filter(self::theirs(...));
        foreach ($made->isEmpty() ? $this->projects : $made as $p) {
            foreach ($p->languages ?? [] as $name => $size) {
                $sizes[$name] = ($sizes[$name] ?? 0) + (int) $size;
            }
        }
        arsort($sizes);
        $all = array_sum($sizes);
        if ($all === 0) {
            return [[], 0];
        }
        $top = array_slice($sizes, 0, count($sizes) === 6 ? 6 : 5, true); // nobody needs "Other" for a single one
        $out = [];
        foreach ($top as $name => $size) {
            $out[] = [(string) $name, (int) round(100 * $size / $all)];
        }
        if (count($sizes) > count($top)) {
            $out[] = [null, max(0, 100 - array_sum(array_column($out, 1)))];
        }

        return [$out, count($sizes)];
    }
}
