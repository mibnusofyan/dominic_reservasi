@php
    // Setiap bagian dipisah garis tipis, seperti halaman "Personal info" Airbnb.
    $section = 'border-t border-line-soft py-10 first:border-t-0 first:pt-0';
    $fullName = trim(($member->first_name ?? '').' '.($member->last_name ?? ''));
    $initial = mb_strtoupper(mb_substr($member->first_name ?: $member->email, 0, 1));
    $verified = $member->hasVerifiedEmail();
@endphp

<x-layouts.site :title="__('site.profile.title')">
    <x-site.page-header :title="__('site.profile.title')" :breadcrumbs="[__('site.profile.title') => null]" class="container-narrow" />

    <div class="container-narrow grid gap-10 pt-6 pb-16 sm:pt-8 lg:grid-cols-[minmax(0,1fr)_21rem] lg:gap-16 xl:gap-24">
        <div class="min-w-0">
            {{-- Data diri --}}
            <section aria-labelledby="data-diri" class="{{ $section }}">
                <h2 id="data-diri" class="section-heading">{{ __('site.profile.details') }}</h2>
                @if (session('profile_status'))
                    <p role="status" class="alert alert-success mt-5">
                        <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                        <span>{{ session('profile_status') }}</span>
                    </p>
                @endif

                <form method="POST" action="{{ route('profile.update') }}" class="mt-6 space-y-5">
                    @csrf
                    @method('PUT')

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="first_name" class="label">{{ __('site.register.first_name') }}</label>
                            <input id="first_name" name="first_name" type="text" value="{{ old('first_name', $member->first_name) }}" required autocomplete="given-name" maxlength="50"
                                   @error('first_name') aria-invalid="true" aria-describedby="first_name-error" @enderror class="field">
                            @error('first_name')
                                <p id="first_name-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="last_name" class="label">
                                {{ __('site.register.last_name') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                            </label>
                            <input id="last_name" name="last_name" type="text" value="{{ old('last_name', $member->last_name) }}" autocomplete="family-name" maxlength="100"
                                   @error('last_name') aria-invalid="true" aria-describedby="last_name-error" @enderror class="field">
                            @error('last_name')
                                <p id="last_name-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="phone" class="label">
                                {{ __('site.register.phone') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                            </label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone', $member->phone) }}" autocomplete="tel" maxlength="20"
                                   @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror class="field">
                            @error('phone')
                                <p id="phone-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="country_id" class="label">{{ __('site.register.country') }}</label>
                            <select id="country_id" name="country_id" required autocomplete="country"
                                    @error('country_id') aria-invalid="true" aria-describedby="country_id-error" @enderror class="field">
                                @foreach ($countries as $country)
                                    <option value="{{ $country->id }}" @selected((int) old('country_id', $countryId) === $country->id)>{{ $country->name }}</option>
                                @endforeach
                            </select>
                            @error('country_id')
                                <p id="country_id-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <label class="flex cursor-pointer items-start gap-3 text-sm leading-relaxed text-ink-soft">
                        <input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing', $member->accepts_marketing))
                               class="mt-0.5 size-4.5 shrink-0 rounded">
                        <span>{{ __('site.register.marketing') }}</span>
                    </label>

                    <button type="submit" class="btn-dark">{{ __('site.profile.save') }}</button>
                </form>
            </section>

            {{-- Email --}}
            <section aria-labelledby="email-akun" class="{{ $section }}">
                <h2 id="email-akun" class="section-heading">{{ __('site.auth.email') }}</h2>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-ink">
                    <span class="font-semibold break-all">{{ $member->email }}</span>
                    <span @class(['badge', 'badge-success' => $verified, 'badge-warning' => ! $verified])>
                        <x-site.icon :name="$verified ? 'check' : 'alert'" class="size-3.5" :stroke="2.5" />
                        {{ $verified ? __('site.profile.verified') : __('site.profile.not_verified') }}
                    </span>
                </p>
                @if ($linkedToGoogle)
                    <p class="mt-2 flex items-center gap-2 text-sm text-muted">
                        <x-site.icon name="link" class="size-4" />
                        {{ __('site.profile.google_linked') }}
                    </p>
                @endif
                @if (session('email_status'))
                    <p role="status" class="alert alert-success mt-5">
                        <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                        <span>{{ session('email_status') }}</span>
                    </p>
                @endif

                <form method="POST" action="{{ route('profile.email') }}" class="mt-6 space-y-5">
                    @csrf
                    <div>
                        <label for="new_email" class="label">{{ __('site.profile.new_email') }}</label>
                        <input id="new_email" name="new_email" type="email" value="{{ old('new_email') }}" required autocomplete="email" maxlength="150"
                               aria-describedby="new_email-hint @error('new_email') new_email-error @enderror"
                               @error('new_email') aria-invalid="true" @enderror class="field">
                        <p id="new_email-hint" class="field-hint">{{ __('site.profile.new_email_hint') }}</p>
                        @error('new_email')
                            <p id="new_email-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    @if ($hasPassword)
                        <div>
                            <label for="email_password" class="label">{{ __('site.profile.current_password') }}</label>
                            <input id="email_password" name="email_password" type="password" required autocomplete="current-password"
                                   @error('email_password') aria-invalid="true" aria-describedby="email_password-error" @enderror class="field">
                            @error('email_password')
                                <p id="email_password-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <button type="submit" class="btn-dark">{{ __('site.profile.send_confirmation') }}</button>
                </form>
            </section>

            {{-- Password --}}
            <section aria-labelledby="password-akun" class="{{ $section }}">
                <h2 id="password-akun" class="section-heading">{{ $hasPassword ? __('site.profile.change_password') : __('site.profile.create_password') }}</h2>
                @unless ($hasPassword)
                    <p class="mt-2 leading-relaxed text-muted">{{ __('site.profile.no_password') }}</p>
                @endunless
                @if (session('password_status'))
                    <p role="status" class="alert alert-success mt-5">
                        <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                        <span>{{ session('password_status') }}</span>
                    </p>
                @endif

                <form method="POST" action="{{ route('profile.password') }}" class="mt-6 space-y-5">
                    @csrf
                    @method('PUT')
                    @if ($hasPassword)
                        <div>
                            <label for="current_password" class="label">{{ __('site.profile.current_password') }}</label>
                            <input id="current_password" name="current_password" type="password" required autocomplete="current-password"
                                   @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror class="field">
                            @error('current_password')
                                <p id="current_password-error" class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="password" class="label">{{ __('site.password_reset.new_password') }}</label>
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
                            <label for="password_confirmation" class="label">{{ __('site.password_reset.confirm_password') }}</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="field">
                        </div>
                    </div>
                    <button type="submit" class="btn-dark">{{ __('site.password_reset.save') }}</button>
                </form>
            </section>
        </div>

        {{-- Kartu akun seperti kartu profil Airbnb: inisial dalam lingkaran besar, nama, dan email. --}}
        <aside class="order-first lg:order-none">
            <div class="card-elevated flex items-center gap-5 p-6 lg:sticky lg:top-28 lg:flex-col lg:p-8 lg:text-center">
                <span class="flex size-16 shrink-0 items-center justify-center rounded-full bg-ink text-2xl font-semibold text-white lg:size-24 lg:text-4xl" aria-hidden="true">{{ $initial }}</span>
                <div class="min-w-0">
                    <p class="text-xl leading-tight font-semibold text-ink lg:text-[1.625rem]">{{ $fullName !== '' ? $fullName : $member->email }}</p>
                    @if ($fullName !== '')
                        <p class="mt-1 text-sm break-all text-muted">{{ $member->email }}</p>
                    @endif
                </div>
            </div>
        </aside>
    </div>
</x-layouts.site>
