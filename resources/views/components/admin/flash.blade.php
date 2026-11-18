{{-- Pesan hasil tindakan terakhir di panel admin: berhasil (status), perlu diperhatikan (warning), atau gagal (error). --}}
@if (session('status'))
    <p role="status" {{ $attributes->class('rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900') }}>{{ session('status') }}</p>
@endif
@if (session('warning'))
    <p role="status" {{ $attributes->class('rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900') }}>{{ session('warning') }}</p>
@endif
@if (session('error'))
    <p role="alert" {{ $attributes->class('rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900') }}>{{ session('error') }}</p>
@endif
