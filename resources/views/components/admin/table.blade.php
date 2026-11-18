@props(['caption'])

{{-- Tabel daftar admin. Baris kepala lewat slot "head"; tabel lebar bisa digeser di layar kecil. --}}
<div {{ $attributes->class('overflow-x-auto rounded-lg border border-slate-200 bg-white') }}>
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
            {{ $head }}
        </thead>
        <tbody class="divide-y divide-slate-100 align-top">
            {{ $slot }}
        </tbody>
    </table>
</div>
