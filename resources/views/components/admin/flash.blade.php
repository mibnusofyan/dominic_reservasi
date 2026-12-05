{{-- Pesan hasil tindakan terakhir di panel admin: berhasil (status), perlu diperhatikan (warning), atau gagal (error). --}}
@if (session('status'))
    <p role="status" {{ $attributes->class('flex items-start gap-3 rounded-lg border border-success/25 bg-success-soft px-4 py-3 text-sm text-ink') }}>
        <x-site.icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-success" :stroke="2" />
        <span>{{ session('status') }}</span>
    </p>
@endif
@if (session('warning'))
    <p role="status" {{ $attributes->class('flex items-start gap-3 rounded-lg border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-ink') }}>
        <x-site.icon name="alert" class="mt-0.5 size-4 shrink-0 text-warning" :stroke="2" />
        <span>{{ session('warning') }}</span>
    </p>
@endif
@if (session('error'))
    <p role="alert" {{ $attributes->class('flex items-start gap-3 rounded-lg border border-danger/25 bg-danger-soft px-4 py-3 text-sm text-ink') }}>
        <x-site.icon name="alert" class="mt-0.5 size-4 shrink-0 text-danger" :stroke="2" />
        <span>{{ session('error') }}</span>
    </p>
@endif
