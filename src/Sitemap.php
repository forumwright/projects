<?php

namespace Forumwright\Projects;

use Forumwright\Support\SiteAddress;
use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Puts the page with everybody's projects into the site's sitemap, as soon as there's one that everybody may see. Core has no place for an extension's
 * addresses yet. A big site's sitemap has several parts: the lists are in the first one.
 */
final class Sitemap
{
    /** It hears of every page, so it looks at nothing else until it's that one. */
    public function __invoke(RequestHandled $done): void
    {
        if (! $done->request->routeIs('forumwright.sitemap') || $done->response->getStatusCode() !== 200 || ! in_array($done->request->query('part'), [null, '0'], true)) {
            return;
        }
        $xml = (string) $done->response->getContent();
        $last = str_ends_with(rtrim($xml), '</urlset>') ? app(Everybody::class)->newest(null, 1, false)->first()?->pushed_at : null; // nobody's while the community is closed
        if ($last !== null) {
            $url = SiteAddress::during(fn (): string => route('projects.all'));
            $done->response->setContent(substr($xml, 0, (int) strrpos($xml, '</urlset>')).'<url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc><lastmod>'.$last->toAtomString()."</lastmod></url>\n</urlset>\n");
        }
    }
}
