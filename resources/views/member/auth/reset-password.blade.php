<x-layouts.site :title="__('site.password_reset.reset_title')">
    <x-site.auth-card :title="__('site.password_reset.reset_title')" icon="lock" :breadcrumbs="[__('site.password_reset.reset_title') => null]">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <label for="email" class="label">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="field">
                @error('email')
                    <p id="email-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="label">{{ __('site.password_reset.new_password') }}</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="new-password"
                       minlength="{{ \App\Domain\Member\Member::MIN_PASSWORD_LENGTH }}"
                       aria-describedby="password-hint @error('password') password-error @enderror"
                       @error('password') aria-invalid="true" @enderror
                       class="field">
                <p id="password-hint" class="field-hint">
                    {{ __('site.password_reset.password_hint', ['min' => \App\Domain\Member\Member::MIN_PASSWORD_LENGTH]) }}
                </p>
                @error('password')
                    <p id="password-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="label">{{ __('site.password_reset.confirm_password') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                       class="field">
            </div>

            <button type="submit" class="btn-brand btn-lg btn-block">{{ __('site.password_reset.save') }}</button>
        </form>
    </x-site.auth-card>
</x-layouts.site>
