{{-- Projects of many members, each with whose it is. Everything it needs has been read already. --}}
@php use Forumwright\Projects\{Repository, Say}; @endphp
@if ($projects->isEmpty())
    @if ($why !== null)<p class="pb-card pb-none">{{ __('projects::block.empty.'.$why) }}</p>@else<i class="pjb-no" hidden></i>@endif
@else
<div class="pjb"><ul @class(['pjb-all', 'is-rows '.$card => $layout === 'rows', 'is-few' => $layout !== 'rows' && $projects->count() < 3])>
    @foreach ($projects as $p)
        @php $part = $p->part(); $version = $p->versions[0][0] ?? null; $about = $p->says(); @endphp
        <li @class(['pjb-one', $card => $layout !== 'rows']) style="--c: {{ Say::color($p->language) }}">
            <div class="pjb-top"><span class="pjb-sign" aria-hidden="true">{{ Say::first($p->name()) }}</span>@if ($version !== null)<span class="pjb-version"><span class="sr-only">{{ __('projects::block.version') }}</span> <bdi>{{ $version }}</bdi></span>@endif</div>
            <div class="pjb-in"><{{ $h }} class="pjb-name"><a href="{{ $p->account->at()->url($p->path) }}" rel="nofollow ugc noopener" target="_blank"><bdi>{{ $p->name() }}</bdi></a></{{ $h }}>
                @if ($about !== null)<p class="pjb-about"><bdi>{{ $about }}</bdi></p>@endif
                <p class="pjb-meta">@if ($p->language !== null)<span><i class="pjb-dot" aria-hidden="true"></i>{{ $p->language }}</span>@endif @if ($layout === 'rows' && $version !== null)<span class="pjb-version"><span class="sr-only">{{ __('projects::block.version') }}</span> <bdi>{{ $version }}</bdi></span>@endif{{-- where it's narrow; only one of the two shows --}} @if ($part !== null && $part !== Repository::MADE)<span class="pjb-chip">{{ __('projects::page.part.'.$part) }}</span>@endif</p></div>
            <div class="pjb-foot"><a class="pjb-who" href="{{ route('projects.of', $p->user->handle) }}">@include('forumwright::partials.avatar', ['user' => $p->user, 'size' => 34])<span class="sr-only">{{ __('projects::block.by') }} </span><b><bdi>{{ $p->user->display_name }}</bdi></b></a>
                @if ($part === Repository::MADE && $p->pushed_at !== null)<span class="pjb-day"><span class="sr-only">{{ __('projects::block.last') }} </span><time datetime="{{ $p->pushed_at->toIso8601String() }}">{{ Say::day($p->pushed_at) }}</time></span>@endif</div>
        </li>
    @endforeach
</ul></div>
@endif
