@php
    $line = $booking->rooms->first();
    $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
    $card = 'rounded-sm border border-stone-200 bg-white p-6 shadow-sm';
    $max = (int) config('booking.max_review_comment');
@endphp

{{-- Formulir ulasan dari tautan undangan (matriks fitur C-15, D-07): satu ulasan per booking, tampil setelah dimoderasi. --}}
<x-layouts.site :title="__('site.review.title')">
    <x-site.page-header :title="__('site.review.title')" :breadcrumbs="[__('site.review.title') => null]" />

    <div class="mx-auto max-w-2xl space-y-6 px-4 py-10">
        @if (session('status'))
            <p role="status" class="rounded-sm border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</p>
        @endif

        <section class="{{ $card }}">
            <p class="text-xs font-black tracking-wide text-brand-600 uppercase">{{ $booking->hotel->name }}</p>
            @if ($line !== null)
                <h2 class="font-display text-lg font-bold text-stone-800">{{ $line->room_name }} × {{ $line->quantity }}</h2>
            @endif
            <p class="mt-1 text-sm text-stone-600">
                {{ $booking->check_in_date->translatedFormat('j F Y') }} – {{ $booking->check_out_date->translatedFormat('j F Y') }}
                · {{ trans_choice('site.search.nights_count', $nights, ['count' => $nights]) }}
            </p>
            <p class="mt-1 text-xs text-stone-500">{{ __('site.booking.code') }}: {{ $booking->code }}</p>
        </section>

        @if ($review !== null)
            <section class="rounded-sm border border-stone-200 bg-stone-50 px-5 py-4 text-stone-800">
                <p class="font-bold">{{ __('site.review.received') }}</p>
                <p class="mt-1 text-sm">{{ __('site.review.moderation') }}</p>
            </section>
        @else
            <form method="POST" action="{{ url()->full() }}" class="{{ $card }} space-y-6">
                @csrf

                <fieldset @error('rating') aria-describedby="rating-error" @enderror>
                    <legend class="text-sm font-bold text-stone-700">{{ __('site.review.rating') }}</legend>
                    <div class="mt-3 grid grid-cols-5 gap-2">
                        @foreach (range(1, 5) as $value)
                            <label class="cursor-pointer text-center">
                                <input type="radio" name="rating" value="{{ $value }}" class="peer sr-only" required
                                       @checked((int) old('rating') === $value)>
                                <span class="block rounded-sm border border-stone-300 bg-stone-50 py-3 font-display text-xl font-bold text-stone-500 transition-colors hover:border-brand-600 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-700 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-700">
                                    {{ $value }} <span aria-hidden="true">★</span>
                                </span>
                                <span class="mt-1 block text-xs text-stone-600">{{ __('site.review.ratings.'.$value) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('rating')
                        <p id="rating-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div>
                    <label for="comment" class="block text-sm font-bold text-stone-700">
                        {{ __('site.review.comment') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                    </label>
                    <textarea id="comment" name="comment" rows="5" maxlength="{{ $max }}"
                              aria-describedby="comment-hint @error('comment') comment-error @enderror"
                              @error('comment') aria-invalid="true" @enderror
                              class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">{{ old('comment') }}</textarea>
                    <p id="comment-hint" class="mt-1 text-xs text-stone-500">{{ __('site.review.comment_hint', ['max' => $max]) }}</p>
                    @error('comment')
                        <p id="comment-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <p class="text-sm text-stone-600">{{ __('site.review.moderation') }}</p>
                <button type="submit" class="btn-brand">{{ __('site.review.submit') }}</button>
            </form>
        @endif
    </div>
</x-layouts.site>
