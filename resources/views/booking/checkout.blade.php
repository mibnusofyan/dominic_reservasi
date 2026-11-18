@php
    use App\Domain\Booking\PickupPoint;
    use App\Domain\Promotion\BookingDiscountType;
    use App\Support\Money;
    use App\Support\StaySearch;
    use Carbon\CarbonImmutable;

    $input = 'mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm';
    $card = 'rounded-sm border border-stone-200 bg-white p-6 shadow-sm';
    $title = 'font-display text-lg font-bold text-stone-800';
    $verified = $member->hasVerifiedEmail();
    $problem = $quote->problem();
    $roomProblem = $quote->room->isAvailable() ? null : $problem;
    $stayQuery = StaySearch::query($stay);
    $baseQuery = ['room' => $room->id] + $stayQuery + ['extrabeds' => $extrabeds];
    $promo = $quote->promo;
    $discount = $quote->discount;
    $roomUrl = route('rooms.show', ['room' => $room->urlKey()] + $stayQuery);
    $nights = trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]);
    // Kesalahan isian tersembunyi (misalnya tanggal yang sudah lewat) ditampilkan di atas formulir.
    $hiddenErrors = collect(['room', 'check_in', 'nights', 'guests', 'rooms', 'extrabeds', 'pickup_point', 'expected_amount'])
        ->map(fn (string $field) => $errors->first($field))->filter()->unique();
@endphp

