@php
    $siteKey = config('services.turnstile.site_key');
    $input = 'mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm';
@endphp

<x-layouts.site :title="__('site.register.title')">
    @if ($siteKey)
        @push('head')
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endpush
    @endif

    <x-site.page-header :title="__('site.register.title')" :breadcrumbs="[__('site.register.title') => null]" />

    <div class="mx-auto max-w-xl px-4 py-12">
        <p class="text-sm leading-relaxed text-stone-600">{{ __('site.register.intro') }}</p>

        <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-5 rounded-sm border border-stone-200 bg-white p-6 shadow-sm">
            @csrf

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="first_name" class="block text-sm font-bold text-stone-700">{{ __('site.register.first_name') }}</label>
                    <input id="first_name" name="first_name" type="text" value="{{ old('first_name') }}" required autofocus autocomplete="given-name" maxlength="50"
                           @error('first_name') aria-invalid="true" aria-describedby="first_name-error" @enderror class="{{ $input }}">
                    @error('first_name')
                        <p id="first_name-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="last_name" class="block text-sm font-bold text-stone-700">
                        {{ __('site.register.last_name') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                    </label>
                    <input id="last_name" name="last_name" type="text" value="{{ old('last_name') }}" autocomplete="family-name" maxlength="100"
                           @error('last_name') aria-invalid="true" aria-describedby="last_name-error" @enderror class="{{ $input }}">
                    @error('last_name')
                        <p id="last_name-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="email" class="block text-sm font-bold text-stone-700">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" maxlength="150"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror class="{{ $input }}">
                @error('email')
                    <p id="email-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="phone" class="block text-sm font-bold text-stone-700">
                        {{ __('site.register.phone') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                    </label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="20"
                           aria-describedby="phone-hint @error('phone') phone-error @enderror"
                           @error('phone') aria-invalid="true" @enderror class="{{ $input }}">
                    <p id="phone-hint" class="mt-1 text-xs text-stone-500">{{ __('site.register.phone_hint') }}</p>
                    @error('phone')
                        <p id="phone-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="country_id" class="block text-sm font-bold text-stone-700">{{ __('site.register.country') }}</label>
                    <select id="country_id" name="country_id" required autocomplete="country"
                            @error('country_id') aria-invalid="true" aria-describedby="country_id-error" @enderror class="{{ $input }}">
                        @foreach ($countries as $country)
                            <option value="{{ $country->id }}" @selected((int) old('country_id', $defaultCountryId) === $country->id)>{{ $country->name }}</option>
                        @endforeach
                    </select>
                    @error('country_id')
                        <p id="country_id-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="password" class="block text-sm font-bold text-stone-700">{{ __('site.auth.password') }}</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" minlength="{{ \App\Domain\Member\Member::MIN_PASSWORD_LENGTH }}"
                           aria-describedby="password-hint @error('password') password-error @enderror"
                           @error('password') aria-invalid="true" @enderror class="{{ $input }}">
                    <p id="password-hint" class="mt-1 text-xs text-stone-500">
                        {{ __('site.password_reset.password_hint', ['min' => \App\Domain\Member\Member::MIN_PASSWORD_LENGTH]) }}
                    </p>
                    @error('password')
                        <p id="password-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-bold text-stone-700">{{ __('site.register.password_confirm') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="{{ $input }}">
                </div>
            </div>

            <div class="space-y-3 text-sm text-stone-700">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))
                           @error('privacy') aria-invalid="true" aria-describedby="privacy-error" @enderror class="mt-0.5 size-4 shrink-0 rounded-sm border-stone-300">
                    <span>
                        {{-- Teks terjemahan berasal dari repositori; hanya bagian tautannya yang dibangun di sini. --}}
                        {!! __('site.register.privacy', ['link' => '<a href="'.e(route('privacy')).'" target="_blank" class="text-brand-600 underline hover:text-brand-700">'.e(__('site.register.privacy_link')).'</a>']) !!}
                    </span>
                </label>
                @error('privacy')
                    <p id="privacy-error" class="text-sm text-red-700">{{ $message }}</p>
                @enderror

                <label class="flex items-start gap-2">
                    <input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing')) class="mt-0.5 size-4 shrink-0 rounded-sm border-stone-300">
                    <span>{{ __('site.register.marketing') }}</span>
                </label>
            </div>

            <div>
                @if ($siteKey)
                    <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-language="{{ app()->getLocale() }}" data-theme="light"></div>
                @endif
                @error(\App\Support\Turnstile::FIELD)
                    <p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-brand w-full">{{ __('site.register.submit') }}</button>
        </form>

        <x-site.google-button />

        <p class="mt-6 text-center text-sm text-stone-600">
            {{ __('site.register.have_account') }}
            <a href="{{ route('login') }}" class="text-brand-600 hover:underline">{{ __('site.auth.login_title') }}</a>
        </p>
    </div>
</x-layouts.site>
