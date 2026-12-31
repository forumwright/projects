<?php

namespace Forumwright\Projects;

use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;

final class Start extends BaseExtender
{
    public function register(Application $app, Extension $extension): void
    {
        $app->scoped(Shown::class); // the tab, the card and the page ask the same thing
        $app->scoped(Services::class);
        $app->scoped(Pace::class);
    }

    public function boot(Application $app, Extension $extension): void
    {
        $app->make(Kernel::class)->appendMiddlewareToGroup('web', EachVisitor::class); // through the kernel, as core does it: the router's own list is made new when it starts
        $app['events']->listen(RequestHandled::class, Sitemap::class);
    }
}
