<?php

namespace Forumwright\Projects;

/** An account at a service, as everybody sees it. */
final readonly class Person
{
    /**
     * @param  list<string>  $words  what its owner can write about themselves: where their address may stand
     * @param  bool  $human  false for an organization
     */
    public function __construct(public string $id, public string $name, public array $words, public bool $human = true) {}
}
