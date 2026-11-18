@props(['tone' => 'slate'])

<span {{ $attributes->class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
    'bg-amber-100 text-amber-900' => $tone === 'amber',
    'bg-green-100 text-green-900' => $tone === 'green',
    'bg-red-100 text-red-900' => $tone === 'red',
    'bg-slate-100 text-slate-700' => ! in_array($tone, ['amber', 'green', 'red'], true),
]) }}>{{ $slot }}</span>
