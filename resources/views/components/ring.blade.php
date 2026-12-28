{{-- A number in a ring on a dark band. $part is how much of it is lit, from 0 to 1. look: its color is a light on that band --}}
@props(['part' => 1, 'color' => '#a9c4ff', 'under'])
@php $round = 2 * M_PI * 36; @endphp
<li {{ $attributes }}><span class="pj-ring" style="--c: {{ $color }}"><svg viewBox="0 0 78 78" aria-hidden="true"><circle cx="39" cy="39" r="36" />@if ($part > 0)<circle class="is-lit" cx="39" cy="39" r="36" stroke-dasharray="{{ round($round * min(1, $part), 1) }} {{ round($round, 1) }}" transform="rotate(-90 39 39)" />@endif</svg><b>{{ $slot }}</b></span>{{ $under }}</li>{{-- look: a light on the dark band --}}
