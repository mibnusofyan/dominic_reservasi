@props(['status'])

@php([$label, $tone] = \App\Http\Admin\StatusBadge::review($status))

<x-admin.badge :tone="$tone">{{ $label }}</x-admin.badge>
