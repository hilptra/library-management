@props([
    'openVar' => 'confirmOpen',
    'actionVar' => 'confirmAction',
    'messageExpr' => 'confirmMessage',
    'title' => 'Konfirmasi',
    'method' => 'PATCH',
    'variant' => 'emerald',
    'cancelLabel' => 'Batal',
    'confirmLabel' => 'Konfirmasi',
])

@php
    $iconWrapClass = $variant === 'rose'
        ? 'bg-rose-50 text-rose-600'
        : 'bg-emerald-50 text-emerald-600';

    $confirmBtnClass = $variant === 'rose'
        ? 'bg-rose-600 hover:bg-rose-700 text-white'
        : 'bg-[#409a63] hover:bg-[#348353] text-white';
@endphp

<div x-show="{{ $openVar }}" x-cloak
    @keydown.escape.window="{{ $openVar }} = false"
    role="dialog" aria-modal="true"
    class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl p-6 sm:p-8 w-full max-w-md max-h-[90vh] overflow-y-auto shadow-xl border border-slate-100 space-y-4"
        @click.outside="{{ $openVar }} = false">
        <div class="flex items-start gap-4">
            <div class="p-3 rounded-2xl {{ $iconWrapClass }} shrink-0">
                @if ($variant === 'rose')
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                @else
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                @endif
            </div>
            <div>
                <h3 class="text-lg font-extrabold text-slate-900">{{ $title }}</h3>
                <p class="text-xs text-slate-500 font-medium mt-1 leading-relaxed" x-text="{{ $messageExpr }}"></p>
            </div>
        </div>

        <form method="POST" :action="{{ $actionVar }}" class="flex justify-end gap-2 pt-2">
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif
            <button type="button" @click="{{ $openVar }} = false"
                class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition-colors">
                {{ $cancelLabel }}
            </button>
            <button type="submit"
                class="px-5 py-2.5 rounded-xl {{ $confirmBtnClass }} font-bold text-xs shadow-2xs transition-colors">
                {{ $confirmLabel }}
            </button>
        </form>
    </div>
</div>
