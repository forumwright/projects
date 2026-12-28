<?php

namespace Forumwright\Projects;

use Forumwright\Profiles\EntryRules;

/** Words from another server. They're only ever shown as text, and this takes out what would turn a line around or hide in it. */
final class Text
{
    public static function line(mixed $said, int $most): ?string
    {
        if (! is_string($said)) {
            return null;
        }
        $line = trim((string) preg_replace('/\s+/u', ' ', EntryRules::seen(mb_substr(mb_scrub($said), 0, 4 * $most))));

        return $line === '' ? null : (mb_strlen($line) > $most ? rtrim(mb_substr($line, 0, $most - 1)).'…' : $line);
    }
}
