<x-layouts.site :title="__('site.register.sent_title')">
    <x-site.auth-card :title="__('site.register.sent_title')" icon="mail"
                      :breadcrumbs="[__('site.register.title') => route('register'), __('site.register.sent_title') => null]">
        <p role="status" class="text-lg leading-relaxed text-ink">
            @if ($email)
                {{ __('site.register.sent_to', ['email' => $email]) }}
            @else
                {{ __('site.register.sent_generic') }}
            @endif
        </p>

        <p class="mt-4 leading-relaxed text-muted">{{ __('site.register.sent_help') }}</p>

        <p class="mt-8 border-t border-line-soft pt-6 text-center text-sm">
            <a href="{{ route('login') }}" class="link">{{ __('site.password_reset.back_to_login') }}</a>
        </p>
    </x-site.auth-card>
</x-layouts.site>
