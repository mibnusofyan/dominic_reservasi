@php
    $input = 'mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm';
    $card = 'rounded-sm border border-stone-200 bg-white p-6 shadow-sm';
    $title = 'font-display text-lg font-bold text-stone-800';
    $ok = 'mt-4 rounded-sm border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800';
@endphp

<x-layouts.site :title="__('site.profile.title')">
    <x-site.page-header :title="__('site.profile.title')" :breadcrumbs="[__('site.profile.title') => null]" />

    <div class="mx-auto max-w-2xl space-y-8 px-4 py-12">
        {{-- Data diri --}}
        <section aria-labelledby="data-diri" class="{{ $card }}">
            <h2 id="data-diri" class="{{ $title }}">{{ __('site.profile.details') }}</h2>
            @if (session('profile_status'))
                <p role="status" class="{{ $ok }}">{{ session('profile_status') }}</p>
            @endif

            <form method="POST" action="{{ route('profile.update') }}" class="mt-5 space-y-5">
                @csrf
                @method('PUT')

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="first_name" class="block text-sm font-bold text-stone-700">{{ __('site.register.first_name') }}</label>
                        <input id="first_name" name="first_name" type="text" value="{{ old('first_name', $member->first_name) }}" required autocomplete="given-name" maxlength="50"
                               @error('first_name') aria-invalid="true" aria-describedby="first_name-error" @enderror class="{{ $input }}">
                        @error('first_name')
                            <p id="first_name-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="last_name" class="block text-sm font-bold text-stone-700">
                            {{ __('site.register.last_name') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                        </label>
                        <input id="last_name" name="last_name" type="text" value="{{ old('last_name', $member->last_name) }}" autocomplete="family-name" maxlength="100"
                               @error('last_name') aria-invalid="true" aria-describedby="last_name-error" @enderror class="{{ $input }}">
                        @error('last_name')
                            <p id="last_name-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="phone" class="block text-sm font-bold text-stone-700">
                            {{ __('site.register.phone') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                        </label>
                        <input id="phone" name="phone" type="tel" value="{{ old('phone', $member->phone) }}" autocomplete="tel" maxlength="20"
                               @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror class="{{ $input }}">
                        @error('phone')
                            <p id="phone-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="country_id" class="block text-sm font-bold text-stone-700">{{ __('site.register.country') }}</label>
                        <select id="country_id" name="country_id" required autocomplete="country"
                                @error('country_id') aria-invalid="true" aria-describedby="country_id-error" @enderror class="{{ $input }}">
                            @foreach ($countries as $country)
                                <option value="{{ $country->id }}" @selected((int) old('country_id', $countryId) === $country->id)>{{ $country->name }}</option>
                            @endforeach
                        </select>
                        @error('country_id')
                            <p id="country_id-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <label class="flex items-start gap-2 text-sm text-stone-700">
                    <input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing', $member->accepts_marketing))
                           class="mt-0.5 size-4 shrink-0 rounded-sm border-stone-300">
                    <span>{{ __('site.register.marketing') }}</span>
                </label>

                <button type="submit" class="btn-brand">{{ __('site.profile.save') }}</button>
            </form>
        </section>

        {{-- Email --}}
        <section aria-labelledby="email-akun" class="{{ $card }}">
            <h2 id="email-akun" class="{{ $title }}">{{ __('site.auth.email') }}</h2>
            <p class="mt-2 text-sm text-stone-700">
                <span class="font-bold break-all">{{ $member->email }}</span>
                <span class="text-stone-500">· {{ $member->hasVerifiedEmail() ? __('site.profile.verified') : __('site.profile.not_verified') }}</span>
            </p>
            @if ($linkedToGoogle)
                <p class="mt-1 text-sm text-stone-500">{{ __('site.profile.google_linked') }}</p>
            @endif
            @if (session('email_status'))
                <p role="status" class="{{ $ok }}">{{ session('email_status') }}</p>
            @endif

            <form method="POST" action="{{ route('profile.email') }}" class="mt-5 space-y-5">
                @csrf
                <div>
                    <label for="new_email" class="block text-sm font-bold text-stone-700">{{ __('site.profile.new_email') }}</label>
                    <input id="new_email" name="new_email" type="email" value="{{ old('new_email') }}" required autocomplete="email" maxlength="150"
                           aria-describedby="new_email-hint @error('new_email') new_email-error @enderror"
                           @error('new_email') aria-invalid="true" @enderror class="{{ $input }}">
                    <p id="new_email-hint" class="mt-1 text-xs text-stone-500">{{ __('site.profile.new_email_hint') }}</p>
                    @error('new_email')
                        <p id="new_email-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>
                @if ($hasPassword)
                    <div>
                        <label for="email_password" class="block text-sm font-bold text-stone-700">{{ __('site.profile.current_password') }}</label>
                        <input id="email_password" name="email_password" type="password" required autocomplete="current-password"
                               @error('email_password') aria-invalid="true" aria-describedby="email_password-error" @enderror class="{{ $input }}">
                        @error('email_password')
                            <p id="email_password-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
                <button type="submit" class="btn-brand">{{ __('site.profile.send_confirmation') }}</button>
            </form>
        </section>

        {{-- Password --}}
        <section aria-labelledby="password-akun" class="{{ $card }}">
            <h2 id="password-akun" class="{{ $title }}">{{ $hasPassword ? __('site.profile.change_password') : __('site.profile.create_password') }}</h2>
            @unless ($hasPassword)
                <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ __('site.profile.no_password') }}</p>
            @endunless
            @if (session('password_status'))
                <p role="status" class="{{ $ok }}">{{ session('password_status') }}</p>
            @endif

            <form method="POST" action="{{ route('profile.password') }}" class="mt-5 space-y-5">
                @csrf
                @method('PUT')
                @if ($hasPassword)
                    <div>
                        <label for="current_password" class="block text-sm font-bold text-stone-700">{{ __('site.profile.current_password') }}</label>
                        <input id="current_password" name="current_password" type="password" required autocomplete="current-password"
                               @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror class="{{ $input }}">
                        @error('current_password')
                            <p id="current_password-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="password" class="block text-sm font-bold text-stone-700">{{ __('site.password_reset.new_password') }}</label>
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
                        <label for="password_confirmation" class="block text-sm font-bold text-stone-700">{{ __('site.password_reset.confirm_password') }}</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="{{ $input }}">
                    </div>
                </div>
                <button type="submit" class="btn-brand">{{ __('site.password_reset.save') }}</button>
            </form>
        </section>
    </div>
</x-layouts.site>
