<?php

namespace Forumwright\Projects;

use Forumwright\Members\Connections;
use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Projects of many members, for one visitor: in a block of the page builder, and on the page with all of them. Who may see a project is different
 * for each visitor, so nothing here is kept for the next one. However many there are, it's four questions to the database, and one more for
 * signed-in people. "Only me" never stands here, not for its member and not for the team: a home page isn't where they look after it.
 */
final class Everybody
{
    /** On one page of the page with all of them. */
    public const PAGE = 24;

    /** An owner looks through a list. With more projects than that they pick members, and search for them. */
    private const LISTED = 200;

    public function __construct(private readonly Services $services, private readonly Connections $connections) {}

    /** @return Collection<int, Repository> what was worked on last */
    public function newest(?User $viewer, int $most, bool $oneEach): Collection
    {
        $rows = $this->made($viewer)->limit($oneEach ? $most * Repository::SHOWN : $most)->toBase()->get(['forumwright_projects_repositories.id', 'forumwright_projects_repositories.user_id']);

        return $this->read(($oneEach ? $rows->unique('user_id')->take($most) : $rows)->pluck('id')->all());
    }

    /**
     * What these members show, the first of each before the second of anybody.
     *
     * @param  list<int>  $people  in the owner's order
     * @return Collection<int, Repository>
     */
    public function of(?User $viewer, array $people, int $most): Collection
    {
        $turn = array_flip($people);
        $rows = $this->for($viewer)->whereIn('m.user_id', $people)->orderBy('forumwright_projects_repositories.place')->orderBy('forumwright_projects_repositories.id')
            ->toBase()->get(['forumwright_projects_repositories.id', 'forumwright_projects_repositories.user_id'])->groupBy('user_id')
            ->flatMap(fn ($theirs, int $user) => $theirs->values()->map(fn (object $r, int $i): array => [$i, $turn[$user], $r->id]))->sort()->take($most);

        return $this->read($rows->pluck(2)->all());
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Repository> those of them that this visitor may see
     */
    public function these(?User $viewer, array $ids): Collection
    {
        $may = $this->for($viewer)->whereIn('forumwright_projects_repositories.id', $ids)->pluck('forumwright_projects_repositories.id')->all();

        return $this->read(array_values(array_intersect($ids, $may)));
    }

    /** @return LengthAwarePaginator<int, Repository> */
    public function all(?User $viewer): LengthAwarePaginator
    {
        return $this->made($viewer)->select('forumwright_projects_repositories.*')->with(['account', 'user'])->paginate(self::PAGE);
    }

    /** How many members they're from. */
    public function members(?User $viewer): int
    {
        return $this->made($viewer)->reorder()->distinct()->count('m.user_id');
    }

    /**
     * What an owner can pick from. Whoever builds pages isn't always on the team, so it's only what every member may see. The first ones stay in the
     * list however many come later: one that's picked never falls out of it.
     *
     * @return array<string, string> number => "Tidewatch, Mara Lindqvist"
     */
    public function pickable(): array
    {
        return $this->shown(User::query()->active()->people()->fromHere()->arrived(), ['everyone', 'members'])->join('users as u', 'u.id', '=', 'm.user_id')->orderBy('forumwright_projects_repositories.id')->limit(self::LISTED)
            ->get(['forumwright_projects_repositories.id', 'forumwright_projects_repositories.title', 'forumwright_projects_repositories.path', 'u.display_name'])
            ->mapWithKeys(fn (Repository $r): array => [(string) $r->getAttribute('id') => (string) __('projects::block.project_of', ['project' => $r->name(), 'name' => $r->getAttribute('display_name')])])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    /**
     * Only what its member has made, the last one worked on first: a big project that many help with would always be on top. It's what says "Made it" on
     * their code page, the same rule as in Repository::part(): their own that's no copy, and one in an organization that's mostly their work.
     *
     * @return Builder<Repository>
     */
    private function made(?User $viewer): Builder
    {
        return $this->for($viewer)->whereNotNull('forumwright_projects_repositories.pushed_at')
            ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('forumwright_projects_repositories.own', true)->where('forumwright_projects_repositories.copy', false))
                ->orWhere(fn (Builder $q) => $q->where('forumwright_projects_repositories.own', false)->where('forumwright_projects_repositories.role', Repository::MADE)))
            ->orderByDesc('forumwright_projects_repositories.pushed_at')->orderByDesc('forumwright_projects_repositories.id');
    }

    /** @return Builder<Repository> the same answer as Shown::to() gives for each member, but for all of them at once */
    private function for(?User $viewer): Builder
    {
        $people = (new Audience($viewer))->people(); // nobody at all for strangers while the community is closed, and without those they've muted
        if ($viewer === null) {
            return $this->shown($people, ['everyone']);
        }
        $people->whereNotIn('users.id', DB::table('user_blocks')->where('blocker_id', $viewer->id)->select('blocked_id'))->whereNotIn('users.id', DB::table('user_blocks')->where('blocked_id', $viewer->id)->select('blocker_id'));

        return $this->shown($people, $viewer->hasVerifiedEmail() ? ['everyone', 'members'] : ['everyone'], $this->connections->connectedIds($viewer));
    }

    /**
     * @param  Builder<User>  $people
     * @param  list<string>  $sees  what members have said about who may see it
     * @param  list<int>  $connected  whose "Connections" this visitor is one of
     * @return Builder<Repository>
     */
    private function shown(Builder $people, array $sees, array $connected = []): Builder
    {
        return Repository::query()->join('forumwright_projects_members as m', 'm.user_id', '=', 'forumwright_projects_repositories.user_id')->join('forumwright_projects_accounts as a', 'a.id', '=', 'forumwright_projects_repositories.account_id')
            ->where('forumwright_projects_repositories.shown', true)->whereNull('forumwright_projects_repositories.missing_at')
            ->where('m.open', true)->where('m.held', false)->where('a.state', Account::PROVEN)->whereIn('a.service', array_keys($this->services->open()))
            ->where(fn (Builder $q) => $q->whereIn('m.sees', $sees)->when($connected !== [], fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->where('m.sees', 'connections')->whereIn('m.user_id', $connected))))
            ->whereIn('m.user_id', $people->select('users.id'));
    }

    /**
     * @param  array<int>  $ids  of what they may see
     * @return Collection<int, Repository> in this order, with their member
     */
    private function read(array $ids): Collection
    {
        $order = array_flip(array_values($ids));

        return Repository::query()->whereKey($ids)->with(['account', 'user'])->get()->sortBy(fn (Repository $r): int => $order[$r->id])->values();
    }
}
