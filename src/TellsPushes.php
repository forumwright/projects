<?php

namespace Forumwright\Projects;

/** A service that tells what somebody pushed, day by day. With their own key also what's private, without it what everybody can see. */
interface TellsPushes extends Service
{
    /** @return array<string, true>|null the days on which they did anything at all, and the ones beside them: the server's day isn't always ours. Null when it doesn't say */
    public function busy(string $name): ?array;

    /** Reads on in one of its days, as far as $most questions go. @return bool whether that's all of it */
    public function pushed(string $name, string $day, Pushes $sofar, int $most): bool;
}
