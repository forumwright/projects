<?php

namespace Forumwright\Projects;

use Forumwright\Members\Blocks;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Illuminate\Support\Facades\DB;

/**
 * Who sees what. The tab, the card and the page all ask here, once for a request. A profile without an account costs one question
 * to the database, one with an account three (and one more for signed-in people: whether one has blocked the other).
 */
final class Shown
{
    /** @var array<string, Code|null> */
    private array $known = [];

    public function __construct(private readonly Services $services, private readonly Dossiers $dossiers, private readonly Blocks $blocks, private readonly Zones $zones) {}

    /** Null when there's nothing, or nothing for them. Which of the two, nobody hears. */
    public function to(?User $viewer, User $owner): ?Code
    {
        $key = $owner->id.' '.($viewer->id ?? 0);

        return array_key_exists($key, $this->known) ? $this->known[$key] : $this->known[$key] = $this->look($viewer, $owner);
    }

    private function look(?User $viewer, User $owner): ?Code
    {
        $accounts = Account::query()->join('forumwright_projects_members', 'forumwright_projects_members.user_id', '=', 'forumwright_projects_accounts.user_id')
            ->where('forumwright_projects_accounts.user_id', $owner->id)->where('forumwright_projects_accounts.state', Account::PROVEN)
            ->whereIn('forumwright_projects_accounts.service', array_keys($this->services->open()))->orderBy('forumwright_projects_accounts.id')
            ->get(['forumwright_projects_accounts.*', 'forumwright_projects_members.open as is_open', 'forumwright_projects_members.held as is_held', 'forumwright_projects_members.sees as seen_by']);
        $first = $accounts->first();
        if ($first === null || ! $first->getAttribute('is_open') || $first->getAttribute('is_held')) {
            return null;
        }
        $sees = (string) $first->getAttribute('seen_by');
        if (! $this->dossiers->sees($sees, $owner, $viewer) || ($viewer !== null && ! $viewer->is($owner) && $this->blocks->between($viewer, $owner))) {
            return null;
        }

        return $this->all($accounts, $owner, $viewer, $sees === 'everyone');
    }

    /** For the member alone, before it's on their profile: what it'll look like. */
    public function preview(User $owner): ?Code
    {
        $accounts = Account::query()->where('user_id', $owner->id)->where('state', Account::PROVEN)->whereIn('service', array_keys($this->services->open()))->orderBy('id')->get();

        return $accounts->isEmpty() ? null : $this->all($accounts, $owner, $owner, false);
    }

    /** @param  \Illuminate\Database\Eloquent\Collection<int, Account>  $accounts */
    private function all($accounts, User $owner, ?User $viewer, bool $indexed): Code
    {
        $today = $this->zones->local(now(), $viewer)->format('Y-m-d');
        $year = null;
        foreach (DB::table('forumwright_projects_years')->whereIn('account_id', $accounts->modelKeys())->get(['last_on', 'days']) as $row) {
            $one = Year::from($row);
            $year = $year === null ? $one : $year->busier($one);
        }
        $projects = Repository::query()->whereIn('account_id', $accounts->modelKeys())->where('shown', true)->whereNull('missing_at')->orderBy('place')->orderBy('id')->limit(Repository::SHOWN)->get();
        $projects->each(function (Repository $r) use ($accounts): void {
            $r->setRelation('account', $accounts->find($r->account_id));
            if ($r->work_account !== null && ! $accounts->contains('id', $r->work_account)) { // its server is switched off, or doesn't know them anymore
                $r->work = null;
            }
        });

        return new Code($accounts, $year ?? Year::of($today), $projects, $today, $indexed);
    }
}
