<aside class="rounded-xl border border-[#dce3ef] bg-white p-4 shadow-sm lg:sticky lg:top-24" aria-labelledby="prepare-heading">
    <div class="flex items-center gap-2.5 border-b border-slate-200 pb-3">
        <x-icon name="clipboard-check-outline" stroke-width="1.5" class="size-5 shrink-0 text-[#125db2]" />
        <h2 id="prepare-heading" class="text-lg font-bold text-[#00274e]">Before you begin</h2>
    </div>
    @foreach ($currentStep === 4 ? [4, 5, 6, 7] : [$currentStep] as $step)
        @include('public.application-step-help', ['step' => $step])
    @endforeach
    <button type="button" data-application-next-open aria-haspopup="dialog" aria-controls="application-next-dialog" class="mt-2 min-h-11 text-sm font-semibold text-[#125db2] underline underline-offset-4">Application guide</button>
</aside>

<dialog id="application-next-dialog" aria-labelledby="application-next-heading" class="m-auto max-h-[90vh] w-[min(90vw,36rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-7 shadow-2xl backdrop:bg-[#00274e]/60">
    <h2 id="application-next-heading" class="text-xl font-bold text-[#00274e]">Application guide</h2>
    @include('public.application-requirements')
    <form method="dialog" class="mt-6"><button class="min-h-11 rounded-lg bg-[#125db2] px-5 font-semibold text-white">Close</button></form>
</dialog>
