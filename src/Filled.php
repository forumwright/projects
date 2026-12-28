<?php

namespace Forumwright\Projects;

/** A piece of somebody's year: everything in it that's later than $at. */
final readonly class Filled
{
    /**
     * @param  array<string, int>  $days  day => changes, without the days that had none
     * @param  int|null  $at  the moment to go on from, itself included, or null at the end
     * @param  array<string, array{Found, int}>  $projects  where they were, with how many
     */
    public function __construct(public array $days, public ?int $at, public array $projects = []) {}

    /** The oldest day that's complete when everything after a moment has been read: somewhere on Earth it begins 14 hours before UTC's. */
    public static function whole(int $at): string
    {
        return gmdate('Y-m-d', $at + 1 + 14 * 3600 + 86399);
    }
}
