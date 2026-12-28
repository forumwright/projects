{{-- On the site's own privacy page (Extend\View::slot, legal.privacy.after). --}}
<h2>{{ __('projects::data.privacy.title') }}</h2>
<ul>@foreach (__('projects::data.privacy.list') as $line)<li>{{ $line }}</li>@endforeach</ul>
