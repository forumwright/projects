<?php

namespace Forumwright\Projects;

use RuntimeException;

/** The service has had enough of us until then. */
final class Wait extends RuntimeException
{
    /** @param  bool  $own  one member has asked enough; for others it goes on */
    public function __construct(public readonly int $until, public readonly bool $own = false)
    {
        parent::__construct('Not before '.gmdate('c', $until));
    }
}
