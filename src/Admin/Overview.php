<?php

namespace Forumwright\Projects\Admin;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Hero;
use Forumwright\Models\User;
use Forumwright\Projects\Account;
use Forumwright\Projects\Member;
use Forumwright\Projects\Pace;
use Forumwright\Projects\Repository;
use Forumwright\Projects\Round;
use Forumwright\Projects\Say;
use Forumwright\Projects\Services;
use Forumwright\Projects\Services\GitHub;
use Forumwright\View\Icons;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Extensions › Projects: whether everything works, which services there are, and who has connected an account. */
final class Overview extends Page
{
    private const SHOWN = 50;

    protected string $view = 'projects::admin.overview';

    protected static ?string $slug = 'projects';

    protected static ?int $navigationSort = 74;

    public string $find = '';

    /** The address of a server of their own. */
    public string $server = '';

    public function getTitle(): string
    {
        return __('projects::admin.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('projects::admin.title');
    }

    public static function getNavigationIcon(): Htmlable
    {
        return Icons::svg('code', 24);
    }

    public static function canAccess(): bool
    {
        return self::who()?->can('projects.setup') ?? false;
    }

    public function flip(string $service): void
    {
        $me = $this->may();
        $all = app(Services::class);
        if (isset($all->all()[$service])) {
            $all->turn($service, $on = ! $all->on($service));
            app(AuditLog::class)->record($me, $on ? 'projects.switched_a_service_on' : 'projects.switched_a_service_off', details: ['service' => $all->get($service)->label()]);
            $this->saved();
        }
    }

    public function nameServer(): void
    {
        $me = $this->may();
        $this->resetErrorBag();
        $services = app(Services::class);
        $before = $services->named();
        $why = $services->name(mb_substr($this->server, 0, 200));
        if ($why !== null) {
            $this->addError('server', __('projects::admin.services.no.'.$why));

            return;
        }
        app(AuditLog::class)->record($me, 'projects.named_a_server', details: ['service' => (string) array_key_first(array_diff_key($services->named(), $before))]);
        $this->reset('server');
        $this->saved();
    }

    /** With everything that was read from there. */
    public function takeOut(string $host): void
    {
        $me = $this->may();
        $services = app(Services::class);
        if (isset($services->named()[$host])) {
            $services->takeOut($host);
            app(AuditLog::class)->record($me, 'projects.took_a_server_out', details: ['service' => $host]);
            $this->saved();
        }
    }

    public function again(int $id): void
    {
        $this->may();
        $account = Account::query()->where('state', '!=', Account::WAITING)->whereKey($id)->first();
        if ($account !== null) {
            Round::soon($account, Account::ALL);
            $this->saved();
        }
    }

    /** Words from outside can be ones nobody wants here: the whole code page goes off the profile, or comes back. */
    public function hold(int $member): void
    {
        $me = $this->may();
        $m = Member::query()->find($member);
        if ($m !== null) {
            $m->update(['held' => ! $m->held]);
            app(AuditLog::class)->record($me, $m->held ? 'projects.took_down_a_code_page' : 'projects.put_a_code_page_back', about: $m->user_id);
            $this->saved();
        }
    }

    private function saved(): void
    {
        Notification::make()->title(__('projects::admin.saved'))->success()->send();
    }

    private function may(): User
    {
        $me = self::who();
        abort_unless($me !== null && self::canAccess(), 403);

        return $me;
    }

    private static function who(): ?User
    {
        return auth()->user() instanceof User ? auth()->user() : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $services = app(Services::class);
        $find = trim(mb_substr($this->find, 0, 60));
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($find)).'%';
        $list = Account::query()->with('user')->when($find !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("lower(name) like ? escape '!'", [$like])
            ->orWhereHas('user', fn ($u) => $u->whereRaw("lower(display_name) like ? escape '!'", [$like])->orWhereRaw("lower(handle) like ? escape '!'", [$like]))));
        $many = (clone $list)->count();
        $list = $list->orderByDesc('id')->limit(self::SHOWN)->get();
        $members = $list->pluck('user_id')->all();
        $showing = DB::table('forumwright_projects_accounts')->join('forumwright_projects_members', 'forumwright_projects_members.user_id', '=', 'forumwright_projects_accounts.user_id')
            ->where('forumwright_projects_accounts.state', Account::PROVEN)->where('forumwright_projects_members.open', true)->where('forumwright_projects_members.held', false)->distinct()->count('forumwright_projects_accounts.user_id');
        $trouble = Account::query()->where('state', '!=', Account::WAITING)->whereNotNull('trouble');
        $troubles = (clone $trouble)->count();
        $last = Account::query()->max('looked_at');
        $pace = app(Pace::class)->now('github:core');
        $on = $services->open() !== [];
        $me = self::who();
        $mine = $me !== null && Account::query()->where('user_id', $me->id)->where('state', Account::PROVEN)->exists() && Member::query()->whereKey($me->id)->where('open', true)->where('held', false)->exists();
        $rings = [['v' => Hero::short($showing), 't' => trans_choice('projects::admin.hero.members', $showing)], ['v' => Hero::short($n = Hero::count('forumwright-projects-shown', Repository::query()->where('shown', true))), 't' => trans_choice('projects::admin.hero.projects', (int) $n)]];
        if ($pace !== null && $pace['limit'] > 0) {
            $part = (int) round(100 * ($pace['limit'] - $pace['left']) / $pace['limit']);
            $rings[] = ['v' => $part.'%', 'p' => $part, 'c' => $pace['left'] <= GitHub::LEAVE ? 'wait' : 'ok', 't' => __('projects::admin.hero.limit')];
        }