{{-- Checkout satu kamar: data tamu, extrabed, penjemputan, permintaan khusus, dan rincian harga dari server. --}}
<x-layouts.site :title="__('site.checkout.title')">
    <x-site.page-header :title="__('site.checkout.title')"
                        :breadcrumbs="[__('site.rooms.title') => route('rooms.index'), $room->name => $roomUrl, __('site.checkout.title') => null]" />

    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if (session('checkout_error'))
                <p role="alert" class="rounded-sm border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('checkout_error') }}</p>
            @endif
            @foreach ($hiddenErrors as $message)
                <p role="alert" class="rounded-sm border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>
            @endforeach

            @if (! $verified)
                <section class="{{ $card }}">
                    <h2 class="{{ $title }}">{{ __('site.checkout.verify_title') }}</h2>
                    <p class="mt-2 text-sm leading-relaxed text-stone-600">{{ __('site.checkout.verify_intro', ['email' => $member->email]) }}</p>
                    <form method="POST" action="{{ route('verification.send') }}" class="mt-4">
                        @csrf
                        <button type="submit" class="btn-brand">{{ __('site.verify.resend') }}</button>
                    </form>
                </section>
            @elseif ($roomProblem !== null)
                <section class="{{ $card }}">
                    <p role="status" class="text-sm leading-relaxed text-stone-700">{{ __('site.checkout.unavailable.'.$roomProblem) }}</p>
                    <a href="{{ route('rooms.index', $stayQuery) }}" class="btn-brand mt-4 inline-block">{{ __('site.checkout.back_to_search') }}</a>
                </section>
            @else
                @if ($room->allows_extrabed)
                    <section aria-labelledby="extrabed" class="{{ $card }}">
                        <h2 id="extrabed" class="{{ $title }}">{{ __('site.checkout.extrabed') }}</h2>
                        @if ($maxExtrabeds > 0)
                            <p class="mt-2 text-sm text-stone-600">
                                {{ __('site.checkout.extrabed_offer', ['price' => Money::rupiah($extrabedOffer->total()), 'nights' => $nights]) }}
                            </p>
                            {{-- Rincian dihitung ulang di server saat jumlah extrabed diubah. --}}
                            <form method="GET" action="{{ route('checkout.create') }}" class="mt-4 flex flex-wrap items-end gap-3">
                                <input type="hidden" name="room" value="{{ $room->id }}">
                                @foreach ($stayQuery as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                @if ($promo->code !== null)
                                    <input type="hidden" name="promo" value="{{ $promo->code }}">
                                @endif
                                <div>
                                    <label for="extrabeds" class="block text-sm font-bold text-stone-700">{{ __('site.checkout.extrabed_count') }}</label>
                                    <select id="extrabeds" name="extrabeds" class="{{ $input }} w-28">
                                        @foreach (range(0, $maxExtrabeds) as $count)
                                            <option value="{{ $count }}" @selected($extrabeds === $count)>{{ $count }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="rounded-sm border border-stone-300 px-4 py-2 text-sm font-bold text-stone-700 hover:border-brand-600 hover:text-brand-600">
                                    {{ __('site.checkout.extrabed_update') }}
                                </button>
                            </form>
                        @else
                            <p class="mt-2 text-sm text-stone-600">{{ __('site.checkout.extrabed_none') }}</p>
                        @endif
                    </section>
                @endif

                {{-- Kode promo diperiksa lewat alamat, lalu rincian dihitung ulang (matriks fitur C-08). --}}
                <section aria-labelledby="promo" class="{{ $card }}">
                    <h2 id="promo" class="{{ $title }}">{{ __('site.checkout.promo') }}</h2>
                    <form method="GET" action="{{ route('checkout.create') }}" class="mt-4 flex flex-wrap items-end gap-3">
                        @foreach ($baseQuery as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <div class="min-w-0 flex-1">
                            <label for="promo-code" class="block text-sm font-bold text-stone-700">{{ __('site.checkout.promo_code') }}</label>
                            <input id="promo-code" name="promo" type="text" value="{{ $promo->code }}" maxlength="30" autocomplete="off"
                                   @if ($promo->requested()) aria-describedby="promo-status" @endif
                                   @if ($promo->requested() && ! $promo->isValid()) aria-invalid="true" @endif
                                   class="{{ $input }} uppercase">
                        </div>
                        <button type="submit" class="rounded-sm border border-stone-300 px-4 py-2 text-sm font-bold text-stone-700 hover:border-brand-600 hover:text-brand-600">
                            {{ __('site.checkout.promo_apply') }}
                        </button>
                    </form>
                    @if ($promo->requested())
                        <p id="promo-status" role="status" @class(['mt-2 text-sm', 'text-red-700' => ! $promo->isValid(), 'text-green-800' => $promo->isValid()])>
                            @if (! $promo->isValid())
                                {{ __('site.checkout.promo_problem.'.$promo->problem, ['amount' => Money::rupiah((int) $promo->promo?->min_spend)]) }}
                            @elseif ($discount?->type === BookingDiscountType::PromoCode)
                                {{ __('site.checkout.promo_applied', ['code' => $promo->code, 'amount' => Money::rupiah($discount->amount)]) }}
                            @else
                                {{ __('site.checkout.promo_not_better') }}
                            @endif
                        </p>
                        <a href="{{ route('checkout.create', $baseQuery) }}" class="mt-2 inline-block text-sm text-brand-600 hover:underline">{{ __('site.checkout.promo_remove') }}</a>
                    @endif
                    @if ($discount?->type === BookingDiscountType::Loyalty)
                        <p class="mt-3 text-sm leading-relaxed text-green-800">
                            {{ __('site.checkout.loyalty_applied', ['percent' => $discount->percent, 'count' => $quote->loyalty->paidStays]) }}
                        </p>
                    @endif
                </section>

                @if ($problem !== null)
                    <p role="status" class="rounded-sm border border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-700">{{ __('site.checkout.unavailable.'.$problem) }}</p>
                @else
                    <form method="POST" action="{{ route('checkout.store') }}" class="space-y-6">
                        @csrf
                        <input type="hidden" name="room" value="{{ $room->id }}">
                        @foreach ($stayQuery as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <input type="hidden" name="extrabeds" value="{{ $extrabeds }}">
                        <input type="hidden" name="expected_amount" value="{{ $quote->amountDue() }}">
                        {{-- Hanya kode yang dipakai; bila potongan tamu berulang lebih besar, kodenya tidak dikirim. --}}
                        @if ($discount?->type === BookingDiscountType::PromoCode)
                            <input type="hidden" name="promo_code" value="{{ $promo->code }}">
                        @endif

                        <section aria-labelledby="tamu" class="{{ $card }} space-y-5">
                            <h2 id="tamu" class="{{ $title }}">{{ __('site.checkout.guest') }}</h2>
                            <div>
                                <label for="guest_name" class="block text-sm font-bold text-stone-700">{{ __('site.checkout.guest_name') }}</label>
                                <input id="guest_name" name="guest_name" type="text" required maxlength="150" autocomplete="name"
                                       value="{{ old('guest_name', trim(($member->first_name ?? '').' '.($member->last_name ?? ''))) }}"
                                       @error('guest_name') aria-invalid="true" aria-describedby="guest_name-error" @enderror class="{{ $input }}">
                                @error('guest_name')
                                    <p id="guest_name-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="phone" class="block text-sm font-bold text-stone-700">{{ __('site.checkout.phone') }}</label>
                                <input id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel" value="{{ old('phone', $member->phone) }}"
                                       aria-describedby="phone-hint @error('phone') phone-error @enderror"
                                       @error('phone') aria-invalid="true" @enderror class="{{ $input }}">
                                <p id="phone-hint" class="mt-1 text-xs text-stone-500">{{ __('site.checkout.phone_hint') }}</p>
                                @error('phone')
                                    <p id="phone-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                        </section>

                        <section aria-labelledby="tambahan" class="{{ $card }} space-y-5">
                            <h2 id="tambahan" class="{{ $title }}">{{ __('site.checkout.extras') }}</h2>
                            @if ($hotel->offers_pickup)
                                <div>
                                    <label for="pickup_point" class="block text-sm font-bold text-stone-700">{{ __('site.checkout.pickup') }}</label>
                                    <select id="pickup_point" name="pickup_point" class="{{ $input }}">
                                        <option value="">{{ __('site.checkout.pickup_points.none') }}</option>
                                        @foreach (PickupPoint::cases() as $point)
                                            <option value="{{ $point->value }}" @selected(old('pickup_point') === $point->value)>{{ __('site.checkout.pickup_points.'.$point->value) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label for="special_request" class="block text-sm font-bold text-stone-700">
                                    {{ __('site.checkout.special_request') }} <span class="font-normal text-stone-500">{{ __('site.register.optional') }}</span>
                                </label>
                                <textarea id="special_request" name="special_request" rows="3" maxlength="{{ config('booking.max_special_request') }}"
                                          aria-describedby="special_request-hint @error('special_request') special_request-error @enderror"
                                          @error('special_request') aria-invalid="true" @enderror class="{{ $input }}">{{ old('special_request') }}</textarea>
                                <p id="special_request-hint" class="mt-1 text-xs text-stone-500">{{ __('site.checkout.special_request_hint') }}</p>
                                @error('special_request')
                                    <p id="special_request-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                @enderror
                            </div>
                        </section>

                        <div>
                            <button type="submit" class="btn-brand w-full sm:w-auto">
                                {{ __('site.checkout.submit', ['amount' => Money::rupiah($quote->amountDue())]) }}
                            </button>
                            <p class="mt-3 text-xs leading-relaxed text-stone-500">{{ __('site.checkout.due', ['minutes' => $quote->terms->dueMinutes]) }}</p>
                        </div>
                    </form>
                @endif
            @endif
        </div>

        {{-- Di layar kecil, ringkasan harga tampil lebih dulu, sebelum formulir. --}}
        <aside class="order-first lg:order-none lg:col-span-1">
            <div class="rounded-sm border border-stone-200 bg-white p-6 shadow-sm lg:sticky lg:top-24">
                <h2 class="{{ $title }}">{{ __('site.checkout.summary') }}</h2>
                <p class="mt-3 font-bold text-stone-800">{{ $room->name }}</p>
                <p class="text-sm text-stone-600">{{ $hotel->name }}</p>
                <p class="mt-3 text-sm text-stone-700">
                    {{ __('site.search.summary', [
                        'check_in' => $stay->checkIn->translatedFormat('j F Y'),
                        'check_out' => $stay->checkOut()->translatedFormat('j F Y'),
                        'nights' => $nights,
                        'guests' => trans_choice('site.search.guests_count', $stay->guests, ['count' => $stay->guests]),
                        'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
                    ]) }}
                </p>

                @if ($roomProblem === null)
                    <dl class="mt-5 divide-y divide-stone-200 border-y border-stone-200 text-sm">
                        @foreach ($quote->room->nightlyPrices as $date => $price)
                            <div class="flex justify-between gap-4 py-2">
                                <dt class="text-stone-600">{{ CarbonImmutable::parse($date)->translatedFormat('D, j M') }}</dt>
                                <dd class="text-stone-800">{{ Money::rupiah($price) }}</dd>
                            </div>
                        @endforeach
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-stone-700">{{ __('site.checkout.room_line', ['rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]), 'nights' => $nights]) }}</dt>
                            <dd class="font-bold text-stone-800">{{ Money::rupiah($quote->roomSubtotal()) }}</dd>
                        </div>
                        @if ($quote->extrabed->quantity > 0 && $quote->extrabed->isAvailable())
                            <div class="flex justify-between gap-4 py-2">
                                <dt class="text-stone-700">{{ __('site.checkout.extrabed_line', ['count' => $quote->extrabed->quantity, 'nights' => $nights]) }}</dt>
                                <dd class="font-bold text-stone-800">{{ Money::rupiah($quote->extrabedTotal()) }}</dd>
                            </div>
                        @endif
                        @if ($discount !== null)
                            <div class="flex justify-between gap-4 py-2">
                                <dt class="text-stone-700">
                                    {{ $discount->type === BookingDiscountType::PromoCode
                                        ? __('site.checkout.discount_promo', ['code' => $promo->code])
                                        : __('site.checkout.discount_loyalty', ['percent' => $discount->percent]) }}
                                </dt>
                                <dd class="font-bold text-green-800">−{{ Money::rupiah($discount->amount) }}</dd>
                            </div>
                        @endif
                        @if ($quote->fee() > 0)
                            <div class="flex justify-between gap-4 py-2">
                                <dt class="text-stone-700">{{ __('site.checkout.fee') }}</dt>
                                <dd class="font-bold text-stone-800">{{ Money::rupiah($quote->fee()) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4 py-3 text-base font-bold">
                            <dt class="text-stone-800">{{ __('site.checkout.amount_due') }}</dt>
                            <dd class="text-stone-900">{{ Money::rupiah($quote->amountDue()) }}</dd>
                        </div>
                    </dl>
                @endif
            </div>
        </aside>
    </div>
</x-layouts.site>
