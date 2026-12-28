@php
    use Forumwright\Projects\{Repository, Say};
    $changes = $code->changes();
    $since = $code->readingSince();
    $busiest = $code->busiest();
    [$languages, $many] = $code->languages();
    $versions = $code->newest(6);
    $n30 = $code->versionsIn(30);
    $count = $code->projects->count();
    $each = $code->projects->countBy('account_id');
    $elsewhere = $code->elsewhere();
    $all = Say::many('page.all_changes', $changes);
    $looked = $code->accounts->max('looked_at');
@endphp
@extends('forumwright::layouts.app', ['title' => __('projects::page.title', ['name' => $user->display_name]), 'full' => true, 'canonical' => route('projects.of', $user->handle), 'noindex' => ! $code->indexed, 'ogType' => 'profile',
    'description' => $since === null && $changes > 0 ? __('projects::page.about_page_long', ['changes' => ucfirst(Say::many('page.changes', $changes)), 'versions' => Say::many('page.versions', $n30), 'projects' => $code->projects->take(4)->map->name()->implode(', ')]) : __('projects::page.about_page', ['name' => $user->display_name])])
@include('projects::parts.files')
@push('head')<script type="module" src="{{ \Forumwright\Projects\Pages\FilesController::url('script') }}"></script>@endpush

