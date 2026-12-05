<x-layouts.site :title="__('site.password_reset.forgot_title')">
    <x-site.auth-card :title="__('site.password_reset.forgot_title')" icon="lock" :intro="__('site.password_reset.forgot_intro')"
                      :breadcrumbs="[__('site.auth.login_title') => route('login'), __('site.password_reset.forgot_title') => null]">
        @if (session('status'))
            <p role="status" class="alert alert-success mt-6">
                <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                <span>{{ session('status') }}</span>
            </p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="email" class="label">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="field">
                @error('email')
                    <p id="email-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-brand btn-lg btn-block">{{ __('site.password_reset.send') }}</button>
        </form>

        <p class="mt-8 border-t border-line-soft pt-6 text-center text-sm">
            <a href="{{ route('login') }}" class="link inline-flex items-center gap-1.5">
                <x-site.icon name="chevron-left" class="size-4" :stroke="2" />
                {{ __('site.password_reset.back_to_login') }}
            </a>
        </p>
    </x-site.auth-card>
</x-layouts.site>
