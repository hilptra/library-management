@props([
    'status',
])

@php
    $labels = [
        'pending' => 'Menunggu Persetujuan',
        'borrowed' => 'Dipinjam',
        'returned' => 'Dikembalikan',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];

    $classes = match ($status) {
        'pending' => 'bg-amber-100 text-amber-800 border border-amber-200/60',
        'borrowed' => 'bg-blue-100 text-blue-800 border border-blue-200/60',
        'returned' => 'bg-emerald-100 text-emerald-800 border border-emerald-200/60',
        'rejected' => 'bg-rose-100 text-rose-800 border border-rose-200/60',
        'cancelled' => 'bg-slate-100 text-slate-600 border border-slate-200/60',
        default => 'bg-slate-100 text-slate-600 border border-slate-200/60',
    };
@endphp

<span {{ $attributes->merge(['class' => "px-3 py-1 rounded-full text-xs font-bold inline-block {$classes}"]) }}>
    {{ $labels[$status] ?? ucfirst($status) }}
</span>
