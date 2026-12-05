{{-- $state: info, invalid, confirm, already, atau done. --}}
<x-layouts.site :title="__('site.unsubscribe.title')">
    <x-site.auth-card :title="__('site.unsubscribe.title')" icon="mail" :breadcrumbs="[__('site.unsubscribe.title') => null]">
        @if ($state === 'confirm')
            <p class="leading-relaxed text-ink-soft">{{ __('site.unsubscribe.confirm') }}</p>
            <form method="POST" action="{{ $action }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-dark btn-lg btn-block">{{ __('site.unsubscribe.button') }}</button>
            </form>
        @else
            <p role="status" @class([
                'alert',
                'alert-success' => in_array($state, ['done', 'already'], true),
                'border-line bg-soft text-ink' => in_array($state, ['info', 'invalid'], true),
            ])>
                <x-site.icon :name="in_array($state, ['done', 'already'], true) ? 'check-circle' : 'info'" class="mt-0.5 size-5" />
                <span>{{ __('site.unsubscribe.'.$state) }}</span>
            </p>
            @if (in_array($state, ['info', 'invalid'], true))
                <p class="mt-6 text-center text-sm">
                    <a href="{{ route('profile.edit') }}" class="link">{{ __('site.unsubscribe.to_profile') }}</a>
                </p>
            @endif
        @endif
    </x-site.auth-card>
</x-layouts.site>
