<x-layouts.site :title="__('site.auth.login_title')">
    <x-site.auth-card :title="__('site.auth.login_title')" :breadcrumbs="[__('site.auth.login_title') => null]" :intro="__('site.auth.login_intro')">
        @if (session('status'))
            <p role="status" class="alert alert-success mt-6">
                <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                <span>{{ session('status') }}</span>
            </p>
        @endif
        @if (session('google_error'))
            <p role="alert" class="alert alert-danger mt-6">
                <x-site.icon name="alert" class="mt-0.5 size-5" />
                <span>{{ session('google_error') }}</span>
            </p>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="email" class="label">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="field">
                @error('email')
                    <p id="email-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="flex items-baseline justify-between gap-4">
                    <label for="password" class="label">{{ __('site.auth.password') }}</label>
                    <a href="{{ route('password.request') }}" class="link mb-1.5 text-sm font-medium">{{ __('site.password_reset.forgot_link') }}</a>
                </div>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                       class="field">
                @error('password')
                    <p id="password-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex cursor-pointer items-center gap-3 text-sm text-ink">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-4.5 rounded">
                {{ __('site.auth.remember') }}
            </label>

            <button type="submit" class="btn-brand btn-lg btn-block">{{ __('site.auth.submit') }}</button>
        </form>

        <x-site.google-button />

        <p class="mt-8 border-t border-line-soft pt-6 text-center text-sm text-muted">
            {{ __('site.register.no_account') }}
            <a href="{{ route('register') }}" class="link">{{ __('site.register.title') }}</a>
        </p>
    </x-site.auth-card>
</x-layouts.site>
