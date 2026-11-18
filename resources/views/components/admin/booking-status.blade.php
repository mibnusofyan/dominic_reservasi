@props(['status'])

@php([$label, $tone] = \App\Http\Admin\StatusBadge::booking($status))

<x-admin.badge :tone="$tone">{{ $label }}</x-admin.badge>
