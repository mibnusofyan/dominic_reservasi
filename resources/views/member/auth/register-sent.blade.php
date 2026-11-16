<x-layouts.site :title="__('site.register.sent_title')">
    <x-site.page-header :title="__('site.register.sent_title')"
                        :breadcrumbs="[__('site.register.title') => route('register'), __('site.register.sent_title') => null]" />

    <div class="mx-auto max-w-md px-4 py-12">
        <p role="status" class="rounded-sm border border-green-200 bg-green-50 px-5 py-4 text-sm leading-relaxed text-green-900">
            @if ($email)
                {{ __('site.register.sent_to', ['email' => $email]) }}
            @else
                {{ __('site.register.sent_generic') }}
            @endif
        </p>

        <p class="mt-4 text-sm leading-relaxed text-stone-600">{{ __('site.register.sent_help') }}</p>

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('login') }}" class="text-brand-600 hover:underline">{{ __('site.password_reset.back_to_login') }}</a>
        </p>
    </div>
</x-layouts.site>
