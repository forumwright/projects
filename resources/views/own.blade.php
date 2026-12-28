@extends('forumwright::layouts.app', ['title' => __('projects::own.title'), 'noindex' => true])
@include('projects::parts.files')
@push('head')<script type="module" src="{{ \Forumwright\Projects\Pages\FilesController::url('script') }}"></script>@endpush

@section('content')
<div style="max-inline-size: 892px; margin-inline: auto">
    @include('forumwright::settings.nav')
    <div class="pj pj-own"><livewire:forumwright-projects-own /></div>
</div>
@endsection
