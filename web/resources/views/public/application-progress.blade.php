<nav class="mt-4 rounded-xl border border-[#dce3ef] bg-white px-4 py-4 sm:px-6" aria-label="Application progress">
    <ol class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
        @foreach (['Municipality', 'Association', 'Association profile', 'ID & personal', 'Contact & livelihood', 'Documents', 'Review & submit'] as $label)
            @php($current = $loop->iteration === $currentStep)
            <li @if ($loop->iteration > 3) data-progress="{{ $loop->iteration - 3 }}" @endif @if ($current) aria-current="step" @endif
                class="flex min-w-0 items-center gap-2 font-semibold {{ $current ? 'text-[#125db2]' : 'text-slate-500' }}">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs {{ $current ? 'bg-[#125db2] text-white' : 'bg-[#edf2fa] text-[#526679]' }}">{{ $loop->iteration }}</span>
                <div class="min-w-0"><span class="block text-xs">Step {{ $loop->iteration }}</span><span class="block text-xs leading-4 text-[#00274e]">{{ $label }}</span></div>
            </li>
        @endforeach
    </ol>
</nav>
