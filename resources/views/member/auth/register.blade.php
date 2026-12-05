@php
    $siteKey = config('services.turnstile.site_key');
@endphp

<x-layouts.site :title="__('site.register.title')">
    @if ($siteKey)
        @push('head')
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endpush
    @endif

    <x-site.auth-card :title="__('site.register.title')" :wide="true" :breadcrumbs="[__('site.register.title') => null]" :intro="__('site.register.intro')">
        <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-5">
            @csrf

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="first_name" class="label">{{ __('site.register.first_name') }}</label>
                    <input id="first_name" name="first_name" type="text" value="{{ old('first_name') }}" required autofocus autocomplete="given-name" maxlength="50"
                           @error('first_name') aria-invalid="true" aria-describedby="first_name-error" @enderror class="field">
                    @error('first_name')
                        <p id="first_name-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="last_name" class="label">
                        {{ __('site.register.last_name') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                    </label>
                    <input id="last_name" name="last_name" type="text" value="{{ old('last_name') }}" autocomplete="family-name" maxlength="100"
                           @error('last_name') aria-invalid="true" aria-describedby="last_name-error" @enderror class="field">
                    @error('last_name')
                        <p id="last_name-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="email" class="label">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" maxlength="150"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror class="field">
                @error('email')
                    <p id="email-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="phone" class="label">
                        {{ __('site.register.phone') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                    </label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="20"
                           aria-describedby="phone-hint @error('phone') phone-error @enderror"
                           @error('phone') aria-invalid="true" @enderror class="field">
                    <p id="phone-hint" class="field-hint">{{ __('site.register.phone_hint') }}</p>
                    @error('phone')
                        <p id="phone-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="country_id" class="label">{{ __('site.register.country') }}</label>
                    <select id="country_id" name="country_id" required autocomplete="country"
                            @error('country_id') aria-invalid="true" aria-describedby="country_id-error" @enderror class="field">
                        @foreach ($countries as $country)
                            <option value="{{ $country->id }}" @selected((int) old('country_id', $defaultCountryId) === $country->id)>{{ $country->name }}</option>
                        @endforeach
                    </select>
                    @error('country_id')
                        <p id="country_id-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="password" class="label">{{ __('site.auth.password') }}</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" minlength="{{ \App\Domain\Member\Member::MIN_PASSWORD_LENGTH }}"
                           aria-describedby="password-hint @error('password') password-error @enderror"
                           @error('password') aria-invalid="true" @enderror class="field">
                    <p id="password-hint" class="field-hint">
                        {{ __('site.password_reset.password_hint', ['min' => \App\Domain\Member\Member::MIN_PASSWORD_LENGTH]) }}
                    </p>
                    @error('password')
                        <p id="password-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="label">{{ __('site.register.password_confirm') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="field">
                </div>
            </div>

            <div class="space-y-4 border-t border-line-soft pt-5 text-sm leading-relaxed text-ink-soft">
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))
                           @error('privacy') aria-invalid="true" aria-describedby="privacy-error" @enderror class="mt-0.5 size-4.5 shrink-0 rounded">
                    <span>
                        {{-- Teks terjemahan berasal dari repositori; hanya bagian tautannya yang dibangun di sini. --}}
                        {!! __('site.register.privacy', ['link' => '<a href="'.e(route('privacy')).'" target="_blank" class="font-semibold text-ink underline underline-offset-[3px] hover:decoration-2">'.e(__('site.register.privacy_link')).'</a>']) !!}
                    </span>
                </label>
                @error('privacy')
                    <p id="privacy-error" class="field-error">{{ $message }}</p>
                @enderror

                <label class="flex cursor-pointer items-start gap-3">
                    <input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing')) class="mt-0.5 size-4.5 shrink-0 rounded">
                    <span>{{ __('site.register.marketing') }}</span>
                </label>
            </div>

            <div>
                @if ($siteKey)
                    <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-language="{{ app()->getLocale() }}" data-theme="light"></div>
                @endif
                @error(\App\Support\Turnstile::FIELD)
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-brand btn-lg btn-block">{{ __('site.register.submit') }}</button>
        </form>

        <x-site.google-button />

        <p class="mt-8 border-t border-line-soft pt-6 text-center text-sm text-muted">
            {{ __('site.register.have_account') }}
            <a href="{{ route('login') }}" class="link">{{ __('site.auth.login_title') }}</a>
        </p>
    </x-site.auth-card>
</x-layouts.site>
