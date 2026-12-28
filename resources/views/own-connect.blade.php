{{-- Three steps: where, that it's theirs, and what shows (that one is the next page). --}}
@php
    $step = $account === null ? 1 : 2;
    $service = $at->label();
    $free = array_diff_key($open, array_flip($taken));
    $first = $keyed !== null && $service === $at->key(); // on somebody's own server most work is private: there the key comes first
@endphp
<div style="display: grid; gap: 14px">
    <section class="pj-set"><span class="pj-ico"><x-fw::icon name="code" size="30" /></span><div class="pj-grow"><h1>{{ __('projects::own.begin.title') }}</h1><p>{{ __('projects::own.begin.text') }}</p></div>
        <ol class="pj-rings">@foreach (['where', 'yours', 'done'] as $i => $name)<x-projects::ring :part="$i < $step ? 1 : 0" :color="$i + 1 < $step ? '#7ce7b0' : '#ffc857'" :under="__('projects::own.step.'.$name)" :aria-current="$i + 1 === $step ? 'step' : null">{{ $i + 1 }}</x-projects::ring>@endforeach</ol></section>{{-- look: lights on the dark band --}}
    <p class="fw-status" role="status" @if ($said === null) hidden @endif>{{ $said }}</p>
    @if ($member->moved !== null)<p class="pj-bad" role="status">{{ __('projects::own.moved', ['name' => $member->moved]) }}</p>@endif
    @if (! $on)<p class="pj-bad" role="status">{{ __('projects::own.no.service') }}</p>@endif
    <section class="fw-card pj-step{{ $step === 1 ? ' is-now' : ' is-done' }}"><span class="pj-num" aria-hidden="true">@if ($step > 1)<x-fw::icon name="check" size="18" />@else 1 @endif</span><div class="pj-grow"><h2>{{ __('projects::own.one.title') }}</h2>
        @if ($step === 1)
            @if (count($free) > 1)<div class="pj-seg pj-which" role="group" aria-label="{{ __('projects::own.one.services') }}">@foreach ($free as $s)<button type="button" wire:key="at-{{ $s->key() }}" wire:click="pick('{{ $s->key() }}')" aria-pressed="{{ $s->key() === $at->key() ? 'true' : 'false' }}">{{ $s->label() }}</button>@endforeach</div>@endif
            <form wire:submit="start"><label class="pj-field"><b>{{ __('projects::own.one.label', ['service' => $service]) }}</b><input type="text" wire:model="name" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="200" required aria-describedby="pj-name-help"></label><p class="pj-mu pj-small" id="pj-name-help">{{ __('projects::own.one.help') }}</p>
                @error('account')<p class="pj-bad" role="alert">{{ $message }}</p>@enderror
                <div class="pj-row pj-do"><button type="submit" class="fw-btn fw-btn-primary" wire:loading.attr="disabled" @disabled(! $on)>{{ __('projects::own.one.do') }}</button>@if ($has)<button type="button" class="fw-btn fw-btn-quiet" wire:click="back">{{ __('projects::own.back') }}</button>@endif</div></form>
        @else
            <p class="pj-row"><span class="pj-sign" aria-hidden="true">{{ $at->sign() }}</span><b>{{ $service }}</b><span class="pj-mu"><bdi>{{ $account->name }}</bdi></span><button type="button" class="fw-btn fw-btn-quiet" wire:click="change" style="margin-inline-start: auto">{{ __('projects::own.one.change') }}</button></p>
        @endif
    </div></section>
    <section class="fw-card pj-step{{ $step === 2 ? ' is-now' : '' }}"><span class="pj-num" aria-hidden="true">2</span><div class="pj-grow"><h2>{{ __('projects::own.two.title') }}</h2>
        @if ($step === 2)
            @if ($first)@include('projects::parts.key')<h3 class="pj-or">{{ __('projects::own.key.without') }}</h3>@endif
            @include('projects::parts.address')
            @if ($keyed !== null && ! $first)<h3 class="pj-or">{{ __('projects::own.key.title') }}</h3>@include('projects::parts.key', ['bare' => true])@endif
        @endif
    </div></section>
    <section class="fw-card pj-step"><span class="pj-num" aria-hidden="true">3</span><div class="pj-grow"><h2>{{ __('projects::own.three.title') }}</h2><p class="pj-mu">{{ __('projects::own.three.text') }}</p></div></section>
    @if (! $has)@include('projects::parts.sees')@endif
</div>
