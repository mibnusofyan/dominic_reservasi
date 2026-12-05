@props(['tone' => 'slate'])

{{-- Lencana status dengan warna peran design system dan titik penanda: menunggu, berhasil, gagal, atau netral. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs leading-5 font-semibold whitespace-nowrap ring-1 ring-inset',
    'bg-warning-soft text-warning ring-warning/25' => $tone === 'amber',
    'bg-success-soft text-success ring-success/20' => $tone === 'green',
    'bg-danger-soft text-danger ring-danger/20' => $tone === 'red',
    'bg-soft text-ink-soft ring-line' => ! in_array($tone, ['amber', 'green', 'red'], true),
]) }}><span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>{{ $slot }}</span>