        return [
            'hero' => new Hero(area: match (true) { ! $on => 'idle', $troubles > 0 => 'needs', default => 'good' }, icon: Icons::svg('code', 28), title: $showing === 0 ? __('projects::admin.hero.none') : Say::many('admin.hero.some', $showing),
                line: $showing === 0 && $many === 0 ? __('projects::admin.hero.none_line') : ($last === null ? __('projects::admin.hero.line_new') : __('projects::admin.hero.line', ['when' => Carbon::parse($last)->diffForHumans()])),
                chip: match (true) { ! $on => ['off', __('projects::admin.hero.off')], $troubles > 0 => ['wait', Say::many('admin.hero.wait', $troubles)], default => ['ok', __('projects::admin.hero.ok')] }, rings: $rings),
            'mine' => $mine ? [route('projects.of', $me->handle), __('projects::admin.hero.mine'), 'eye'] : [route('projects.own'), __('projects::admin.hero.connect'), 'link'],
            'health' => $this->health($pace), 'troubled' => $trouble->with('user')->orderBy('failed_at')->limit(5)->get(), 'troubles' => $troubles,
            'services' => array_map(fn ($s): array => ['key' => $s->key(), 'label' => $s->label(), 'sign' => $s->sign(), 'kind' => $services->named()[$s->key()] ?? null, 'on' => $services->on($s->key()), 'n' => Account::query()->where('service', $s->key())->where('state', '!=', Account::WAITING)->count()], array_values($services->all())),
            'list' => $list, 'many' => $many, 'held' => Member::query()->whereIn('user_id', $members)->where('held', true)->pluck('user_id')->all(),
            'shown' => Repository::query()->whereIn('account_id', $list->modelKeys())->where('shown', true)->groupBy('account_id')->selectRaw('account_id, count(*) as n')->pluck('n', 'account_id')->all(),
        ];
    }

    /**
     * @param  array{limit: int, left: int, until: int}|null  $pace
     * @return list<array{state: string, what: string, help: string}>
     */
    private function health(?array $pace): array
    {
        $say = fn (string $key, array $with = []): string => __('projects::admin.health.'.$key, $with);
        $waits = $pace !== null && $pace['left'] <= GitHub::LEAVE && $pace['until'] > now()->getTimestamp();
        $out = [match (true) {
            $pace === null => ['state' => 'ok', 'what' => $say('github_new'), 'help' => $say('github_help', ['used' => '0', 'limit' => '60', 'most' => (string) (60 - GitHub::LEAVE)])],
            $waits => ['state' => 'wait', 'what' => $say('github_wait'), 'help' => $say('github_wait_help', ['minutes' => (string) max(1, (int) ceil(($pace['until'] - now()->getTimestamp()) / 60))])],
            default => ['state' => 'ok', 'what' => $say('github'), 'help' => $say('github_help', ['used' => (string) ($pace['limit'] - $pace['left']), 'limit' => (string) $pace['limit'], 'most' => (string) max(0, $pace['limit'] - GitHub::LEAVE)])],
        }];
        foreach (app(Services::class)->open() as $host => $s) {
            if (($until = app(Pace::class)->awayUntil($host)) !== null) {
                $out[] = ['state' => 'wait', 'what' => $say('away', ['host' => $s->label()]), 'help' => $say('away_help', ['minutes' => (string) max(1, (int) ceil(($until - now()->getTimestamp()) / 60))])];
            }
        }
        $due = Account::query()->where('state', '!=', Account::WAITING)->whereIn('service', array_keys(app(Services::class)->open()))->where('next_at', '<', now()->subMinutes(30))->exists();
        $ran = Cache::get(Round::RAN);
        $late = $due && ! $waits && ($ran === null || $ran < now()->getTimestamp() - 1800);
        $out[] = ! $late ? ['state' => 'ok', 'what' => $say('work'), 'help' => ($took = Cache::get(Round::TOOK)) === null ? $say('work_help') : Say::many('admin.health.work_took', max(1, (int) $took))]
            : ['state' => 'wait', 'what' => $say('work_late'), 'help' => $ran === null ? $say('work_never_help') : $say('work_late_help', ['when' => Carbon::createFromTimestamp($ran)->diffForHumans()])];

        return $out;
    }
}
