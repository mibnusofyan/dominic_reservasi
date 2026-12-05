@php
    use App\Domain\Booking\PickupPoint;
    use App\Domain\Promotion\BookingDiscountType;
    use App\Support\Money;
    use App\Support\StaySearch;
    use Carbon\CarbonImmutable;

    // Setiap bagian dipisah garis tipis, seperti halaman "Confirm and pay" Airbnb.
    $section = 'border-t border-line-soft py-8 first:border-t-0 first:pt-0';
    $image = $room->imageUrl('images', 'thumb');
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
    <x-site.page-header :title="__('site.checkout.title')" class="container-narrow"
                        :breadcrumbs="[__('site.rooms.title') => route('rooms.index'), $room->name => $roomUrl, __('site.checkout.title') => null]" />

    <div class="container-narrow grid gap-10 pt-6 pb-16 sm:pt-8 lg:grid-cols-[minmax(0,1fr)_24rem] lg:gap-16 xl:grid-cols-[minmax(0,1fr)_26rem] xl:gap-24">
        <div class="min-w-0">
            @if (session('checkout_error') || $hiddenErrors->isNotEmpty())
                <div class="mb-8 space-y-3">
                    @if (session('checkout_error'))
                        <p role="alert" class="alert alert-danger">
                            <x-site.icon name="alert" class="mt-0.5 size-5" />
                            <span>{{ session('checkout_error') }}</span>
                        </p>
                    @endif
                    @foreach ($hiddenErrors as $message)
                        <p role="alert" class="alert alert-danger">
                            <x-site.icon name="alert" class="mt-0.5 size-5" />
                            <span>{{ $message }}</span>
                        </p>
                    @endforeach
                </div>
            @endif

            @if (! $verified)
                <section class="panel p-6 sm:p-8">
                    <span class="flex size-12 items-center justify-center rounded-full bg-white text-ink shadow-badge" aria-hidden="true">
                        <x-site.icon name="mail" class="size-5.5" :stroke="1.5" />
                    </span>
                    <h2 class="section-heading mt-5">{{ __('site.checkout.verify_title') }}</h2>
                    <p class="mt-2 leading-relaxed text-ink-soft">{{ __('site.checkout.verify_intro', ['email' => $member->email]) }}</p>
                    <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
                        @csrf
                        <button type="submit" class="btn-brand">{{ __('site.verify.resend') }}</button>
                    </form>
                </section>
            @elseif ($roomProblem !== null)
                <section class="panel p-6 sm:p-8">
                    <span class="flex size-12 items-center justify-center rounded-full bg-white text-ink shadow-badge" aria-hidden="true">
                        <x-site.icon name="calendar" class="size-5.5" :stroke="1.5" />
                    </span>
                    <p role="status" class="mt-5 text-lg leading-relaxed text-ink">{{ __('site.checkout.unavailable.'.$roomProblem) }}</p>
                    <a href="{{ route('rooms.index', $stayQuery) }}" class="btn-dark mt-6">
                        <x-site.icon name="arrow-left" class="size-4" :stroke="2" />
                        {{ __('site.checkout.back_to_search') }}
                    </a>
                </section>
            @else
                <div>
                    @if ($room->allows_extrabed)
                        <section aria-labelledby="extrabed" class="{{ $section }}">
                            <h2 id="extrabed" class="section-heading">{{ __('site.checkout.extrabed') }}</h2>
                            @if ($maxExtrabeds > 0)
                                <p class="mt-2 leading-relaxed text-muted">
                                    {{ __('site.checkout.extrabed_offer', ['price' => Money::rupiah($extrabedOffer->total()), 'nights' => $nights]) }}
                                </p>
                                {{-- Rincian dihitung ulang di server saat jumlah extrabed diubah. --}}
                                <form method="GET" action="{{ route('checkout.create') }}" class="mt-5 flex flex-wrap items-end gap-3">
                                    <input type="hidden" name="room" value="{{ $room->id }}">
                                    @foreach ($stayQuery as $name => $value)
                                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                    @endforeach
                                    @if ($promo->code !== null)
                                        <input type="hidden" name="promo" value="{{ $promo->code }}">
                                    @endif
                                    <div>
                                        <label for="extrabeds" class="label">{{ __('site.checkout.extrabed_count') }}</label>
                                        <select id="extrabeds" name="extrabeds" class="field w-32">
                                            @foreach (range(0, $maxExtrabeds) as $count)
                                                <option value="{{ $count }}" @selected($extrabeds === $count)>{{ $count }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="btn-outline h-12.5">
                                        {{ __('site.checkout.extrabed_update') }}
                                    </button>
                                </form>
                            @else
                                <p class="mt-2 leading-relaxed text-muted">{{ __('site.checkout.extrabed_none') }}</p>
                            @endif
                        </section>
                    @endif

                    {{-- Kode promo diperiksa lewat alamat, lalu rincian dihitung ulang (matriks fitur C-08). --}}
                    <section aria-labelledby="promo" class="{{ $section }}">
                        <h2 id="promo" class="section-heading">{{ __('site.checkout.promo') }}</h2>
                        <form method="GET" action="{{ route('checkout.create') }}" class="mt-5 flex flex-wrap items-end gap-3">
                            @foreach ($baseQuery as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <div class="min-w-0 flex-1 basis-56">
                                <label for="promo-code" class="label">{{ __('site.checkout.promo_code') }}</label>
                                <input id="promo-code" name="promo" type="text" value="{{ $promo->code }}" maxlength="30" autocomplete="off"
                                       @if ($promo->requested()) aria-describedby="promo-status" @endif
                                       @if ($promo->requested() && ! $promo->isValid()) aria-invalid="true" @endif
                                       class="field uppercase">
                            </div>
                            <button type="submit" class="btn-outline h-12.5">
                                {{ __('site.checkout.promo_apply') }}
                            </button>
                        </form>
                        @if ($promo->requested())
                            <p id="promo-status" role="status" @class(['mt-3 flex items-start gap-2 text-sm leading-5', 'text-danger' => ! $promo->isValid(), 'text-success' => $promo->isValid()])>
                                <x-site.icon :name="$promo->isValid() ? 'check-circle' : 'alert'" class="size-5" />
                                <span>
                                    @if (! $promo->isValid())
                                        {{ __('site.checkout.promo_problem.'.$promo->problem, ['amount' => Money::rupiah((int) $promo->promo?->min_spend)]) }}
                                    @elseif ($discount?->type === BookingDiscountType::PromoCode)
                                        {{ __('site.checkout.promo_applied', ['code' => $promo->code, 'amount' => Money::rupiah($discount->amount)]) }}
                                    @else
                                        {{ __('site.checkout.promo_not_better') }}
                                    @endif
                                </span>
                            </p>
                            <a href="{{ route('checkout.create', $baseQuery) }}" class="link mt-3 inline-block text-sm">{{ __('site.checkout.promo_remove') }}</a>
                        @endif
                        @if ($discount?->type === BookingDiscountType::Loyalty)
                            <p class="alert alert-success mt-5">
                                <x-site.icon name="gift" class="mt-0.5 size-5" />
                                <span>{{ __('site.checkout.loyalty_applied', ['percent' => $discount->percent, 'count' => $quote->loyalty->paidStays]) }}</span>
                            </p>
                        @endif
                    </section>

                    @if ($problem !== null)
                        <p role="status" class="alert alert-warning">
                            <x-site.icon name="info" class="mt-0.5 size-5" />
                            <span>{{ __('site.checkout.unavailable.'.$problem) }}</span>
                        </p>
                    @else
                        <form method="POST" action="{{ route('checkout.store') }}">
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

                            <section aria-labelledby="tamu" class="{{ $section }} space-y-5">
                                <h2 id="tamu" class="section-heading">{{ __('site.checkout.guest') }}</h2>
                                <div>
                                    <label for="guest_name" class="label">{{ __('site.checkout.guest_name') }}</label>
                                    <input id="guest_name" name="guest_name" type="text" required maxlength="150" autocomplete="name"
                                           value="{{ old('guest_name', trim(($member->first_name ?? '').' '.($member->last_name ?? ''))) }}"
                                           @error('guest_name') aria-invalid="true" aria-describedby="guest_name-error" @enderror class="field">
                                    @error('guest_name')
                                        <p id="guest_name-error" class="field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="phone" class="label">{{ __('site.checkout.phone') }}</label>
                                    <input id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel" value="{{ old('phone', $member->phone) }}"
                                           aria-describedby="phone-hint @error('phone') phone-error @enderror"
                                           @error('phone') aria-invalid="true" @enderror class="field">
                                    <p id="phone-hint" class="field-hint">{{ __('site.checkout.phone_hint') }}</p>
                                    @error('phone')
                                        <p id="phone-error" class="field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </section>

                            <section aria-labelledby="tambahan" class="{{ $section }} space-y-5">
                                <h2 id="tambahan" class="section-heading">{{ __('site.checkout.extras') }}</h2>
                                @if ($hotel->offers_pickup)
                                    <div>
                                        <label for="pickup_point" class="label">{{ __('site.checkout.pickup') }}</label>
                                        <select id="pickup_point" name="pickup_point" class="field">
                                            <option value="">{{ __('site.checkout.pickup_points.none') }}</option>
                                            @foreach (PickupPoint::cases() as $point)
                                                <option value="{{ $point->value }}" @selected(old('pickup_point') === $point->value)>{{ __('site.checkout.pickup_points.'.$point->value) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <div>
                                    <label for="special_request" class="label">
                                        {{ __('site.checkout.special_request') }} <span class="font-normal text-muted">{{ __('site.register.optional') }}</span>
                                    </label>
                                    <textarea id="special_request" name="special_request" rows="3" maxlength="{{ config('booking.max_special_request') }}"
                                              aria-describedby="special_request-hint @error('special_request') special_request-error @enderror"
                                              @error('special_request') aria-invalid="true" @enderror class="field">{{ old('special_request') }}</textarea>
                                    <p id="special_request-hint" class="field-hint">{{ __('site.checkout.special_request_hint') }}</p>
                                    @error('special_request')
                                        <p id="special_request-error" class="field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </section>

                            <div class="border-t border-line-soft pt-8">
                                <button type="submit" class="btn-brand btn-lg w-full sm:w-auto">
                                    {{ __('site.checkout.submit', ['amount' => Money::rupiah($quote->amountDue())]) }}
                                </button>
                                <p class="mt-4 flex items-start gap-2 text-sm leading-relaxed text-muted">
                                    <x-site.icon name="clock" class="mt-0.5 size-4" />
                                    <span>{{ __('site.checkout.due', ['minutes' => $quote->terms->dueMinutes]) }}</span>
                                </p>
                            </div>
                        </form>
                    @endif
                </div>
            @endif
        </div>

        {{-- Di layar kecil, ringkasan harga tampil lebih dulu, sebelum formulir. --}}
        <aside class="order-first lg:order-none">
            <div class="card-elevated p-6 lg:sticky lg:top-28">
                <h2 class="text-lg leading-6 font-semibold text-ink">{{ __('site.checkout.summary') }}</h2>

                <div class="mt-5 flex items-center gap-4">
                    <div class="w-26 shrink-0 overflow-hidden rounded-xl bg-mist">
                        @if ($image)
                            <img src="{{ $image }}" alt="" class="aspect-[26/24] w-full object-cover">
                        @else
                            <div class="flex aspect-[26/24] w-full items-center justify-center text-subtle" aria-hidden="true">
                                <x-site.icon name="bed" class="size-7" :stroke="1.25" />
                            </div>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="leading-snug font-semibold text-ink">{{ $room->name }}</p>
                        <p class="mt-0.5 text-sm text-muted">{{ $hotel->name }}</p>
                    </div>
                </div>

                <p class="mt-5 flex items-start gap-2.5 border-t border-line-soft pt-5 text-sm leading-relaxed text-ink-soft">
                    <x-site.icon name="calendar" class="mt-0.5 size-4.5 text-ink" />
                    <span>
                        {{ __('site.search.summary', [
                            'check_in' => $stay->checkIn->translatedFormat('j F Y'),
                            'check_out' => $stay->checkOut()->translatedFormat('j F Y'),
                            'nights' => $nights,
                            'guests' => trans_choice('site.search.guests_count', $stay->guests, ['count' => $stay->guests]),
                            'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
                        ]) }}
                    </span>
                </p>

                @if ($roomProblem === null)
                    <dl class="mt-5 space-y-3 border-t border-line-soft pt-5 text-sm">
                        @foreach ($quote->room->nightlyPrices as $date => $price)
                            <div class="flex justify-between gap-4 text-muted">
                                <dt>{{ CarbonImmutable::parse($date)->translatedFormat('D, j M') }}</dt>
                                <dd>{{ Money::rupiah($price) }}</dd>
                            </div>
                        @endforeach
                        <div class="flex justify-between gap-4 text-ink">
                            <dt>{{ __('site.checkout.room_line', ['rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]), 'nights' => $nights]) }}</dt>
                            <dd>{{ Money::rupiah($quote->roomSubtotal()) }}</dd>
                        </div>
                        @if ($quote->extrabed->quantity > 0 && $quote->extrabed->isAvailable())
                            <div class="flex justify-between gap-4 text-ink">
                                <dt>{{ __('site.checkout.extrabed_line', ['count' => $quote->extrabed->quantity, 'nights' => $nights]) }}</dt>
                                <dd>{{ Money::rupiah($quote->extrabedTotal()) }}</dd>
                            </div>
                        @endif
                        @if ($discount !== null)
                            <div class="flex justify-between gap-4 text-success">
                                <dt>
                                    {{ $discount->type === BookingDiscountType::PromoCode
                                        ? __('site.checkout.discount_promo', ['code' => $promo->code])
                                        : __('site.checkout.discount_loyalty', ['percent' => $discount->percent]) }}
                                </dt>
                                <dd class="font-semibold">−{{ Money::rupiah($discount->amount) }}</dd>
                            </div>
                        @endif
                        @if ($quote->fee() > 0)
                            <div class="flex justify-between gap-4 text-ink">
                                <dt>{{ __('site.checkout.fee') }}</dt>
                                <dd>{{ Money::rupiah($quote->fee()) }}</dd>
                            </div>
                        @endif
                        <div class="mt-5 flex justify-between gap-4 border-t border-line-soft pt-5 text-base font-semibold text-ink">
                            <dt>{{ __('site.checkout.amount_due') }}</dt>
                            <dd>{{ Money::rupiah($quote->amountDue()) }}</dd>
                        </div>
                    </dl>
                @endif
            </div>
        </aside>
    </div>
</x-layouts.site>
