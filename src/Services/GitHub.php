<?php

namespace Forumwright\Projects\Services;

use Forumwright\Projects\Answer;
use Forumwright\Projects\Ask;
use Forumwright\Projects\Filled;
use Forumwright\Projects\Found;
use Forumwright\Projects\Gone;
use Forumwright\Projects\NoAnswer;
use Forumwright\Projects\Pace;
use Forumwright\Projects\Person;
use Forumwright\Projects\Renamed;
use Forumwright\Projects\Round;
use Forumwright\Projects\Service;
use Forumwright\Projects\Text;
use Forumwright\Projects\Wait;
use Illuminate\Support\Carbon;
use Throwable;

/** GitHub, through its public API and without a key. Its web pages aren't read: that's against its rules. */
final class GitHub implements Service
{
    /** Questions an hour that stay for others on this address, such as Forumwright's own installs. */
    public const LEAVE = 25;

    private const API = 'https://api.github.com';

    private const PAGE = 100;

    /** The search never gives more than a thousand for one question. */
    private const PAGES = 10;

    private const NAME = '[A-Za-z0-9](?:[A-Za-z0-9_-]{0,38})';

    public function __construct(private readonly Ask $ask, private readonly Pace $pace) {}

    public function key(): string
    {
        return 'github';
    }

    public function label(): string
    {
        return 'GitHub';
    }

    public function sign(): string
    {
        return 'Gi';
    }

    public function nameIn(string $said): ?string
    {
        return preg_match('~^(?:(?:https?://)?(?:www\.)?github\.com/|@)?('.self::NAME.')/?(?:[?#].*)?$~iD', trim($said), $m) ? $m[1] : null;
    }

    public function profile(string $name): string
    {
        return 'https://github.com/'.rawurlencode($name);
    }

    public function url(string $path): string
    {
        return 'https://github.com/'.implode('/', array_map(rawurlencode(...), explode('/', $path, 2)));
    }

    public function person(string $name): Person
    {
        return $this->who('/users/'.rawurlencode($name));
    }

    public function again(string $id, string $name): Person
    {
        return $this->who('/user/'.rawurlencode($id));
    }

    /** Nobody's key is needed here. */
    public function as(#[\SensitiveParameter] ?string $key): self
    {
        return $this;
    }

    public function wholeYear(): bool
    {
        return false;
    }

    private function who(string $path): Person
    {
        $said = $this->core($path);
        if (! is_int($said['id'] ?? null) || ! is_string($said['login'] ?? null) || ! preg_match('~^'.self::NAME.'$~D', $said['login'])) {
            throw new NoAnswer;
        }

        return new Person((string) $said['id'], $said['login'], array_values(array_filter([$said['blog'] ?? null, $said['bio'] ?? null], is_string(...))), ($said['type'] ?? 'User') === 'User');
    }

    public function projects(string $name, int $page): array
    {
        $said = $this->core('/users/'.rawurlencode($name).'/repos?per_page='.self::PAGE.'&type=owner&sort=pushed&page='.$page);

        return [array_values(array_filter(array_map(self::found(...), $said))), count($said) >= self::PAGE];
    }

    public function project(string $path): Found
    {
        return self::found($this->core('/repos/'.self::path($path))) ?? throw new Gone;
    }

    public function languages(string $path): array
    {
        $out = [];
        foreach ($this->core('/repos/'.self::path($path).'/languages') as $name => $size) {
            $name = Text::line($name, 40);
            if ($name !== null && is_int($size) && $size > 0) {
                $out[$name] = $size;
            }
        }
        arsort($out);

        return array_slice($out, 0, 12, true);
    }

    /** From the feed: it has plain tags, too, which the list of releases doesn't, and it's outside the 60 questions. */
    public function versions(string $path): array
    {
        $this->pace->before('github:feed');
        $answer = $this->ask->get('https://github.com/'.self::path($path).'/releases.atom', ['Accept' => 'application/atom+xml']);
        $this->pace->after('github:feed', $answer);
        $out = [];
        foreach (array_slice(explode('<entry>', self::good($answer)->body), 1) as $entry) { // what somebody wrote comes behind these two, and escaped
            if (preg_match('~^\s*<id>[^<]*?Repository/\d+/([^<]+)</id>\s*<updated>([^<]+)</updated>~', $entry, $m) && ($at = self::moment($m[2])) !== null) {
                $name = Text::line(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1), 60);
                $name === null ?: $out[] = [(string) preg_replace('/^v(?=\d)/i', '', $name), $at->toIso8601String()];
            }
        }
        usort($out, fn (array $a, array $b): int => strcmp($b[1], $a[1]));

        return $out;
    }

    public function share(string $name, string $path): array
    {
        return [$this->count("author:{$name} repo:".self::path($path)), $this->count('author-date:>=1990-01-01 repo:'.self::path($path))];
    }

    public function elsewhere(string $name, string $from, array $but): int
    {
        return $this->count("author:{$name} author-date:>={$from}".implode('', array_map(fn (string $o): string => ' -user:'.$o, [$name, ...array_slice($but, 0, 5)])));
    }

