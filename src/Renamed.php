<?php

namespace Forumwright\Projects;

use Exception;

/** The account has another name now. */
final class Renamed extends Exception
{
    public function __construct(public readonly string $name)
    {
        parent::__construct('An account was renamed.');
    }
}
