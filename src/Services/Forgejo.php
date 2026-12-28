<?php

namespace Forumwright\Projects\Services;

use DateTimeImmutable;
use DateTimeZone;
use Forumwright\Projects\Answer;
use Forumwright\Projects\Ask;
use Forumwright\Projects\Filled;
use Forumwright\Projects\Found;
use Forumwright\Projects\Gone;
use Forumwright\Projects\NoAnswer;
use Forumwright\Projects\Pace;
use Forumwright\Projects\Person;
use Forumwright\Projects\Refused;
use Forumwright\Projects\TakesKey;
use Forumwright\Projects\Text;
use Illuminate\Support\Carbon;
use SensitiveParameter;
use Throwable;

/**
 * Forgejo and Gitea, which speak the same language: Codeberg, and the servers an owner has named. Projects are always asked for
 * without the key. What needs one is private, so a private project can't even get here by mistake.
 */
final class Forgejo implements TakesKey
{
    private const PAGE = 50;

    /** Of one day's feed, or of the newest there is. */
    private const PAGES = 12;

    private const NAME = '[A-Za-z0-9](?:[A-Za-z0-9_.-]{0,99})';

    /**
     * One question for each kind of right to change something. None of them can do anything, whatever the key may: they're empty, or
     * about number 0. "Without the right for it" is the only good answer.
     */
    private const TRIES = [['POST', '/user/keys'], ['POST', '/user/repos'], ['POST', '/repos/migrate'], ['POST', '/orgs'], ['PATCH', '/repos/0/0/issues/0'], ['PATCH', '/notifications/threads/0'], ['DELETE', '/packages/0/none/0/0'], ['POST', '/admin/users']];

    /** The same for reading what's none of our business: code, packages, issues, messages. */
    private const READS = ['/user/repos?limit=1', '/packages/%s?limit=1', '/repos/issues/search?limit=1', '/notifications?limit=1', '/user/orgs?limit=1', '/admin/users?limit=1'];

    /** More on one day isn't a person's work. */
    private const BUSY = 10_000;

