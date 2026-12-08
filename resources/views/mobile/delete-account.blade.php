@php
    use App\Domain\Member\MemberAuthCodes;

    $app = config('app.name');
@endphp

{{--
    Hapus akun tanpa aplikasi (keputusan M-11; docs/mobile/KONTRAK-API.md §7.5): email, lalu kode dan persetujuan, lalu
    selesai. Langkahnya dipilih AccountDeletionPageController lewat $step: email, code, blocked, atau done.
--}}
@extends('mobile.layout')

@section('title', match ($step) {
    'code' => __('mobile.delete_page.code_title'),
    'blocked' => __('mobile.delete_page.blocked_title'),
    'done' => __('mobile.delete_page.done_title'),
    default => __('mobile.delete_page.page_title'),
})

@section('content')
    <div class="document">
        @if ($step === 'email')
            <h1>{{ __('mobile.delete_page.title', ['app' => $app]) }}</h1>
            <p>{{ __('mobile.delete_page.intro', ['app' => $app]) }}</p>

            <h2>{{ __('mobile.delete_page.how_title') }}</h2>
            <ul>
                <li>{{ __('mobile.delete_page.how_app') }}</li>
                <li>{{ __('mobile.delete_page.how_web') }}</li>
            </ul>

            <h2>{{ __('mobile.delete_page.deleted_title') }}</h2>
            <ul>
                @foreach (__('mobile.delete_page.deleted_items') as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>

            <h2>{{ __('mobile.delete_page.kept_title') }}</h2>
            <ul>
                @foreach (__('mobile.delete_page.kept_items') as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
            <p>{!! __('mobile.delete_page.privacy', ['link' => '<a href="'.e($privacyUrl).'">'.e(__('mobile.delete_page.privacy_link')).'</a>']) !!}</p>

            <h2>{{ __('mobile.delete_page.condition_title') }}</h2>
            <p>{{ __('mobile.delete_page.condition') }}</p>
            <p>{{ __('mobile.delete_page.again') }}</p>

            <form method="POST" action="{{ route('mobile.account.delete.code', absolute: false) }}" novalidate>
                <label for="email">{{ __('mobile.delete_page.email_label') }}</label>
                <input id="email" name="email" type="email" value="{{ $email }}" maxlength="150" autocomplete="email" required
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')
                    <p id="email-error" class="error" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="button">{{ __('mobile.delete_page.send_code') }}</button>
            </form>
        @elseif ($step === 'code')
            <h1>{{ __('mobile.delete_page.code_title') }}</h1>
            <p>{{ __('mobile.delete_page.code_text', ['email' => $email, 'minutes' => MemberAuthCodes::TTL_MINUTES]) }}</p>
            @if ($notice !== null)
                <p class="note" role="status">{{ $notice }}</p>
            @endif

            <form method="POST" action="{{ route('mobile.account.delete.confirm', absolute: false) }}" novalidate>
                <input type="hidden" name="email" value="{{ $email }}">
                <label for="code">{{ __('mobile.delete_page.code_label') }}</label>
                <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
                       @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                @error('code')
                    <p id="code-error" class="error" role="alert">{{ $message }}</p>
                @enderror
                <label class="check">
                    <input type="checkbox" name="confirm" value="1" required
                           @error('confirm') aria-invalid="true" aria-describedby="confirm-error" @enderror>
                    <span>{{ __('mobile.delete_page.confirm_label') }}</span>
                </label>
                @error('confirm')
                    <p id="confirm-error" class="error" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="button danger">{{ __('mobile.delete_page.delete_button') }}</button>
            </form>
            <p class="hint"><a href="{{ route('mobile.account.delete', absolute: false) }}">{{ __('mobile.delete_page.start_over') }}</a></p>
        @elseif ($step === 'blocked')
            <h1>{{ __('mobile.delete_page.blocked_title') }}</h1>
            <p>{{ __('mobile.errors.ACCOUNT_HAS_ACTIVE_BOOKINGS') }}</p>
            <p>{{ __('mobile.delete_page.blocked_bookings') }}</p>
            <ul>
                @foreach ($bookingCodes as $bookingCode)
                    <li>{{ $bookingCode }}</li>
                @endforeach
            </ul>
            <p class="hint">{{ __('mobile.delete_page.blocked_hint') }}</p>
        @else
            <h1>{{ __('mobile.delete_page.done_title') }}</h1>
            <p>{{ __('mobile.delete_page.done_text') }}</p>
        @endif
    </div>
@endsection
