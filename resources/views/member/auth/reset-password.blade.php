<x-layouts.site :title="__('site.password_reset.reset_title')">
    <x-site.page-header :title="__('site.password_reset.reset_title')" :breadcrumbs="[__('site.password_reset.reset_title') => null]" />

    <div class="mx-auto max-w-md px-4 py-12">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5 rounded-sm border border-stone-200 bg-white p-6 shadow-sm">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <label for="email" class="block text-sm font-bold text-stone-700">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
                @error('email')
                    <p id="email-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-bold text-stone-700">{{ __('site.password_reset.new_password') }}</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="new-password"
                       minlength="{{ \App\Http\Controllers\Member\ResetPasswordController::MIN_LENGTH }}"
                       aria-describedby="password-hint @error('password') password-error @enderror"
                       @error('password') aria-invalid="true" @enderror
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
                <p id="password-hint" class="mt-1 text-xs text-stone-500">
                    {{ __('site.password_reset.password_hint', ['min' => \App\Http\Controllers\Member\ResetPasswordController::MIN_LENGTH]) }}
                </p>
                @error('password')
                    <p id="password-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-bold text-stone-700">{{ __('site.password_reset.confirm_password') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
            </div>

            <button type="submit" class="btn-brand w-full">{{ __('site.password_reset.save') }}</button>
        </form>
    </div>
</x-layouts.site>
