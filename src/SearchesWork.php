<?php

namespace Forumwright\Projects;

/** A service where all of somebody's work can be searched by when it was done. */
interface SearchesWork extends Service
{
    /**
     * Work from a moment back to the day $from, both included, as far as $most questions go.
     *
     * @param  int  $at  in UTC
     * @param  int  $fails  how often this has failed in a row: then it asks for less at once, and is less picky
     *
     * @throws Renamed
     */
    public function fill(string $id, string $name, int $at, string $from, int $most, int $fails): Filled;
}
