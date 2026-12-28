<?php

namespace Forumwright\Projects;

use Exception;

/** The service doesn't take a member's key, or it's one we don't want. The reason is a word for the language file, never what the service said: it repeats the key. */
final class Refused extends Exception
{
    public const WRONG = 'wrong';

    /** It can't read the account it belongs to. */
    public const CANT = 'cant';

    /** It can change something. */
    public const WRITES = 'writes';

    /** It can open code. */
    public const READS = 'reads';

    /** The server shows nothing without one. */
    public const SHUT = 'shut';

    public function __construct(public readonly string $why)
    {
        parent::__construct('A key was refused.');
    }
}
