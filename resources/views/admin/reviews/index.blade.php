@php
    use App\Domain\Member\ReviewStatus;
    use App\Domain\Staff\Staff;
    use App\Http\Admin\Controllers\ReviewController;
    use App\Http\Admin\StatusBadge;

    // Tab saringan: label dan jumlah ulasan per status; "Semua" tanpa saringan.
    $active = $status?->value ?? '';
    $tabs = ['' => ['Semua', array_sum($counts)]];
    foreach (ReviewStatus::cases() as $case) {
        $tabs[$case->value] = [StatusBadge::review($case)[0], $counts[$case->value] ?? 0];
    }
    $pending = $counts[ReviewStatus::Pending->value] ?? 0;
@endphp

{{-- Moderasi dan balasan ulasan hotel aktif (matriks fitur E-18). --}}
<x-layouts.admin title="Ulasan">
    <p class="max-w-3xl text-sm text-slate-600">
        Ulasan dari tamu yang sudah menginap. Ulasan baru menunggu moderasi dan baru tampil di beranda hotel setelah ditampilkan
        staf, bersama nama depan dan inisial nama belakang tamu. Balasan hotel tampil di bawah ulasannya.
    </p>

    @if ($pending > 0)
        <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ number_format($pending, 0, ',', '.') }} ulasan menunggu moderasi.
        </p>
    @endif

    <nav aria-label="Saring ulasan menurut status" class="mt-4 flex flex-wrap gap-2 text-sm">
        @foreach ($tabs as $value => [$label, $count])
            <a href="{{ route('admin.reviews.index', $value === '' ? [] : ['status' => $value]) }}"
               @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white' => $value === $active, 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => $value !== $active])
               @if ($value === $active) aria-current="page" @endif>{{ $label }} ({{ number_format($count, 0, ',', '.') }})</a>
        @endforeach
    </nav>

    @if ($reviews->isEmpty())
        <x-admin.empty class="mt-4">{{ $status === null ? 'Belum ada ulasan untuk hotel ini.' : 'Tidak ada ulasan dengan status ini.' }}</x-admin.empty>
    @else
        <ol class="mt-4 space-y-4">
            @foreach ($reviews as $review)
                @php
                    $bag = $errors->getBag('review-'.$review->id);
                    $mine = old('form') === 'review-'.$review->id;
                    $name = $review->member->displayName();
                    $moderation = $moderations[$review->id] ?? null;
                @endphp
                <li id="ulasan-{{ $review->id }}" class="scroll-mt-4 rounded-lg border border-slate-200 bg-white p-5 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="text-base text-amber-500" aria-hidden="true">{{ str_repeat('★', $review->rating) }}<span class="text-slate-300">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                            <span class="font-medium text-slate-900">{{ $review->rating }} dari 5</span>
                            <span class="text-slate-500">{{ __('site.review.ratings.'.$review->rating, [], 'id') }}</span>
                        </p>
                        <x-admin.review-status :status="$review->status" />
                    </div>

                    @if ($review->comment !== null)
                        <p class="mt-3 whitespace-pre-line text-slate-800">{{ $review->comment }}</p>
                    @else
                        <p class="mt-3 text-slate-500">Tanpa komentar.</p>
                    @endif

                    <p class="mt-3 text-xs text-slate-500">
                        {{ $name }} · menginap {{ $review->booking->check_in_date->translatedFormat('j M Y') }} – {{ $review->booking->check_out_date->translatedFormat('j M Y') }}
                        · dikirim {{ $review->created_at?->translatedFormat('j M Y') }} · booking
                        @if ($adminStaff->can('bookings.manage'))
                            <a href="{{ route('admin.bookings.show', ['code' => $review->booking->code]) }}" class="admin-link font-mono">{{ $review->booking->code }}</a>
                        @else
                            <span class="font-mono">{{ $review->booking->code }}</span>
                        @endif
                        @if ($review->published_at !== null)
                            · pertama tampil {{ $review->published_at->translatedFormat('j M Y') }}
                        @endif
                    </p>
                    @if ($moderation !== null)
                        @php
                            $moderator = $moderation->causer instanceof Staff ? $moderation->causer->fullName() : 'staf';
                            $action = $moderation->event === 'published' ? 'Ditampilkan' : 'Disembunyikan';
                        @endphp
                        <p class="mt-1 text-xs text-slate-500">{{ $action }} oleh {{ $moderator }} pada {{ $moderation->created_at?->translatedFormat('j M Y, H:i') }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($review->status !== ReviewStatus::Published)
                            <form method="POST" action="{{ route('admin.reviews.publish', ['review' => $review->id]) }}">
                                @csrf
                                <button type="submit" class="admin-btn">Tampilkan<span class="sr-only"> ulasan {{ $name }}</span></button>
                            </form>
                        @endif
                        @if ($review->status !== ReviewStatus::Hidden)
                            <form method="POST" action="{{ route('admin.reviews.hide', ['review' => $review->id]) }}">
                                @csrf
                                <button type="submit" class="admin-btn-secondary">Sembunyikan<span class="sr-only"> ulasan {{ $name }}</span></button>
                            </form>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.reviews.reply', ['review' => $review->id]) }}" class="mt-4">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="form" value="review-{{ $review->id }}">
                        <label for="reply-{{ $review->id }}" class="block text-sm font-medium text-slate-800">Balasan hotel</label>
                        <textarea id="reply-{{ $review->id }}" name="reply" rows="3" maxlength="{{ ReviewController::MAX_REPLY }}" class="admin-input mt-1"
                                  aria-describedby="reply-{{ $review->id }}-hint{{ $bag->has('reply') ? ' reply-'.$review->id.'-error' : '' }}"
                                  @if ($bag->has('reply')) aria-invalid="true" @endif>{{ $mine ? old('reply') : $review->reply }}</textarea>
                        <p id="reply-{{ $review->id }}-hint" class="mt-1 text-xs text-slate-500">
                            Teks biasa. Tampil di bawah ulasan selama ulasannya tampil. Kosongkan untuk menghapus balasan.
                        </p>
                        @if ($bag->has('reply'))
                            <p id="reply-{{ $review->id }}-error" class="mt-1 text-sm text-red-700">{{ $bag->first('reply') }}</p>
                        @endif
                        @if ($review->replied_at !== null)
                            <p class="mt-1 text-xs text-slate-500">
                                Dibalas {{ $review->replier instanceof Staff ? $review->replier->fullName() : 'staf' }} pada {{ $review->replied_at->translatedFormat('j M Y, H:i') }}
                            </p>
                        @endif
                        <button type="submit" class="admin-btn-secondary mt-2">Simpan balasan</button>
                    </form>
                </li>
            @endforeach
        </ol>

        <div class="mt-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.admin>
