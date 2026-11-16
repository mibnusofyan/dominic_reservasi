<x-layouts.site :title="__('site.auth.login_title')">
    <x-site.page-header :title="__('site.auth.login_title')" :breadcrumbs="[__('site.auth.login_title') => null]" />

    <div class="mx-auto max-w-md px-4 py-12">
        <p class="text-sm leading-relaxed text-stone-600">{{ __('site.auth.login_intro') }}</p>

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5 rounded-sm border border-stone-200 bg-white p-6 shadow-sm">
            @csrf

            <div>
                <label for="email" class="block text-sm font-bold text-stone-700">{{ __('site.auth.email') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
                @error('email')
                    <p id="email-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-bold text-stone-700">{{ __('site.auth.password') }}</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                       class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
                @error('password')
                    <p id="password-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-stone-700">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-4 rounded-sm border-stone-300">
                {{ __('site.auth.remember') }}
            </label>

            <button type="submit" class="btn-brand w-full">{{ __('site.auth.submit') }}</button>
        </form>
    </div>
</x-layouts.site>
