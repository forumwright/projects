<?php

namespace Forumwright\Projects\Pages;

use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Forumwright\Projects\Account;
use Forumwright\Projects\Connect;
use Forumwright\Projects\Member;
use Forumwright\Projects\Repository;
use Forumwright\Projects\Round;
use Forumwright\Projects\Service;
use Forumwright\Projects\Services;
use Forumwright\Projects\Shown;
use Forumwright\Projects\TakesKey;
use Forumwright\Projects\Text;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/** A member's own side: connecting accounts, and then what shows and who sees it. Everything here is about whoever is signed in. */
final class Own extends Component
{
    /** So many that aren't on the page stand there from the beginning. */
    private const REST = 5;

    /** Which service they're about to connect. */
    public string $service = '';

    /** What they type as their name there. */
    public string $name = '';

    /** The account that gets another key. */
    public ?int $rekey = null;

    public string $find = '';

    public int $more = self::REST;

    /** They want another account than the one that waits. */
    public bool $other = false;

    /** They have one, and connect one more. */
    public bool $adding = false;

    /** The project they're changing: its title, and the private one that counts for it. */
    public ?int $naming = null;

    public string $title = '';

    /** The account whose server gets a name of its own. */
    public ?int $calling = null;

    public string $called = '';

    /** What's said after pressing something, once. */
    private ?string $said = null;

    public function pick(string $service, Services $services): void
    {
        $this->service = $services->on($service) ? $service : '';
        $this->resetErrorBag();
    }

    public function start(Connect $connect, Services $services): void
    {
        $this->resetErrorBag();
        $connect->start($this->me(), $this->chosen($services)->key(), mb_substr($this->name, 0, 200));
        $this->reset('name', 'other');
    }

    public function change(Services $services): void
    {
        $this->service = $services->on($this->service) ? $this->service : (Connect::waiting($this->me())->service ?? '');
        $this->other = true;
        $this->resetErrorBag();
    }

    public function look(Connect $connect): void
    {
        $this->resetErrorBag();
        $me = $this->me();
        $account = Connect::waiting($me);
        if ($account !== null) {
            $connect->look($me, $account);
            $this->reset('adding', 'service');
            $this->js('scrollTo(0, 0)'); // what comes now begins at the top
        }
    }

