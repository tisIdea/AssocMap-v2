@php
    $steps = ['Municipality', 'Association', 'Association profile', 'ID and personal information', 'Contact and livelihood', 'Supporting documents', 'Review and submit'];
@endphp
<nav aria-label="Application progress" class="py-1">
    <div class="grid gap-2 lg:hidden">
        <div class="flex items-center gap-2">
            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#125db2] text-xs font-bold text-white" aria-hidden="true">{{ $currentStep }}</span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold leading-4 !text-[#125db2]">Step {{ $currentStep }} of 7</p>
                <p class="text-sm font-bold leading-5">{{ $currentStep }}. {{ $steps[$currentStep - 1] }}</p>
            </div>
            <span class="shrink-0 text-xs font-bold">{{ $currentStep }} / 7</span>
        </div>
        <div class="grid grid-cols-7 gap-1" aria-hidden="true">
            @foreach ($steps as $step)
                <span @class(['h-1.5 rounded-full', 'bg-[#125db2]' => $loop->iteration <= $currentStep, 'bg-[#dce3ef]' => $loop->iteration > $currentStep])></span>
            @endforeach
        </div>
        <details>
            <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-lg px-2 text-[13px] font-bold text-[#125db2] hover:bg-[#ebf2fc]">
                <x-icon name="numbered-list" stroke-width="1.5" class="size-[18px]" /> View all 7 steps
            </summary>
            <ol class="mt-2 grid gap-1 border-t border-[#c3c6d0] pt-2 text-sm">
                @foreach ($steps as $step)
                    <li class="px-2 py-1" @if ($loop->iteration === $currentStep) aria-current="step" @endif>
                        {{ $loop->iteration }}. {{ $step }}
                    </li>
                @endforeach
            </ol>
        </details>
    </div>
    <ol class="hidden grid-cols-7 items-start gap-3 lg:grid">
        @foreach ($steps as $step)
            <li class="grid gap-1 text-[13px] leading-[18px]" @if ($loop->iteration === $currentStep) aria-current="step" @endif>
                <span class="flex items-center gap-1">
                    <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold', 'bg-[#125db2] text-white' => $loop->iteration <= $currentStep, 'bg-[#dce3ef]' => $loop->iteration > $currentStep])>{{ $loop->iteration }}</span>
                    @unless ($loop->last)
                        <span aria-hidden="true" @class(['h-0.5 flex-1', 'bg-[#125db2]' => $loop->iteration < $currentStep, 'bg-[#c3c6d0]' => $loop->iteration >= $currentStep])></span>
                    @endunless
                </span>
                <span>{{ $step }}</span>
            </li>
        @endforeach
    </ol>
</nav>
