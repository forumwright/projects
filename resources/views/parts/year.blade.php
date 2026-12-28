{{-- The squares. $weeks of them, the newest at the end; on a page of its own each says its day to a mouse. --}}
@php
    use Forumwright\Projects\{Say, Year};
    $squares = $code->year->squares($code->today, $weeks);
    $since = $code->readingSince();
    $columns = (int) ceil(count($squares) / 7);
    $busiest = $code->busiest();
    $says = __('projects::page.year_says').' '.Say::many('page.changes', $code->changes()).($busiest === null ? '' : ', '.__('projects::page.busiest', ['month' => Say::plain($busiest[0].'-01', 'MMMM')])).'.';
    $names = [];
    foreach ($squares as $i => [$day]) {
        if (str_ends_with($day, '-01') && intdiv($i, 7) < $columns - 1) {
            $names[intdiv($i, 7) + 1] = Say::plain($day, 'MMM');
        }
    }
@endphp
<div class="pj-scroll{{ $weeks < 40 ? ' is-short' : '' }}" role="img" aria-label="{{ $says }}" tabindex="0"><div style="--w: {{ $columns }}">
    <div class="pj-months">@foreach ($names as $at => $name)<span style="grid-column: {{ $at }}">{{ $name }}</span>@endforeach</div>
    <div class="pj-year">@foreach ($squares as [$day, $n, $level])<i class="{{ $since !== null && $day < $since ? 'is-new' : 'l'.$level }}"@if ($titles ?? false) title="{{ __('projects::page.day', ['day' => Say::plain($day, 'MMM D'), 'n' => Say::n($n)]) }}"@endif></i>@endforeach</div>
</div></div>
