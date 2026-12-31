{{-- "Projects" on a page of the page builder. Everybody shares this drawing, so there's only a mark where the list belongs: EachVisitor puts it there for whoever is looking. --}}
@php use Forumwright\Projects\OnPage; @endphp
<div class="pb-w">
    @include('forumwright::pages.head', ['more' => $c['all'] ? route('projects.all') : null, 'words' => __('projects::block.see_all')])
    {!! $d->editing ? OnPage::look().OnPage::list($c, $layout, $guest ? null : auth()->user(), true) : OnPage::mark($c, $layout) !!}
</div>
