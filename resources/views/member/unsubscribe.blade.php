{{-- $state: info, invalid, confirm, already, atau done. --}}
<x-layouts.site :title="__('site.unsubscribe.title')">
    <x-site.page-header :title="__('site.unsubscribe.title')" :breadcrumbs="[__('site.unsubscribe.title') => null]" />

    <div class="mx-auto max-w-md px-4 py-12">
        @if ($state === 'confirm')
            <p class="text-sm leading-relaxed text-stone-600">{{ __('site.unsubscribe.confirm') }}</p>
            <form method="POST" action="{{ $action }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-brand w-full">{{ __('site.unsubscribe.button') }}</button>
            </form>
        @else
            <p role="status" @class([
                'rounded-sm border px-5 py-4 text-sm leading-relaxed',
                'border-green-200 bg-green-50 text-green-900' => in_array($state, ['done', 'already'], true),
                'border-stone-200 bg-stone-50 text-stone-700' => in_array($state, ['info', 'invalid'], true),
            ])>
                {{ __('site.unsubscribe.'.$state) }}
            </p>
            @if (in_array($state, ['info', 'invalid'], true))
                <p class="mt-6 text-center text-sm">
                    <a href="{{ route('profile.edit') }}" class="text-brand-600 hover:underline">{{ __('site.unsubscribe.to_profile') }}</a>
                </p>
            @endif
        @endif
    </div>
</x-layouts.site>
