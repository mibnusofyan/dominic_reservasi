@props(['status'])

@php([$label, $tone] = \App\Http\Admin\StatusBadge::payment($status))

<x-admin.badge :tone="$tone">{{ $label }}</x-admin.badge>