@section('content')
<div class="pj">
    <section class="pj-band"><div class="pj-in">
        <span class="pj-face"><x-fw::avatar :member="$user" :size="108" alt="" /></span>
        <div class="pj-lede"><h1><bdi>{{ $user->display_name }}</bdi></h1>@if ($about['line'] !== null)<p class="pj-line"><bdi>{{ $about['line'] }}</bdi></p>@endif
            <p class="pj-row"><span class="pj-chip is-ok"><x-fw::icon name="check" size="14" />{{ trans_choice('projects::page.proven_long', $code->accounts->count()) }}</span>@if ($about['jobs'] !== null)<span class="pj-chip">{{ __('projects::page.open_to', ['what' => $about['jobs']]) }}</span>@endif</p></div>
        @if ($changes > 0 || $n30 > 0)<ul class="pj-rings">@if ($changes > 0)<x-projects::ring :part="$since === null ? 1 : $code->readSoFar() / 100" :under="trans_choice($since === null ? 'projects::page.changes_word' : 'projects::page.so_far_word', $changes)">{{ Say::short($changes) }}</x-projects::ring>@endif @if ($n30 > 0)<x-projects::ring color="#7ce7b0" :under="trans_choice('projects::page.versions_ring', $n30)">{{ Say::short($n30) }}</x-projects::ring>@endif</ul>@endif{{-- look: a light on the dark band --}}
    </div></section>
    <div class="pj-wrap">
        <nav class="pj-tabs" aria-label="{{ __('projects::page.sections') }}"><a href="{{ route('forumwright.profile', $user->handle) }}">{{ __('projects::page.profile') }}</a><x-forumwright::slot name="profile.tabs" :user="$user" /><a href="{{ route('forumwright.profile.followers', $user->handle) }}">{{ __('projects::page.followers') }} <span>{{ Say::n($user->followers_count) }}</span></a></nav>
        <div class="pj-cols">
            <div class="pj-main">
                <section class="fw-card pj-card" aria-labelledby="pj-year"><div class="pj-head"><h2 id="pj-year"><x-fw::icon name="sparkle" size="20" />{{ __('projects::page.year') }}</h2>@if ($since !== null)<span class="pj-chip is-wait"><x-fw::icon name="clock" size="14" />{{ __('projects::page.reading_others') }}</span>@else<span class="pj-mu">{{ trans_choice('projects::page.elsewhere', $elsewhere, ['all' => $all, 'n' => Say::n($elsewhere)]) }}</span>@endif</div>
                    @include('projects::parts.year', ['weeks' => 53, 'titles' => true])
                    <p class="pj-mu pj-small pj-foot">{{ $since !== null ? Say::many('page.so_far', $changes).', '.__('projects::page.back_to', ['day' => Say::plain($since)]).'.' : ($busiest === null ? __('projects::page.square_foot') : __('projects::page.busiest_foot', ['month' => Say::plain($busiest[0].'-01', 'MMMM')])) }}</p>
                    @if ($since === null && $changes > 0)<details class="pj-table"><summary>{{ __('projects::page.by_month') }}</summary><dl>@foreach (array_reverse($code->year->months($code->today)) as $month => $n)<div><dt>{{ Say::plain($month.'-01', 'MMMM YYYY') }}</dt><dd>{{ Say::n($n) }}</dd></div>@endforeach</dl></details>@endif</section>
                @if ($versions !== [])<section class="fw-card pj-card" aria-labelledby="pj-newest"><div class="pj-head"><h2 id="pj-newest"><x-fw::icon name="tag" size="20" />{{ __('projects::page.newest') }}</h2>@if ($n30 > 0)<span class="pj-mu">{{ __('projects::page.versions_short', ['n' => Say::n($n30)]) }}</span>@endif</div>@include('projects::parts.versions', ['list' => $versions, 'two' => count($versions) > 1])</section>@endif
                @if ($count > 0)<section class="fw-card pj-card" aria-labelledby="pj-projects"><div class="pj-head"><h2 id="pj-projects"><x-fw::icon name="projects:folder" size="20" />{{ __('projects::page.projects') }}</h2>@if ($count > 6)<a class="pj-more pj-all" href="#pj-all">{{ __('projects::page.show_all', ['n' => Say::n($count)]) }}</a>@endif</div>
                    <ul class="pj-projects" id="pj-all">@foreach ($code->projects as $p)@include('projects::parts.project')@endforeach</ul></section>@endif
            </div>
            <aside class="pj-side">
                @if ($languages !== [])<section class="fw-card pj-card" aria-labelledby="pj-languages"><div class="pj-head"><h2 id="pj-languages">{{ __('projects::page.languages') }}</h2></div>
                    @php $round = 2 * M_PI * 53; $at = 0; $sum = max(1, array_sum(array_column($languages, 1))); @endphp
                    <div class="pj-langs"><div class="pj-donut" aria-hidden="true"><svg width="124" height="124" viewBox="0 0 124 124">@foreach ($languages as [$name, $part])@php $long = $round * $part / $sum; @endphp<circle cx="62" cy="62" r="53" style="--c: {{ Say::color($name) }}" stroke-dasharray="{{ round(max(1, $long - (count($languages) > 1 ? 3 : 0)), 1) }} {{ round($round, 1) }}" stroke-dashoffset="{{ round(-$at, 1) }}" transform="rotate(-90 62 62)" />@php $at += $long; @endphp @endforeach</svg><div><b>{{ $many }}</b>{{ trans_choice('projects::page.languages_word', $many) }}</div></div>
                        <ul>@foreach ($languages as [$name, $part])<li><i class="pj-dot" style="--c: {{ Say::color($name) }}" aria-hidden="true"></i><span>{{ $name ?? __('projects::page.other') }}</span><b>{{ $part === 0 ? '<1' : $part }}%</b></li>@endforeach</ul></div></section>@endif
                <section class="fw-card pj-card" aria-labelledby="pj-where"><div class="pj-head"><h2 id="pj-where">{{ __('projects::page.where') }}</h2></div>
                    <ul class="pj-list">@foreach ($code->accounts as $a)<li><span class="pj-sign" aria-hidden="true">{{ $a->at()->sign() }}</span><span class="pj-grow"><a class="pj-place" href="{{ $a->at()->profile($a->name) }}"@if ($a->called !== null) title="{{ $a->at()->label() }}"@endif rel="nofollow ugc noopener" target="_blank"><b><bdi>{{ Say::place($a) }}</bdi></b></a><span class="pj-row"><small class="pj-grow">{{ Say::together(Say::many('page.where_line', $each[$a->id] ?? 0, ['name' => $a->name])) }}</small><span class="pj-chip is-ok"><x-fw::icon name="check" size="14" />{{ __('projects::page.proven') }}</span></span></span></li>@endforeach</ul>
                    @if ($looked !== null)<p class="pj-mu pj-small pj-foot">{{ __('projects::page.looked', ['when' => Say::seen($looked)]) }}</p>@endif</section>
            </aside>
        </div>
    </div>
</div>
@endsection
