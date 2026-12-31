<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * "Projects" for the page builder. A drawing of a block is shared by everybody who may read the same discussions, but who may see a project is
 * something else: connections, blocks, an address that isn't confirmed yet. So the drawing has only a mark where the list belongs, and EachVisitor
 * puts the list there for whoever is looking, after the cache.
 */
final class OnPage extends Block
{
    public const TYPE = 'forumwright-projects-list'; // it's in people's pages: never another one

    /** How the mark begins. What's behind it is encrypted, so nobody can make one. */
    public const MARK = '<!--forumwright-projects:';

    public function type(): string
    {
        return self::TYPE;
    }

    public function name(): string
    {
        return __('projects::page.projects');
    }

    public function icon(): string
    {
        return 'code';
    }

    public function view(): string
    {
        return 'projects::on-page';
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    public function layouts(): array
    {
        return ['cards' => __('projects::block.layouts.cards'), 'rows' => __('projects::block.layouts.rows')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('projects::block.heading')),
            Field::lines('line', __('projects::block.line')),
            Field::choice('show', __('projects::block.show'), ['new' => __('projects::block.shows.new'), 'people' => __('projects::block.shows.people'), 'projects' => __('projects::block.shows.projects')]),
            Field::toggle('each', __('projects::block.each'))->when('show', 'new'),
            Field::many('people', __('projects::block.people'), 'member')->when('show', 'people'),
            Field::several('projects', __('projects::block.projects'), app(Everybody::class)->pickable())->when('show', 'projects'),
            Field::slider('count', __('projects::block.count'), 1, 12)->when('show', 'new', 'people'),
            Field::toggle('all', __('projects::block.all')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('projects::block.start'), 'line' => __('projects::block.start_line'), 'show' => 'new', 'each' => true, 'count' => 6, 'all' => true];
    }

    /** The drawing with its mark never changes by itself. A number also says that what's inside the community is in it, so strangers don't get it while that's closed. */
    public function keeps(array $content): int
    {
        return 3600;
    }

    public function data(array $content, Audience $who): array
    {
        return ['guest' => $who->is('guests')];
    }

    /**
     * Stands in the shared drawing instead of the list.
     *
     * @param  array<string, mixed>  $content
     */
    public static function mark(array $content, string $layout): string
    {
        return self::MARK.Crypt::encryptString((string) json_encode(['layout' => $layout] + array_diff_key($content, ['heading' => 1, 'line' => 1]))).'-->';
    }

    /** A page with the list in it for this visitor, wherever there's a mark. The styles stand before the first one only. */
    public static function filled(string $html, ?User $viewer): string
    {
        $look = self::look();

        return (string) preg_replace_callback('~'.self::MARK.'([\w+/=]+)-->~', function (array $m) use ($viewer, &$look): string {
            try {
                $content = json_decode(Crypt::decryptString($m[1]), true, flags: JSON_THROW_ON_ERROR);
                $list = self::list($content, $content['layout'], $viewer);
                [$before, $look] = [$look, ''];

                return $before.$list;
            } catch (DecryptException) {
                return ''; // the site's key is a new one: the next drawing has a mark that fits
            } catch (\Throwable $e) {
                report($e); // one broken block, not a broken page

                return '';
            }
        }, $html);
    }

    /**
     * The list for one visitor. Nothing to show: for visitors the whole block is gone, and whoever builds the page reads why.
     *
     * @param  array<string, mixed>  $content
     */
    public static function list(array $content, string $layout, ?User $viewer, bool $editing = false): string
    {
        $all = app(Everybody::class);
        $picked = $content[$content['show']] ?? [];
        $projects = match ($content['show']) {
            'people' => $all->of($viewer, $picked, $content['count']),
            'projects' => $all->these($viewer, array_map(intval(...), $picked)),
            default => $all->newest($viewer, $content['count'], $content['each']),
        };

        return view('projects::parts.many', ['projects' => $projects, 'layout' => $layout, 'card' => 'pb-card', 'h' => 'h3', 'why' => ! $editing ? null : ($content['show'] === 'new' ? 'nobody' : ($picked === [] ? 'pick' : 'gone'))])->render();
    }

    /** Its styles, which stand in the page itself: a home page has no place for an extension's files. */
    public static function look(): string
    {
        $lines = file(dirname(__DIR__).'/resources/block.css', FILE_IGNORE_NEW_LINES) ?: [];

        return '<style>'.implode("\n", array_filter(array_map(fn (string $l): string => rtrim(explode('/*', $l, 2)[0]), $lines))).'</style>'; // each remark is the end of its line
    }
}