    /** The key comes with this one press and is no property: those go back to the browser with every answer. */
    public function unlock(#[\SensitiveParameter] string $key, Connect $connect): void
    {
        $key = mb_substr($key, 0, 300);
        $this->resetErrorBag();
        $me = $this->me();
        $account = $this->rekey === null ? Connect::waiting($me) : Connect::accounts($me)->find($this->rekey);
        if ($account !== null) {
            $connect->key($me, $account, $key);
            $this->said = $this->rekey === null ? null : __('projects::own.key.done');
            $this->rekey === null ? $this->js('scrollTo(0, 0)') : null;
            $this->reset('adding', 'service', 'rekey');
        }
    }

    public function another(): void
    {
        $this->reset('adding', 'other', 'service', 'name', 'rekey');
        $this->adding = true;
    }

    public function back(): void
    {
        $this->reset('adding', 'other', 'service', 'name', 'rekey');
        $this->resetErrorBag();
    }

    public function newKey(int $id): void
    {
        $this->back();
        $this->rekey = Connect::accounts($this->me())->find($id)?->id;
    }

    /** It goes on their profile, once they've seen what it shows. */
    public function show(): void
    {
        if (Connect::accounts($this->me())->contains('state', Account::PROVEN)) {
            Member::of($this->me())->update(['open' => true, 'no_thanks' => false]);
            $this->said = __('projects::own.open.done');
        }
    }

    /** A look before the next one is due. */
    public function again(Connect $connect): void
    {
        $this->said = $connect->again($this->me());
    }

    public function flip(int $id): void
    {
        $r = $this->projects()->whereKey($id)->first();
        if ($r === null) {
            return;
        }
        if (! $r->shown && $this->projects()->where('shown', true)->count() >= Repository::SHOWN) {
            $this->addError('pick', __('projects::own.pick.most', ['n' => Repository::SHOWN]));

            return;
        }
        $this->resetErrorBag();
        $r->update(['shown' => ! $r->shown, 'place' => $r->shown ? 0 : 1 + (int) $this->projects()->where('shown', true)->max('place')]);
        if ($r->shown && $r->asked_at === null) {
            Round::soon($r->account, Account::DETAILS);
        }
    }

    /** "core" is a fine name for a folder, and says little on a page. */
    public function rename(int $id): void
    {
        $r = $this->projects()->whereKey($id)->where('shown', true)->first();
        [$this->naming, $this->title] = [$r?->id, $r->title ?? ''];
        $this->resetErrorBag();
    }

    /** @param  string  $work  the name of a private project that counts for it. Like a key, it's no property */
    public function named(Connect $connect, string $work = ''): void
    {
        $r = $this->projects()->whereKey($this->naming)->where('shown', true)->first();
        $work = mb_substr(trim($work), 0, 250);
        $this->resetErrorBag();
        if ($r !== null) {
            $r->update(['title' => Text::line($this->title, 80)]);
            if ($work !== '') {
                $connect->count($this->me(), $r, $work);
                $this->said = __('projects::own.work.done');
            }
        }
        $this->reset('naming', 'title');
    }

    /** The private one doesn't count anymore. */
    public function uncount(Connect $connect): void
    {
        $r = $this->projects()->whereKey($this->naming)->first();
        $r === null ?: $connect->count($this->me(), $r, '');
    }

    /** A server's address says little to people. */
    public function nameServer(int $id, Services $services): void
    {
        $a = Connect::accounts($this->me())->find($id);
        [$this->calling, $this->called] = $a !== null && $services->nameable($a->service) ? [$a->id, $a->called ?? ''] : [null, ''];
        $this->resetErrorBag();
    }

    public function serverNamed(Connect $connect): void
    {
        $this->resetErrorBag();
        $a = Connect::accounts($this->me())->find($this->calling);
        $a === null ?: $connect->call($a, mb_substr($this->called, 0, 300));
        $this->reset('calling', 'called');
    }

    /** @param  array<int, mixed>  $order  the numbers of what's shown, as they stand now */
    public function sort(array $order): void
    {
        $shown = $this->projects()->where('shown', true)->orderBy('place')->orderBy('id')->get()->keyBy('id');
        $ids = array_values(array_intersect(array_unique(array_filter($order, is_int(...))), $shown->modelKeys()));
        foreach ([...$ids, ...array_diff($shown->modelKeys(), $ids)] as $i => $id) {
            $shown[$id]->update(['place' => $i + 1]);
        }
    }

    public function sees(string $who): void
    {
        if (in_array($who, Dossiers::VISIBILITY, true)) {
            Member::of($this->me())->update(['sees' => $who]);
        }
    }

    public function further(): void
    {
        $this->more = 1000;
    }

    public function disconnect(int $id, Connect $connect): void
    {
        $account = Connect::accounts($this->me())->find($id);
        if ($account !== null) {
            $this->reset();
            $this->said = $connect->end($account);
        }
    }

    public function render(Shown $shown, Services $services): View
    {
        $me = $this->me();
        $accounts = Connect::accounts($me);
        $data = ['me' => $me, 'member' => Member::of($me), 'services' => $services, 'open' => $services->open(), 'said' => $this->said];
        if ($accounts->isEmpty() || $this->adding) {
            $account = $this->other ? null : Connect::waiting($me);
            $at = $account?->at() ?? $this->chosen($services);

            return view('projects::own-connect', $data + ['account' => $account, 'at' => $at, 'on' => $services->on($at->key()), 'keyed' => $at instanceof TakesKey ? $at : null, 'has' => $accounts->isNotEmpty(), 'taken' => $accounts->pluck('service')->all()]);
        }
        $find = trim(mb_substr($this->find, 0, 60));
        $rest = $this->projects()->where('shown', false)->whereNull('missing_at')->when($find !== '', fn ($q) => $q->whereRaw("lower(path) like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($find)).'%']));

        return view('projects::own-box', $data + [
            'accounts' => $accounts, 'code' => $shown->preview($me), 'picked' => $this->projects()->with('account')->where('shown', true)->orderBy('place')->orderBy('id')->get(), 'found' => $this->projects()->whereNull('missing_at')->count(), 'left' => (clone $rest)->count(),
            'rest' => $rest->with('account')->orderBy('copy')->orderByDesc('changes')->orderByRaw('case when pushed_at is null then 1 else 0 end')->orderByDesc('pushed_at')->orderBy('id')->limit($find === '' ? max(1, min(1000, $this->more)) : 50)->get(),
            'counts' => $accounts->contains(fn (Account $a): bool => $a->secret !== null), 'free' => array_diff_key($services->open(), array_flip($accounts->pluck('service')->all())) !== [],
        ]);
    }

    /** The service of the first step: theirs, or the first one that's still free. */
    private function chosen(Services $services): Service
    {
        $taken = Connect::accounts($this->me())->pluck('service')->all();
        $free = array_diff_key($services->open(), array_flip($taken));

        return $free[$this->service] ?? (reset($free) ?: $services->get('github'));
    }

    /** @return Builder<Repository> */
    private function projects(): Builder
    {
        return Repository::query()->where('user_id', $this->me()->id);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User && $me->hasVerifiedEmail(), 403);

        return $me;
    }
}
