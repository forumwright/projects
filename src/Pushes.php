<?php

namespace Forumwright\Projects;

/**
 * What somebody pushed on one day of a Forgejo, made into changes. Its own count takes every event: a tag, a branch, an answer. Here
 * only what got into main branches counts, as at GitHub.
 *
 * A project that's pushed for the first time brings its whole past along. That isn't this day's work, so it counts as one: better a
 * little too low than too high. The same goes for changes that were pushed before, by force or to a second project.
 *
 * A day can have more in it than one run may ask for. Then what's been read is kept until the next run: numbers and marks, no names
 * and no words.
 */
final class Pushes
{
    /** One push with more isn't a person's work, either. */
    private const MOST = 10_000;

    /** A project's main branch is new there. Forgejo writes that down as a push with nothing in it, right before the real one. */
    private const BEGINS = -1;

    /**
     * @param  array<int, array{0: int, 1: int, 2: int, 3: string, 4: list<string>}>  $all  number => project, moment, changes, where the branch is now, and a mark for each change that's named
     * @param  int  $size  how many it asks for at once
     */
    private function __construct(private readonly string $for, private array $all, public int $page, public int $size, private int $read) {}

    /** To go on with, when it's about the same day and for the same purpose. Else from the beginning. */
    public static function on(string $day, string $for, ?string $kept = null): self
    {
        $said = $kept === null ? null : json_decode($kept, true);
        if (is_array($said) && ($said['for'] ?? null) === $for.' '.$day) {
            return new self($for.' '.$day, $said['all'], $said['page'], $said['size'], $said['read']);
        }

        return new self($for.' '.$day, [], 1, 50, 0);
    }

    public function keep(): string
    {
        return json_encode(['for' => $this->for, 'page' => $this->page, 'size' => $this->size, 'read' => $this->read, 'all' => $this->all], JSON_THROW_ON_ERROR);
    }

    /** It asks for less at once from here on, because an answer was too big. What it has seen twice counts once. */
    public function smaller(): void
    {
        if ($this->size > 10) {
            $this->size = 10;
            $this->page = intdiv($this->read, 10) + 1;
            $this->read -= $this->read % 10;
        }
    }

    /**
     * A page of the day's feed.
     *
     * @param  array<array-key, mixed>  $page
     * @param  int|null  $of  how many there are in all
     * @return bool whether that was the last one
     */
    public function add(array $page, ?int $of): bool
    {
        foreach ($page as $did) {
            is_array($did) && $this->one($did);
        }
        $this->read += count($page);
        $this->page++;

        return $page === [] || ($of !== null && $this->read >= $of);
    }

    /** @param  array<array-key, mixed>  $did */
    private function one(array $did): void
    {
        $r = $did['repo'] ?? null;
        if (($did['op_type'] ?? null) !== 'commit_repo' || ! is_int($did['id'] ?? null) || ! is_array($r) || ! is_int($r['id'] ?? null) || ! is_int($when = strtotime(is_string($did['created'] ?? null) ? $did['created'] : ''))
            || ! is_string($r['default_branch'] ?? null) || ($did['ref_name'] ?? null) !== 'refs/heads/'.$r['default_branch'] // in another branch it would count now, and again when that one is merged
            || ($r['fork'] ?? false) === true || ($r['mirror'] ?? false) === true) { // somebody else's work, brought up to date
            return;
        }
        $said = is_string($did['content'] ?? null) && $did['content'] !== '' ? json_decode($did['content'], true) : null;
        $n = is_array($said) ? (is_int($said['Len'] ?? null) ? max(0, min(self::MOST, $said['Len'])) : 0) : self::BEGINS;
        $marks = [];
        foreach (is_array($said) && is_array($said['Commits'] ?? null) ? $said['Commits'] : [] as $c) { // the newest five. When one is written again, its number changes and its words may, but not when it was made and by whom
            is_array($c) && $marks[] = self::mark(json_encode([$c['Timestamp'] ?? null, $c['AuthorEmail'] ?? null], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        }
        $this->all[$did['id']] = [$r['id'], $when, $n, is_string($said['HeadCommit']['Sha1'] ?? null) ? self::mark($said['HeadCommit']['Sha1']) : '', $marks];
    }

    /** Good for telling whether two are the same, and for nothing else. */
    private static function mark(string $of): string
    {
        return substr(hash_hmac('sha256', $of, (string) config('app.key')), 0, 12);
    }

    /**
     * In the order they were pushed.
     *
     * @param  bool  $once  the same state in a second project counts for nothing: for a year. For one project it does count
     * @return list<array{0: int, 1: int, 2: int}> project, moment, changes
     */
    public function changes(bool $once): array
    {
        ksort($this->all);
        $out = $begun = $seen = $heads = [];
        foreach ($this->all as [$project, $when, $n, $head, $marks]) {
            if ($n === self::BEGINS) {
                $begun[$project] = true;
                $out[] = [$project, $when, 1];

                continue;
            }
            $known = array_intersect($marks, $seen[$project] ?? []);
            $n = match (true) {
                isset($begun[$project]) => 0, // the one above was for this
                $once && $head !== '' && ($heads[$head] ?? $project) !== $project => 0,
                $known !== [] => count($marks) - count($known), // pushed by force, with changes in it that are written again
                default => $n,
            };
            unset($begun[$project]);
            $seen[$project] = [...$seen[$project] ?? [], ...$marks];
            $head === '' ?: $heads[$head] ??= $project;
            $n === 0 ?: $out[] = [$project, $when, $n];
        }

        return $out;
    }
}
