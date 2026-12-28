<?php

namespace Forumwright\Projects;

use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

final class Start extends BaseExtender
{
    public function register(Application $app, Extension $extension): void
    {
        $app->scoped(Shown::class); // the tab, the card and the page ask the same thing
        $app->scoped(Services::class);
        $app->scoped(Pace::class);
    }
}
