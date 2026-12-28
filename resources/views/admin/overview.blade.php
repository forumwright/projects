@php
    use Forumwright\Projects\{Account, Say};
    use Forumwright\View\Icons;
    $say = fn (string $key, array $with = []): string => __('projects::admin.'.$key, $with);
@endphp
<x-filament-panels::page>
<div class="pja">
    @include('projects::admin.style')
    <x-forumwright::admin.hero :hero="$hero"><a class="fh-do" href="{{ $mine[0] }}">{{ Icons::svg($mine[2], 18) }}{{ $mine[1] }}</a></x-forumwright::admin.hero>

    <section class="pja-card"><h3>{{ $say('health.title') }}</h3><ul class="pja-list is-health">
        @foreach ($health as $row)<li class="is-{{ $row['state'] }}"><i>{{ Icons::svg($row['state'] === 'ok' ? 'check' : 'clock', 16) }}</i><span class="pja-grow"><b>{{ $row['what'] }}</b><small>{{ $row['help'] }}</small></span></li>@endforeach
        @foreach ($troubled as $a)<li class="is-wait" wire:key="trouble-{{ $a->id }}"><i>{{ Icons::svg('warning', 16) }}</i><span class="pja-grow"><b>{{ $say('health.gone', ['name' => $a->user->display_name]) }}</b><small>{{ $a->trouble === 'gone' ? trans_choice('projects::admin.health.gone_help', max(0, 3 - $a->fails), ['name' => $a->name, 'service' => $a->at()->label(), 'since' => Say::day($a->failed_at ?? now())]) : $say($a->trouble === 'key' ? 'health.key_help' : 'health.silent_help', ['name' => $a->name, 'service' => $a->at()->label(), 'since' => Say::day($a->failed_at ?? now())]) }}</small></span><button type="button" class="pja-btn" wire:click="again({{ $a->id }})">{{ $say('health.again') }}</button></li>@endforeach
        @if ($troubles > $troubled->count())<li class="pja-mu">{{ $say('health.most', ['n' => Say::n($troubles - $troubled->count())]) }}</li>@endif</ul></section>

    <section class="pja-card"><h3>{{ $say('services.title') }}</h3><ul class="pja-list">
        @foreach ($services as $s)<li wire:key="service-{{ $s['key'] }}"><span class="pja-sign" aria-hidden="true">{{ $s['sign'] }}</span><span class="pja-grow"><b id="pja-{{ $s['key'] }}">{{ $s['label'] }}</b><small>@if ($s['kind'] !== null){{ $say('services.named', ['kind' => $s['kind']]) }} · @endif{{ Say::many('admin.services.accounts', $s['n']) }}@unless ($s['on']). {{ $say('services.off') }}@endunless</small></span>@if ($s['kind'] !== null)<button type="button" class="pja-btn" wire:click="takeOut('{{ $s['key'] }}')" wire:confirm="{{ $say('services.sure', ['host' => $s['key']]) }}">{{ $say('services.out') }}</button>@endif<button type="button" class="pja-sw" role="switch" aria-checked="{{ $s['on'] ? 'true' : 'false' }}" aria-labelledby="pja-{{ $s['key'] }}" wire:click="flip('{{ $s['key'] }}')"><i></i></button></li>@endforeach</ul>
        <form class="pja-name-it" wire:submit="nameServer"><label class="pja-find"><b>{{ $say('services.name') }}</b><input type="text" wire:model="server" maxlength="200" placeholder="git.example.org" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" inputmode="url" required aria-describedby="pja-name-help"></label><button type="submit" class="pja-btn" wire:loading.attr="disabled" wire:target="nameServer">{{ $say('services.add') }}</button><small id="pja-name-help">{{ $say('services.name_help') }}</small>@error('server')<p class="pja-no" role="alert">{{ $message }}</p>@enderror</form>
        <p class="pja-mu">{{ $say('services.only') }} {{ $say('busier') }}</p></section>

    <section class="pja-card"><div class="pja-top"><h3>{{ $say('accounts.title') }}</h3>@if ($many > 5 || $find !== '')<label class="pja-find"><span class="sr-only">{{ $say('accounts.find') }}</span><input type="search" wire:model.live.debounce.300ms="find" placeholder="{{ $say('accounts.find') }}" autocomplete="off"></label>@endif</div><ul class="pja-list">
        @forelse ($list as $a)
            @php $down = in_array($a->user_id, $held, true); $n = (int) ($shown[$a->id] ?? 0); [$word, $sign] = match (true) { $down => ['held', 'is-bad'], $a->state === Account::PROVEN => ['proven', 'is-ok'], $a->state === Account::GONE => ['gone', 'is-bad'], default => ['waiting', 'is-wait'] }; @endphp
            <li wire:key="account-{{ $a->id }}"><x-fw::avatar :member="$a->user" :size="42" alt="" /><span class="pja-grow"><a class="pja-name" href="{{ route('forumwright.profile', $a->user->handle) }}"><bdi>{{ $a->user->display_name }}</bdi></a><small>{{ Say::many('admin.accounts.line', $n, ['name' => $a->name, 'service' => $a->at()->label(), 'when' => $a->looked_at === null ? $say($a->state === Account::PROVEN ? 'accounts.reading' : 'accounts.never') : $say('accounts.looked', ['when' => Say::seen($a->looked_at)])]) }}@if ($a->called !== null) · <bdi>{{ $say('accounts.called', ['name' => $a->called]) }}</bdi>@endif</small></span>
                <span class="pja-chip {{ $sign }}">{{ $say('accounts.'.$word) }}</span>@if ($a->state === Account::PROVEN || $down)<button type="button" class="pja-btn" wire:click="hold({{ $a->user_id }})" @unless ($down) wire:confirm="{{ $say('accounts.sure', ['name' => $a->user->display_name]) }}" @endunless>{{ $say($down ? 'accounts.let' : 'accounts.hold') }}</button>@endif</li>
        @empty<li class="pja-mu">{{ $say('accounts.none') }}</li>
        @endforelse</ul>
        @if ($many > $list->count())<p class="pja-mu">{{ Say::many('admin.accounts.more', $many - $list->count()) }}</p>@endif</section>
    <p class="pja-tell">{{ Icons::svg('eye', 20) }}<span>{{ $say('note') }}</span></p>
</div>
</x-filament-panels::page>
