<?php

namespace Forumwright\Projects;

/**
 * Where people keep their code. Every function that asks can end in Wait, Gone or NoAnswer, and none is ever called while a page
 * is drawn. Private projects never come out of any of them.
 */
interface Service
{
    public function key(): string;

    public function label(): string;

    /** Two letters for where a logo would be. */
    public function sign(): string;

    /** The account's name in what somebody typed: the name itself, with an @, or the address of their profile. */
    public function nameIn(string $said): ?string;

    public function profile(string $name): string;

    public function url(string $path): string;

    public function person(string $name): Person;

    /** The same one again, by the number that never changes. Its name may be another one by now. */
    public function again(string $id, string $name): Person;

    /** The service as somebody with this key sees it. */
    public function as(#[\SensitiveParameter] ?string $key): self;

    /** It gives a whole year in one answer. */
    public function wholeYear(): bool;

    /** @return array{0: list<Found>, 1: bool} their own projects, and whether there's another page */
    public function projects(string $name, int $page): array;

    /**
     * Work from a moment back to the day $from, both included, as far as $most questions go.
     *
     * @param  int  $at  in UTC
     * @param  int  $fails  how often this has failed in a row: then it asks for less at once, and is less picky
     * @param  string  $zone  the member's, where the service only knows moments
     *
     * @throws Renamed
     */
    public function fill(string $id, string $name, int $at, string $from, int $most, int $fails, string $zone): Filled;

    public function project(string $path): Found;

    /** @return array<string, int> language => size, the biggest first */
    public function languages(string $path): array;

    /** @return list<array{0: string, 1: string}> name and when, the newest first */
    public function versions(string $path): array;

    /** @return array{0: int, 1: int} their changes in a project, and everybody's */
    public function share(string $name, string $path): array;

    /** @param  list<string>  $but  whose projects don't count, besides their own */
    public function elsewhere(string $name, string $from, array $but): int;
}
