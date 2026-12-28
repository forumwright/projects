{{-- A key that can only read what they did. It never comes back to a page. --}}
@unless ($bare ?? false)<h3>{{ __('projects::own.key.title') }}</h3>@endunless
<p>{{ __('projects::own.key.text', ['service' => $service]) }}</p>
<ul class="pj-dots">@foreach (__('projects::own.key.list') as $line)<li>{{ $line }}</li>@endforeach</ul>
<form x-data x-on:submit.prevent="$wire.unlock($refs.key.value); $refs.key.value = ''"><label class="pj-field"><b>{{ __('projects::own.key.label') }}</b><input type="password" x-ref="key" wire:ignore.self autocomplete="off" spellcheck="false" maxlength="300" required></label>
    @error('key')<p class="pj-bad" role="alert">{{ $message }}</p>@enderror
    <div class="pj-row pj-do"><button type="submit" class="fw-btn {{ $first ? 'fw-btn-primary' : 'fw-btn-ghost' }}" wire:loading.attr="disabled" wire:target="unlock" @disabled(! $on)><x-fw::icon name="lock" size="18" /><span wire:loading.remove wire:target="unlock">{{ __('projects::own.key.do') }}</span><span wire:loading wire:target="unlock">{{ __('projects::own.key.trying') }}</span></button><a class="fw-btn fw-btn-quiet" href="{{ $keyed->keys() }}" target="_blank" rel="noopener"><x-fw::icon name="link" size="18" />{{ __('projects::own.key.open', ['service' => $service]) }}</a></div></form>
<div class="pj-note"><x-fw::icon name="shield" size="20" /><p><b>{{ __('projects::own.key.note') }}</b> {{ __('projects::own.key.note_text', ['service' => $service]) }} {{ __('projects::own.key.runner') }}</p></div>
