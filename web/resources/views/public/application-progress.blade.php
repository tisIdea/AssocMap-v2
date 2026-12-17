<nav class="mt-4 py-1" aria-label="Application progress">
    <div class="mb-3 grid grid-cols-7 gap-1 lg:hidden" aria-hidden="true">
        @foreach (range(1, 7) as $step)
            <span data-application-progress-segment="{{ $step }}" @class(['h-1.5 rounded-full', 'bg-[#125db2]' => $step <= $currentStep, 'bg-[#dce3ef]' => $step > $currentStep])></span>
        @endforeach
    </div>
    <ol class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7 lg:items-start lg:gap-3">
        @foreach (['Municipality', 'Association', 'Association profile', 'ID & personal', 'Contact & livelihood', 'Documents', 'Review & submit'] as $label)
            @php($current = $loop->iteration === $currentStep)
            <li @if ($loop->iteration > 3) data-progress="{{ $loop->iteration - 3 }}" @endif @if ($current) aria-current="step" @endif
                class="flex min-w-0 items-center gap-1.5 font-semibold lg:grid {{ $current ? 'text-[#125db2]' : 'text-slate-500' }}">
                <div class="flex items-center gap-1">
                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs {{ $current ? 'bg-[#125db2] text-white' : 'bg-[#edf2fa] text-[#526679]' }}">{{ $loop->iteration }}</span>
                    @unless ($loop->last)
                        <span aria-hidden="true" data-application-progress-connector="{{ $loop->iteration }}" @class(['hidden h-0.5 flex-1 lg:block', 'bg-[#125db2]' => $loop->iteration < $currentStep, 'bg-[#c3c6d0]' => $loop->iteration >= $currentStep])></span>
                    @endunless
                </div>
                <div class="min-w-0"><span class="block text-xs">Step {{ $loop->iteration }}</span><span class="block text-xs leading-4 text-[#00274e]">{{ $label }}</span></div>
            </li>
        @endforeach
    </ol>
</nav>
