<?php

namespace Forumwright\Projects;

use Closure;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Puts the projects into a built page, for the one who's looking at it. Every other page only costs a look for the mark. */
final class EachVisitor
{
    public function handle(Request $request, Closure $next): mixed
    {
        $said = $next($request);
        $html = $said instanceof Response ? $said->getContent() : false;
        if (is_string($html) && str_contains($html, OnPage::MARK)) {
            $me = $request->user();
            $said->setContent(OnPage::filled($html, $me instanceof User ? $me : null)); // whoever isn't let in while the community is closed gets no mark, core sees to that
        }

        return $said;
    }
}
