@props(['caption'])

{{-- Tabel daftar admin. Baris kepala lewat slot "head"; tabel lebar bisa digeser di layar kecil. Kepala tabel huruf biasa
     abu-abu dan baris menyala saat disorot, seperti tabel panel tuan rumah Airbnb. --}}
<div {{ $attributes->class('overflow-x-auto rounded-lg border border-slate-200 bg-white') }}>
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="text-left text-xs font-semibold text-muted">
            {{ $head }}
        </thead>
        <tbody class="divide-y divide-slate-100 align-top [&>tr]:transition-colors [&>tr:hover]:bg-soft">
            {{ $slot }}
        </tbody>
    </table>
</div>
