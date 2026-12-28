<?php

namespace Forumwright\Projects;

/**
 * A service where a member's own key adds private work, as numbers. The key can read who they are and what they did, and nothing
 * else: one that could open code or change something is turned away. Names of private projects never come out of here.
 */
interface TakesKey extends TellsPushes
{
    /** Where they make one. */
    public function keys(): string;

    /** Whose key this is, once we know that it can't do more than it should. @throws Refused */
    public function whose(): Person;

    /**
     * The number of a project they've worked on lately, from the name its member has typed. The name isn't kept.
     *
     * @return array{id: string, since: string, private: bool}|null
     */
    public function find(string $name, string $path): ?array;
}
