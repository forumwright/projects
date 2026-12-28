{{-- Accounts that are proven: what shows, in which order, and for whom. --}}
@php
    use Forumwright\Projects\{Account, Repository, Say, Sweep, TakesKey};
    $proven = $accounts->where('state', Account::PROVEN);
    $gone = $proven->isEmpty();
    $count = $picked->count();
    $changes = $code?->changes() ?? 0;
    $shows = $member->open && ! $member->held;
    $reading = $proven->contains(fn (Account $a): bool => $a->looked_at === null || ! $a->filled);
    $on = $accounts->contains(fn (Account $a): bool => $services->on($a->service));
    $looked = $proven->max('looked_at');
    $next = $proven->min('next_at');
@endphp
<div style="display: grid; gap: 20px" @if ($reading || $picked->contains(fn (Repository $r): bool => $r->work_account !== null && ! $r->work_done)) wire:poll.20s.visible @endif>
    <section class="pj-set is-on"><span class="pj-ico"><x-fw::icon name="code" size="30" /></span><div class="pj-grow">
        <span class="pj-chip{{ $member->held || $gone ? ' is-wait' : '' }}"><x-fw::icon :name="$member->held || $gone ? 'warning' : 'check'" size="14" />{{ __(match (true) { $member->held => 'projects::own.held.chip', $gone => 'projects::data.state.gone', $member->open => 'projects::own.on.chip', default => 'projects::own.open.chip' }) }}</span>
        <h1>{{ $member->open ? trans_choice('projects::own.on.title', $count, ['word' => Say::word($count)]) : __('projects::own.open.title') }}</h1>
        <p>{{ match (true) { ! $member->open => __('projects::own.open.text'), $reading || $looked === null => __('projects::own.on.reading'), default => trans_choice('projects::own.on.looked', $next !== null && Say::day($next) !== __('projects::page.today') ? 2 : 1, ['when' => Say::seen($looked)]) } }}</p>
        <div class="pj-row pj-do">@if (! $member->open)<button type="button" class="fw-btn" wire:click="show" @disabled($gone || ($count === 0 && $changes === 0))>{{ __('projects::own.open.do') }}</button>@elseif ($shows && ! $gone && $on)<a class="fw-btn" href="{{ route('projects.of', $me->handle) }}"><x-fw::icon name="eye" size="18" />{{ __('projects::own.on.see') }}</a>@endif<button type="button" class="fw-btn is-glass" wire:click="again" @disabled(! $on)><x-fw::icon name="projects:again" size="18" />{{ __('projects::own.on.look') }}</button></div></div>
        <ul class="pj-rings">@foreach ([[$count, $found > 0 ? max(.03, $count / $found) : 0, __('projects::own.on.shown'), '#7ce7b0'], [$found, 1, __('projects::own.on.found'), '#a9c4ff'], [$changes, 1, trans_choice('projects::own.on.changes', $changes), '#a9c4ff']] as [$n, $part, $word, $color])<x-projects::ring :part="$n === 0 ? 0 : $part" :$color :under="$word">{{ Say::short($n) }}</x-projects::ring>@endforeach</ul></section>{{-- look: lights on the dark band --}}
    <p class="fw-status" role="status" @if ($said === null) hidden @endif>{{ $said }}</p>
    @if ($member->held)<p class="pj-bad" role="status">{{ __('projects::own.held.text') }}</p>@endif
    @if ($member->moved !== null)<p class="pj-bad" role="status">{{ __('projects::own.moved', ['name' => $member->moved]) }}</p>@endif
    @foreach ($accounts as $a)
        @php $service = $a->label(); $why = ['key' => 'refused', 'gone' => 'gone'][$a->trouble] ?? ($a->state === Account::GONE ? 'gone' : null); $since = $a->gone_at ?? $a->failed_at ?? now(); @endphp
        @if (! $services->on($a->service))<p class="pj-bad" role="status">{{ __('projects::own.off', ['service' => $service]) }}</p>@endif
        @if ($why !== null)<section class="fw-card pj-card pj-trouble"><span class="pj-ico is-wait"><x-fw::icon name="warning" size="26" /></span><div class="pj-grow"><h2>{{ __('projects::own.'.$why.'.title', ['service' => $service]) }}</h2><p class="pj-mu">{{ __('projects::own.'.$why.'.text', ['since' => Say::date($since), 'day' => Say::date($since->copy()->addDays(Sweep::KEEPS))]) }}</p></div>@if ($why === 'refused' && $rekey !== $a->id)<button type="button" class="fw-btn fw-btn-primary" wire:click="newKey({{ $a->id }})">{{ __('projects::own.key.renew') }}</button>@endif</section>
        @elseif ($a->trouble === 'silent')<p class="pj-mu pj-small">{{ __('projects::own.silent', ['service' => $service]) }}</p>@endif
    @endforeach
    @if ($code !== null && ! $member->open)@include('projects::card', ['user' => $me, 'preview' => true])@endif

    <section class="fw-card pj-card" aria-labelledby="pj-pick"><div class="pj-head"><h2 id="pj-pick"><x-fw::icon name="projects:folder" size="20" />{{ __('projects::own.pick.title') }}</h2>@if ($found > 0)<label class="pj-find"><span class="sr-only">{{ __('projects::own.pick.find', ['n' => Say::n($found)]) }}</span><input type="search" wire:model.live.debounce.300ms="find" placeholder="{{ __('projects::own.pick.find', ['n' => Say::n($found)]) }}" autocomplete="off"></label>@endif</div>
        <p class="pj-mu pj-small" style="margin-block-end: 10px">{{ __(match (true) { $found === 0 && ! $reading => 'projects::own.pick.empty', $count === 0 => 'projects::own.pick.none', default => 'projects::own.pick.help' }) }}</p>
        @error('pick')<p class="pj-bad" role="alert">{{ $message }}</p>@enderror
        <ul class="pj-pick" data-pj-sort>@foreach ($picked as $r)@include('projects::parts.pick', ['held' => true])@endforeach</ul>
        @if ($left > 0 || $find !== '')<h3 class="pj-sub">{{ __('projects::own.pick.rest') }}</h3>@endif
        <ul class="pj-pick">@foreach ($rest as $r)@include('projects::parts.pick', ['held' => false])@endforeach</ul>
        @if ($rest->isEmpty() && $find !== '')<p class="pj-mu" role="status">{{ __('projects::own.pick.nobody') }}</p>@endif
        <p class="pj-row pj-foot">@if ($left > $rest->count() && $find === '')<button type="button" class="fw-btn fw-btn-ghost" wire:click="further">{{ __('projects::own.pick.more', ['n' => Say::n($left - $rest->count())]) }}</button>@endif @if ($found > 0)<span class="pj-mu pj-small">{{ __('projects::own.pick.only_you') }}</span>@endif</p></section>
    @include('projects::parts.sees')
    <section class="fw-card pj-card" aria-labelledby="pj-accounts"><div class="pj-head"><h2 id="pj-accounts"><x-fw::icon name="link" size="20" />{{ trans_choice('projects::own.accounts', $accounts->count()) }}</h2>@if ($free)<button type="button" class="fw-btn fw-btn-ghost" wire:click="another"><x-fw::icon name="plus" size="18" />{{ __('projects::own.another') }}</button>@endif</div>
        <ul class="pj-list">@foreach ($accounts as $a)@php $at = $a->at(); $service = $at->label(); @endphp<li wire:key="account-{{ $a->id }}"><span class="pj-sign" aria-hidden="true">{{ $at->sign() }}</span><span class="pj-grow pj-place" style="flex-basis: 200px"><b><bdi>{{ Say::place($a) }}</bdi></b>@if ($services->nameable($a->service))<button type="button" class="pj-grip pj-pen" wire:click="nameServer({{ $a->id }})" aria-label="{{ __('projects::own.called.do', ['host' => $service]) }}"><x-fw::icon name="edit" size="17" /></button>@endif<small>@if ($a->called !== null)<bdi>{{ $service }}</bdi> · @endif<bdi>{{ __($a->secret === null ? 'projects::own.line' : 'projects::own.line_key', ['name' => $a->name, 'day' => Say::date($a->proven_at ?? now())]) }}</bdi></small></span>@if ($at instanceof TakesKey && $rekey !== $a->id)<button type="button" class="fw-btn fw-btn-quiet" wire:click="newKey({{ $a->id }})">{{ __($a->secret === null ? 'projects::own.key.add' : 'projects::own.key.renew') }}</button>@endif<button type="button" class="fw-btn fw-btn-quiet" wire:click="disconnect({{ $a->id }})" wire:confirm="{{ __('projects::own.sure', ['name' => $a->name]) }}">{{ __('projects::own.disconnect') }}</button>
            @if ($calling === $a->id)<form class="pj-row" style="flex-basis: 100%" wire:submit="serverNamed"><label class="pj-field" style="flex: 0 1 420px; min-inline-size: 0"><b>{{ __('projects::own.called.label', ['host' => $service]) }}</b><input type="text" wire:model="called" maxlength="{{ \Forumwright\Projects\OwnName::MOST }}" placeholder="{{ $service }}" autocomplete="off" aria-describedby="pj-called-help" x-init="$el.focus()"></label><button type="submit" class="fw-btn fw-btn-primary" style="align-self: flex-end">{{ __('projects::own.pick.keep') }}</button>
                @error('called')<p class="pj-bad" role="alert" style="flex-basis: 100%">{{ $message }}</p>@enderror<p class="pj-mu pj-small" id="pj-called-help" style="flex-basis: 100%">{{ __('projects::own.called.help', ['host' => $service]) }}</p></form>@endif
            @if ($rekey === $a->id && $at instanceof TakesKey)<div style="flex-basis: 100%"><h3>{{ __('projects::own.key.new', ['name' => $a->name]) }}</h3>@include('projects::parts.key', ['bare' => true, 'first' => true, 'keyed' => $at, 'on' => $services->on($a->service)])<p class="pj-row"><button type="button" class="fw-btn fw-btn-quiet" wire:click="back">{{ __('projects::own.back') }}</button></p></div>@endif</li>@endforeach</ul>
        <p class="pj-mu pj-small pj-foot">{{ __('projects::own.forgets') }}</p></section>
</div>
