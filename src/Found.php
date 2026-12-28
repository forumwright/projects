<?php

namespace Forumwright\Projects;

use Illuminate\Support\Carbon;

/** A project a service told us about. Only public ones get this far. */
final readonly class Found
{
    public function __construct(public string $id, public string $path, public ?string $about, public ?string $language, public bool $copy, public ?Carbon $pushed) {}
}
