{{-- On a profile, under its head. --}}
@php
    use Forumwright\Projects\Say;
    $changes = $code->changes();
    $busiest = $code->busiest();
    $since = $code->readingSince();
    [$languages, $many] = $code->languages();
    $first = $code->first(3);
    $n = $code->versionsIn(30);
    $first3 = array_slice(array_filter($languages, fn (array $l): bool => $l[0] !== null), 0, 3);
@endphp
@include('projects::parts.files')
<section class="pj fw-card pj-card" aria-labelledby="pj-code">
    <div class="pj-head"><h2 id="pj-code"><x-fw::icon name="code" size="20" />{{ __('projects::page.card') }}</h2><span class="pj-row">@if ($since !== null)<span class="pj-chip is-wait"><x-fw::icon name="clock" size="14" />{{ __(auth()->user()?->is($user) ? 'projects::page.reading' : 'projects::page.reading_others') }}</span>@else<span class="pj-chip is-ok"><x-fw::icon name="check" size="14" />{{ __('projects::page.proven') }}</span>@endif
        @unless ($preview ?? false)<a class="pj-more" href="{{ route('projects.of', $user->handle) }}">{{ __('projects::page.all_of_it') }}</a>@endunless</span></div>
    <div class="{{ $first === [] ? '' : 'pj-two' }}">
        <div>
            <p class="pj-fact"><b>{{ Say::n($changes) }}</b> {{ trans_choice($since === null ? 'projects::page.changes_word' : 'projects::page.so_far_word', $changes) }}<span class="pj-mu">@if ($since !== null), {{ __('projects::page.back_to', ['day' => Say::plain($since)]) }}@elseif ($busiest !== null), {{ __('projects::page.busiest', ['month' => Say::plain($busiest[0].'-01', 'MMMM')]) }}@endif</span></p>
            @include('projects::parts.year', ['weeks' => $first === [] ? 53 : 30])
            @if ($since !== null)<div class="pj-meter" role="progressbar" aria-valuenow="{{ $code->readSoFar() }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('projects::page.reading_part') }}"><i style="inline-size: {{ $code->readSoFar() }}%"></i></div>@if (auth()->user()?->is($user))<p class="pj-mu pj-small">{{ __('projects::page.reading_help', ['service' => ($code->accounts->firstWhere('filled', false) ?? $code->accounts->first())->label()]) }}</p>@endif
            @elseif ($languages !== [])<div class="pj-bar" aria-hidden="true">@foreach ($languages as [$name, $part])<i style="--c: {{ Say::color($name) }}; flex: {{ max(1, $part) }}"></i>@endforeach</div>
            <p class="pj-legend">@foreach ($first3 as [$name, $part])<span><i class="pj-dot" style="--c: {{ Say::color($name) }}" aria-hidden="true"></i>{{ __('projects::page.percent', ['name' => $name, 'n' => $part]) }}</span>@endforeach @if ($many > count($first3))<span>{{ __('projects::page.and_more', ['n' => Say::n($many - count($first3))]) }}</span>@endif</p>@endif
        </div>
        @if ($first !== [])<div><h3>{{ __('projects::page.newest') }}</h3>@include('projects::parts.versions', ['list' => $first])@if ($n > count($first))<p class="pj-mu pj-small">{{ Say::many('page.versions', $n) }}</p>@endif</div>@endif
    </div>
</section>
