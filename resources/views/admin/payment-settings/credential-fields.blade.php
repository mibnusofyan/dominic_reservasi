{{-- Isian Client ID dan secret key, untuk mengganti kredensial akun dan untuk akun baru. Secret key tidak pernah diisi
     ulang, juga setelah galat; pesan yang bukan tentang satu isian (misalnya Doku tidak bisa dihubungi) tampil di bawahnya. --}}
@php
    $describedBy = fn (string $field): string => trim($prefix.'-'.$field.'-hint '.($fieldBag->has($field) ? $prefix.'-'.$field.'-error' : ''));
@endphp
<div class="grid gap-4 sm:max-w-xl sm:grid-cols-2">
    <div>
        <label for="{{ $prefix }}-client_id" class="block text-sm font-medium text-slate-800">Client ID</label>
        <input id="{{ $prefix }}-client_id" name="client_id" type="text" required autocomplete="off" spellcheck="false" class="admin-input mt-1"
               value="{{ $clientId }}" aria-describedby="{{ $describedBy('client_id') }}" @if ($fieldBag->has('client_id')) aria-invalid="true" @endif>
        @if ($fieldBag->has('client_id'))
            <p id="{{ $prefix }}-client_id-error" class="mt-1 text-sm text-red-700">{{ $fieldBag->first('client_id') }}</p>
        @endif
    </div>
    <div>
        <label for="{{ $prefix }}-secret_key" class="block text-sm font-medium text-slate-800">Secret key</label>
        <input id="{{ $prefix }}-secret_key" name="secret_key" type="password" required autocomplete="new-password" spellcheck="false" class="admin-input mt-1"
               aria-describedby="{{ $describedBy('secret_key') }}" @if ($fieldBag->has('secret_key')) aria-invalid="true" @endif>
        @if ($fieldBag->has('secret_key'))
            <p id="{{ $prefix }}-secret_key-error" class="mt-1 text-sm text-red-700">{{ $fieldBag->first('secret_key') }}</p>
        @endif
    </div>
</div>
<p id="{{ $prefix }}-client_id-hint" class="text-xs text-slate-500">Client ID dan secret key ada di Back Office Doku.</p>
<p id="{{ $prefix }}-secret_key-hint" class="text-xs text-slate-500">{{ $hint }}</p>
@if ($fieldBag->has('credentials'))
    <p role="alert" class="text-sm text-red-700">{{ $fieldBag->first('credentials') }}</p>
@endif
