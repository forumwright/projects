@php use Forumwright\Projects\{OnPage, Say}; $page = $projects->currentPage(); $n = $projects->total(); @endphp
@extends('forumwright::layouts.app', ['title' => __('projects::block.page.title'), 'full' => true, 'canonical' => route('projects.all', $page > 1 ? ['page' => $page] : []), 'noindex' => $n === 0 || $page > 1, 'description' => __('projects::block.page.about', ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'))])])
@include('projects::parts.files')
@push('head'){!! OnPage::look() !!}@endpush

@section('content')
<div class="pj">
    <section class="pj-band"><div class="pj-in">
        <div class="pj-lede"><h1>{{ __('projects::block.page.title') }}</h1><p class="pj-line">{{ __('projects::block.page.line') }}</p></div>
        @if ($n > 0)<ul class="pj-rings"><x-projects::ring :under="trans_choice('projects::block.page.projects', $n)">{{ Say::short($n) }}</x-projects::ring><x-projects::ring color="#7ce7b0" :under="trans_choice('projects::block.page.members', $members)">{{ Say::short($members) }}</x-projects::ring></ul>@endif{{-- look: a light on the dark band --}}
    </div></section>
    <div class="pj-wrap pjb-page">
        @if ($n > 0)
            @include('projects::parts.many', ['layout' => 'cards', 'card' => 'fw-card', 'h' => 'h2', 'why' => null])
            @if ($projects->hasPages())<div class="pj-do">{{ $projects->links() }}</div>@endif
        @else
            <section class="fw-card pj-card"><h2>{{ __('projects::block.page.none') }}</h2>@auth<p class="pj-mu">{{ __('projects::block.page.none_line') }}</p><p class="pj-do"><x-fw::button href="{{ route('projects.own') }}">{{ __('projects::block.page.connect') }}</x-fw::button></p>@endauth</section>
        @endif
    </div>
</div>
@endsection