    /**
     * Commits of theirs, the newest first. Each counts for its author's own day, wherever that was. The search goes by the moment, to
     * the second, so the next run begins exactly where this one ends. The last second of a run is left for the next: more could have
     * happened in it than its page holds.
     */
    public function fill(string $id, string $name, int $at, string $from, int $most, int $fails, string $zone): Filled
    {
        $size = $fails === 0 ? self::PAGE : 20; // somebody's endless commit message can make a page too big for us
        $found = []; // sha => moment, day and project
        $asks = "author:{$name} author-date:".self::shift($from, -1).'..'.gmdate('Y-m-d\TH:i:s\Z', $at);
        $oldest = $at;
        for ($page = 1; $page <= min($most, self::PAGES); $page++) {
            try {
                $said = $this->search($asks, $size, $page);
                if ($said === null) { // it doesn't know that name (anymore), or there's nothing it may search
                    $now = $this->again($id, $name)->name;
                    $now === $name || throw new Renamed($now);
                }
                $items = is_array($said['items'] ?? null) ? $said['items'] : [];
                // "Incomplete" on a full page says little. A short one would end the year here, so that one has to be right.
                if ($fails < 3 && ($said['incomplete_results'] ?? false) === true && count($items) < $size) {
                    throw new NoAnswer;
                }
            } catch (NoAnswer|Wait $e) {
                if ($page === 1) {
                    throw $e;
                }
                break; // the pages before this one are good
            }
            foreach ($items as $item) {
                $date = $item['commit']['author']['date'] ?? null;
                $when = self::moment($date)?->getTimestamp();
                $sha = $item['sha'] ?? null;
                if ($when === null || ! is_string($sha)) {
                    continue;
                }
                $oldest = min($oldest, $when);
                $where = self::found($item['repository'] ?? null);
                if (! isset($found[$sha]) && $where !== null) { // the same one can be in a second copy of the project, and one that isn't public counts for nothing
                    $found[$sha] = [$when, substr((string) $date, 0, 10), $where];
                }
            }
            if (count($items) < $size) {
                return self::filled($found, $from, null);
            }
        }
        if (array_filter($found, fn (array $f): bool => $f[0] > $oldest) === []) {
            // All in a single second, made by a program: a whole run's worth has to do. With less than that, the next run tries.
            return $most < Round::QUESTIONS ? new Filled([], $at) : self::filled($found, $from, $oldest - 1);
        }

        return self::filled($found, $from, $oldest);
    }

    /** @param  array<string, array{int, string, Found}>  $found */
    private static function filled(array $found, string $from, ?int $at): Filled
    {
        [$days, $projects] = [[], []];
        foreach ($found as [$when, $day, $where]) {
            if ($day >= $from && ($at === null || $when > $at)) {
                $days[$day] = ($days[$day] ?? 0) + 1;
                $projects[$where->path] = [$where, ($projects[$where->path][1] ?? 0) + 1];
            }
        }

        return new Filled($days, $at, $projects);
    }

    private function count(string $asks): int
    {
        $n = ($this->search($asks, 1, 1) ?? ['total_count' => 0])['total_count'] ?? null;

        return is_int($n) ? max(0, $n) : throw new NoAnswer;
    }

    /** @return array<array-key, mixed>|null null when it doesn't search what this account did */
    private function search(string $asks, int $many, int $page): ?array
    {
        $this->pace->before('github:search');
        $answer = $this->ask->get(self::API.'/search/commits?'.http_build_query(['q' => $asks, 'sort' => 'author-date', 'order' => 'desc', 'per_page' => $many, 'page' => $page], '', '&', PHP_QUERY_RFC3986), self::accept());
        $this->pace->after('github:search', $answer);
        if ($answer->status === 422) {
            return null;
        }

        return self::good($answer)->json() ?? throw new NoAnswer;
    }

    /** @return array<array-key, mixed> */
    private function core(string $path): array
    {
        $this->pace->before('github:core', self::LEAVE);
        $answer = $this->ask->get(self::API.$path, self::accept());
        $this->pace->after('github:core', $answer);

        return self::good($answer)->json() ?? throw new NoAnswer;
    }

    /** @return array<string, string> */
    private static function accept(): array
    {
        return ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'];
    }

    private static function good(Answer $answer): Answer
    {
        return match (true) {
            $answer->ok() => $answer,
            in_array($answer->status, [404, 410, 451], true) => throw new Gone,
            default => throw new NoAnswer,
        };
    }

    private static function found(mixed $r): ?Found
    {
        if (! is_array($r) || ($r['private'] ?? true) !== false || ($r['visibility'] ?? 'public') !== 'public' || ! is_int($r['id'] ?? null) || ! is_string($r['full_name'] ?? null)) {
            return null;
        }
        try {
            $path = self::path($r['full_name']);
        } catch (Gone) {
            return null;
        }

        return new Found((string) $r['id'], $path, Text::line($r['description'] ?? null, 300), Text::line($r['language'] ?? null, 40), ($r['fork'] ?? false) === true, self::moment($r['pushed_at'] ?? null));
    }

    /** It goes into addresses, so nothing else gets through. */
    private static function path(string $path): string
    {
        return preg_match('~^'.self::NAME.'/(?!\.{1,2}$)[\w.-]{1,100}$~D', $path) ? $path : throw new Gone;
    }

    private static function moment(mixed $said): ?Carbon
    {
        try {
            $at = is_string($said) && preg_match('~^\d{4}-\d\d-\d\dT\d\d:\d\d~', $said) ? Carbon::parse($said)->utc() : null;

            return $at !== null && $at->year >= 1970 && $at->lt(now()->addDays(2)) ? $at : null; // a commit can have any date its author likes
        } catch (Throwable) {
            return null;
        }
    }

    private static function shift(string $day, int $by): string
    {
        return gmdate('Y-m-d', strtotime($day.' 00:00:00 UTC') + $by * 86400);
    }
}
