<header class="relative isolate flex flex-col gap-6 overflow-hidden rounded-2xl bg-[#00274e] px-5 py-6 sm:px-8 sm:py-8 lg:flex-row lg:items-center lg:justify-between">
            <span aria-hidden="true" class="pointer-events-none absolute -bottom-20 -right-16 -z-10 h-40 w-72 rotate-[-12deg] rounded-[45%] bg-[#24496d] opacity-80 sm:h-52 sm:w-96"></span>
            <span aria-hidden="true" class="pointer-events-none absolute -bottom-20 right-12 -z-10 h-36 w-48 rotate-[18deg] rounded-[42%] bg-[#163c61] opacity-80 sm:h-48 sm:w-64"></span>
            <div class="min-w-0 max-w-3xl">
                <span class="inline-flex items-center gap-2 rounded-full border border-[#376a9b] bg-[#103d6c] px-3 py-1 text-xs font-bold uppercase tracking-wide text-[#c8e3ff]"><x-icon name="clipboard-check" class="h-4 w-4" /> Membership application</span>
                <h1 class="mt-3 text-3xl font-bold leading-tight tracking-tight text-white sm:text-4xl">Apply to join an association</h1>
                <p class="mt-2 text-sm leading-6 !text-[#d5e8fa] sm:text-base">{{ $applicationIntro }}</p>
            </div>
            <a href="{{ route('public.application.tracking') }}" class="group flex min-h-16 items-center gap-4 rounded-xl border border-[#dce3ef] bg-white px-4 py-3 shadow-sm transition-colors hover:border-[#125db2] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white motion-reduce:transition-none lg:shrink-0">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#125db2]" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M12 3 4.5 6v5.25c0 4.6 3.2 8.7 7.5 9.75 4.3-1.05 7.5-5.15 7.5-9.75V6L12 3Z"/></svg></span>
                <span class="min-w-0 text-sm leading-6"><span class="block text-slate-600">Already submitted an application?</span><span class="inline-flex items-center gap-2 font-bold text-[#125db2]">Track your application <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 8.25 21 12m0 0-3.75 3.75M21 12H3"/></svg></span></span>
            </a>
        </header>
