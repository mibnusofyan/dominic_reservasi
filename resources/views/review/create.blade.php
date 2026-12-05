@php
    $line = $booking->rooms->first();
    $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);
    $max = (int) config('booking.max_review_comment');
@endphp

{{-- Formulir ulasan dari tautan undangan (matriks fitur C-15, D-07): satu ulasan per booking, tampil setelah dimoderasi. --}}
<x-layouts.site :title="__('site.review.title')">
    <x-site.page-header :title="__('site.review.title')" :breadcrumbs="[__('site.review.title') => null]" class="container-text max-w-2xl" />

    <div class="container-text max-w-2xl space-y-8 pt-6 pb-16">
        @if (session('status'))
            <p role="status" class="alert alert-success">
                <x-site.icon name="check-circle" class="mt-0.5 size-5" />
                <span>{{ session('status') }}</span>
            </p>
        @endif

        <section class="flex items-center gap-4 rounded-card bg-soft p-5">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-white text-ink shadow-badge" aria-hidden="true">
                <x-site.icon name="bed" class="size-5.5" :stroke="1.5" />
            </span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-brand-600">{{ $booking->hotel->name }}</p>
                @if ($line !== null)
                    <h2 class="text-lg leading-snug font-semibold text-ink">{{ $line->room_name }} × {{ $line->quantity }}</h2>
                @endif
                <p class="mt-0.5 text-sm text-muted">
                    {{ $booking->check_in_date->translatedFormat('j F Y') }} – {{ $booking->check_out_date->translatedFormat('j F Y') }}
                    · {{ trans_choice('site.search.nights_count', $nights, ['count' => $nights]) }}
                </p>
                <p class="mt-0.5 text-xs text-muted">{{ __('site.booking.code') }}: {{ $booking->code }}</p>
            </div>
        </section>

        @if ($review !== null)
            <section class="card flex items-start gap-4 p-6">
                <x-site.icon name="check-circle" class="mt-0.5 size-6 text-success" />
                <div>
                    <p class="font-semibold text-ink">{{ __('site.review.received') }}</p>
                    <p class="mt-1 text-sm leading-relaxed text-muted">{{ __('site.review.moderation') }}</p>
                </div>
            </section>
        @else
            <form method="POST" action="{{ url()->full() }}" class="space-y-8">
                @csrf

                {{-- Bintang penilaian seperti formulir ulasan Airbnb: bintang sampai pilihan terisi (gaya di app.css). --}}
                <fieldset @error('rating') aria-describedby="rating-error" @enderror>
                    <legend class="section-heading">{{ __('site.review.rating') }}</legend>
                    <div class="rating-scale mt-5 grid grid-cols-5 gap-1 sm:gap-3">
                        @foreach (range(1, 5) as $value)
                            <label class="rating-option cursor-pointer text-center">
                                <input type="radio" name="rating" value="{{ $value }}" class="peer sr-only" required
                                       @checked((int) old('rating') === $value)>
                                <span class="rating-star mx-auto flex size-14 items-center justify-center rounded-full transition duration-200 ease-standard peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink sm:size-16">
                                    <x-site.icon name="star" class="size-9 sm:size-10" />
                                </span>
                                <span class="mt-1 block text-xs leading-4 text-muted peer-checked:font-semibold peer-checked:text-ink sm:text-sm">
                                    <span class="sr-only">{{ $value }}</span> {{ __('site.review.ratings.'.$value) }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('rating')
                        <p id="rating-error" class="field-error">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div class="border-t border-line-soft pt-8">
                    <label for="comment" class="label">
                        {{ __('site.review.comment') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                    </label>
                    <textarea id="comment" name="comment" rows="6" maxlength="{{ $max }}"
                              aria-describedby="comment-hint @error('comment') comment-error @enderror"
                              @error('comment') aria-invalid="true" @enderror
                              class="field">{{ old('comment') }}</textarea>
                    <p id="comment-hint" class="field-hint">{{ __('site.review.comment_hint', ['max' => $max]) }}</p>
                    @error('comment')
                        <p id="comment-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-4 border-t border-line-soft pt-8 sm:flex-row sm:items-center sm:justify-between">
                    <p class="flex items-start gap-2 text-sm leading-relaxed text-muted">
                        <x-site.icon name="shield" class="mt-0.5 size-4" />
                        <span>{{ __('site.review.moderation') }}</span>
                    </p>
                    <button type="submit" class="btn-brand btn-lg shrink-0">{{ __('site.review.submit') }}</button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.site>