    public function __construct(private readonly Ask $ask, private readonly Pace $pace, public readonly string $host, private readonly string $label, public readonly string $kind = 'Forgejo', #[SensitiveParameter] private readonly ?string $secret = null) {}

    /** @return array<string, string> never the key, also when somebody looks into it for a mistake */
    public function __debugInfo(): array
    {
        return ['host' => $this->host];
    }

    public function key(): string
    {
        return $this->host;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function sign(): string
    {
        return $this->label === $this->host ? substr($this->kind, 0, 2) : substr($this->label, 0, 2);
    }

    public function as(#[SensitiveParameter] ?string $key): self
    {
        return new self($this->ask, $this->pace, $this->host, $this->label, $this->kind, $key);
    }

    public function wholeYear(): bool
    {
        return true;
    }

    public function nameIn(string $said): ?string
    {
        return preg_match('~^(?:(?:https?://)?'.preg_quote($this->host, '~').'/|@)?('.self::NAME.')/?(?:[?#].*)?$~iD', trim($said), $m) ? $m[1] : null;
    }

    public function profile(string $name): string
    {
        return 'https://'.$this->host.'/'.rawurlencode($name);
    }

    public function url(string $path): string
    {
        return 'https://'.$this->host.'/'.implode('/', array_map(rawurlencode(...), explode('/', $path, 2)));
    }

    public function keys(): string
    {
        return 'https://'.$this->host.'/user/settings/applications';
    }

    /** What answers at an address: Forgejo or Gitea, or null when it's neither. */
    public function what(): ?string
    {
        $said = $this->once('/version');
        if (self::shut($said)) {
            return 'Forgejo'; // it shows nothing without signing in, not even which one it is
        }
        if (! is_string($said->json()['version'] ?? null)) {
            return null;
        }

        return str_contains($said->json()['version'], '+gitea-') ? 'Forgejo' : 'Gitea';
    }

    private static function shut(Answer $said): bool
    {
        return $said->status === 403 && str_contains($said->body, 'signed in user');
    }

    public function person(string $name): Person
    {
        $said = $this->once('/users/'.rawurlencode($name));
        if (self::shut($said)) {
            throw new Refused(Refused::SHUT);
        }
        $person = $this->who(self::good($said)->json() ?? throw new NoAnswer);
        $organization = $this->once('/orgs/'.rawurlencode($person->name))->status; // it answers for both, and doesn't say which one it is

        return match (true) {
            $organization === 200 => new Person($person->id, $person->name, $person->words, false),
            in_array($organization, [403, 404], true) => $person,
            default => throw new NoAnswer,
        };
    }

    public function again(string $id, string $name): Person
    {
        $person = $this->who($this->secret === null ? $this->read('/users/'.rawurlencode($name)) : $this->mine('/user'));

        return $person->id === $id ? $person : throw new Gone; // somebody else has the name now
    }

    /** @param  array<array-key, mixed>  $said */
    private function who(array $said): Person
    {
        if (! is_int($said['id'] ?? null) || $said['id'] < 1 || ! is_string($said['login'] ?? null) || ! preg_match('~^'.self::NAME.'$~D', $said['login'])) {
            throw new NoAnswer;
        }

        return new Person((string) $said['id'], $said['login'], array_values(array_filter([$said['website'] ?? null, $said['description'] ?? null], is_string(...))));
    }

    public function whose(): Person
    {
        $person = $this->who($this->mine('/user'));
        foreach (self::READS as $path) {
            $this->mayNot($this->with(sprintf($path, rawurlencode($person->name))), Refused::READS);
        }
        foreach (self::TRIES as [$verb, $path]) {
            $this->pace->before($this->pacer(), cost: .1);
            $answer = $this->ask->tries($verb, $this->api($path), (string) $this->secret);
            $this->pace->after($this->pacer(), $answer);
            $this->mayNot($answer, Refused::WRITES);
        }

        return $person;
    }

    private function mayNot(Answer $answer, string $why): void
    {
        if ($answer->status < 200 || $answer->status >= 500) {
            throw new NoAnswer;
        }
        if ($answer->status !== 403 || ! str_contains($answer->body, 'required scope')) {
            throw new Refused($why);
        }
    }

    public function projects(string $name, int $page): array
    {
        $answer = $this->once('/users/'.rawurlencode($name).'/repos?limit='.self::PAGE.'&page='.$page);
        if ($this->secret !== null && (self::shut($answer) || $answer->status === 404)) {
            return [[], false]; // the server shows nothing without signing in, or this account doesn't: then only the numbers count
        }
        $said = self::good($answer)->json() ?? throw new NoAnswer;

        return [array_values(array_filter(array_map(self::found(...), $said))), str_contains($answer->headers['link'] ?? '', 'rel="next"')];
    }

    public function project(string $path): Found
    {
        return self::found($this->read('/repos/'.self::path($path))) ?? throw new Gone;
    }

    public function languages(string $path): array
    {
        $out = [];
        foreach ($this->part($path, '/languages') as $name => $size) {
            $name = Text::line($name, 40);
            if ($name !== null && is_int($size) && $size > 0) {
                $out[$name] = $size;
            }
        }
        arsort($out);

        return array_slice($out, 0, 12, true);
    }

    /** Its releases, or the plain tags when it has none. */
    public function versions(string $path): array
    {
        $out = [];
        foreach ($this->part($path, '/releases?draft=false&limit=10') as $r) {
            is_array($r) && ($r['draft'] ?? false) === false ? $out[] = [$r['tag_name'] ?? null, $r['published_at'] ?? null] : null;
        }
        if ($out === []) {
            foreach ($this->part($path, '/tags?limit=10') as $t) {
                is_array($t) ? $out[] = [$t['name'] ?? null, $t['commit']['created'] ?? null] : null;
            }
        }
        $good = [];
        foreach ($out as [$name, $at]) {
            [$name, $at] = [Text::line($name, 60), self::moment($at)];
            $name === null || $at === null ?: $good[] = [(string) preg_replace('/^v(?=\d)/i', '', $name), $at->toIso8601String()];
        }
        usort($good, fn (array $a, array $b): int => strcmp($b[1], $a[1]));

        return $good;
    }

    /** Only their own projects are listed there. */
    public function share(string $name, string $path): array
    {
        return [0, 1];
    }

    public function elsewhere(string $name, string $from, array $but): int
    {
        return 0;
    }

    /** What it calls contributions: pushes, issues, answers. With the key also the private ones, as numbers and nothing more. */
    public function fill(string $id, string $name, int $at, string $from, int $most, int $fails, string $zone): Filled
    {
        $days = [];
        $there = new DateTimeZone($zone);
        $path = '/users/'.rawurlencode($name).'/heatmap';
        foreach ($this->secret === null ? $this->read($path) : $this->mine($path) as $spot) {
            if (is_int($spot['timestamp'] ?? null) && is_int($spot['contributions'] ?? null) && $spot['contributions'] > 0) {
                $day = (new DateTimeImmutable('@'.$spot['timestamp']))->setTimezone($there)->format('Y-m-d');
                $day < $from ?: $days[$day] = min(self::BUSY, ($days[$day] ?? 0) + min(self::BUSY, $spot['contributions']));
            }
        }

        return new Filled($days, null);
    }

    public function pushed(string $name, string $day, int $fails = 0): array
    {
        $out = []; // the project's number => changes
        foreach ($this->feed($name, $fails === 0 ? self::PAGE : 10, '&date='.$day) as $did) {
            // Each change gets into the main branch once. In another branch it would count now, and again when that one is merged.
            if (($did['op_type'] ?? null) === 'commit_repo' && is_int($did['repo_id'] ?? null) && is_string($did['repo']['default_branch'] ?? null) && ($did['ref_name'] ?? null) === 'refs/heads/'.$did['repo']['default_branch']) {
                $n = json_decode(is_string($did['content'] ?? null) ? $did['content'] : '', true)['Len'] ?? 0;
                $out[$did['repo_id']] = ($out[$did['repo_id']] ?? 0) + (is_int($n) ? max(0, min(self::BUSY, $n)) : 0);
            }
        }

        return $out;
    }

    public function find(string $name, string $path): ?array
    {
        foreach ($this->feed($name, self::PAGE, '', 8) as $did) {
            $r = $did['repo'] ?? null;
            if (is_array($r) && is_int($r['id'] ?? null) && is_string($r['full_name'] ?? null) && strcasecmp($r['full_name'], $path) === 0) {
                return ['id' => (string) $r['id'], 'since' => self::moment($r['created_at'] ?? null)?->format('Y-m-d') ?? '2000-01-01', 'private' => ($r['private'] ?? true) !== false];
            }
        }

        return null;
    }

    /**
     * What they did, the newest first. While we read, something new can push the rest a place further, so each counts once by its number.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function feed(string $name, int $size, string $which, int $pages = self::PAGES): \Generator
    {
        [$seen, $read] = [[], 0];
        $pages = $pages * intdiv(self::PAGE, $size);
        for ($page = 1; $page <= $pages; $page++) {
            $answer = $this->answers('/users/'.rawurlencode($name).'/activities/feeds?only-performed-by=true&limit='.$size.$which.'&page='.$page);
            $said = $answer->json() ?? throw new NoAnswer;
            $read += count($said);
            foreach ($said as $did) {
                if (is_array($did) && is_int($did['id'] ?? null) && ! isset($seen[$did['id']])) {
                    $seen[$did['id']] = true;
                    yield $did;
                }
            }
            if ($said === [] || $read >= ($answer->number('x-total-count') ?? PHP_INT_MAX)) { // a server can give less at once than we've asked for
                return;
            }
        }
    }

    /** @return array<array-key, mixed> what everybody can read */
    private function read(string $path): array
    {
        return self::good($this->once($path))->json() ?? throw new NoAnswer;
    }

    /** @return array<array-key, mixed> a part of a project. "Not found" can mean that its owner has switched that part off, releases for example */
    private function part(string $path, string $part): array
    {
        try {
            return $this->read('/repos/'.self::path($path).$part);
        } catch (Gone) {
            $this->project($path); // or is all of it gone?

            return [];
        }
    }

    /** @return array<array-key, mixed> what only their key can */
    private function mine(string $path): array
    {
        return $this->answers($path)->json() ?? throw new NoAnswer;
    }

    private function answers(string $path): Answer
    {
        $answer = $this->with($path);
        match ($answer->status) {
            401 => throw new Refused(Refused::WRONG),
            403 => throw new Refused(Refused::CANT),
            default => null,
        };

        return self::good($answer);
    }

    private function once(string $path): Answer
    {
        $this->pace->before($this->pacer(), cost: .3);
        $answer = $this->ask->get($this->api($path), ['Accept' => 'application/json']);
        $this->pace->after($this->pacer(), $answer);

        return $answer;
    }

    private function with(string $path): Answer
    {
        $this->pace->before($this->pacer(), cost: .3);
        $answer = $this->ask->get($this->api($path), ['Accept' => 'application/json'], $this->secret ?? throw new Refused(Refused::WRONG));
        $this->pace->after($this->pacer(), $answer);

        return $answer;
    }

    private function api(string $path): string
    {
        return 'https://'.$this->host.'/api/v1'.$path;
    }

    private function pacer(): string
    {
        return Pace::HOST.$this->host;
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
        if (! is_array($r) || ($r['private'] ?? true) !== false || ($r['internal'] ?? false) !== false || ($r['empty'] ?? false) === true || ! is_int($r['id'] ?? null) || ! is_string($r['full_name'] ?? null)) {
            return null;
        }
        try {
            $path = self::path($r['full_name']);
        } catch (Gone) {
            return null;
        }

        // A mirror is somebody else's work as much as a fork is
        return new Found((string) $r['id'], $path, Text::line($r['description'] ?? null, 300), Text::line($r['language'] ?? null, 40), ($r['fork'] ?? false) === true || ($r['mirror'] ?? false) === true, self::moment($r['updated_at'] ?? null));
    }

    private static function path(string $path): string
    {
        return preg_match('~^'.self::NAME.'/(?!\.{1,2}$)[\w.-]{1,100}$~D', $path) ? $path : throw new Gone;
    }

    private static function moment(mixed $said): ?Carbon
    {
        try {
            $at = is_string($said) && preg_match('~^\d{4}-\d\d-\d\dT\d\d:\d\d~', $said) ? Carbon::parse($said)->utc() : null;

            return $at !== null && $at->year >= 1970 && $at->lt(now()->addDays(2)) ? $at : null; // a clock can be wrong, or somebody has fun with it
        } catch (Throwable) {
            return null;
        }
    }
}
