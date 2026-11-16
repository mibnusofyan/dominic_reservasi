<x-layouts.site :title="__('site.password_reset.forgot_title')">
    <x-site.page-header :title="__('site.password_reset.forgot_title')"
                        :breadcrumbs="[__('site.auth.login_title') => route('login'), __('site.password_reset.forgot_title') => null]" />

    <div class="mx-auto max-w-md px-4 py-12">
        <p class="text-sm leading-relaxed text-stone-600">{{ __('site.password_reset.forgot_intro') }}</p>

        @if (session('status'))
            <p role="status" class="mt-6 rounded-sm border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5 rounded-sm border border-stone-200 bg-white p-6 shadow-sm">
            @csrf

            <div>
                <label for="email" class="block text-sm font-bold text-stone-700">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
                @error('email')
                    <p id="email-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-brand w-full">{{ __('site.password_reset.send') }}</button>
        </form>

        <p class="mt-6 text-center text-sm">
            <a href="{{ route('login') }}" class="text-brand-600 hover:underline">{{ __('site.password_reset.back_to_login') }}</a>
        </p>
    </div>
</x-layouts.site>
