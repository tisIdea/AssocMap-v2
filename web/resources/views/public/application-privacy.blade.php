{{-- Shows the privacy and terms dialog used by the application. --}}
<dialog id="application-privacy-dialog" aria-labelledby="application-privacy-title" class="application-notice m-auto">
    <header class="application-notice-header">
        <span class="text-xs font-bold uppercase tracking-wider text-[#125db2]">AssocMap</span>
        <h2 id="application-privacy-title">Privacy Notice and Terms of Use</h2>
        <div class="application-notice-languages" aria-label="Notice language">
            <button type="button" data-privacy-language="en" aria-pressed="true">English</button>
            <button type="button" data-privacy-language="ceb" aria-pressed="false">Bisaya</button>
        </div>
    </header>

    <div data-privacy-content="en" class="application-notice-content">
        @include('public.policy.privacy-en')
        @include('public.policy.terms-en')
    </div>

    <div data-privacy-content="ceb" lang="ceb" hidden class="application-notice-content">
        @include('public.policy.privacy-ceb')
        @include('public.policy.terms-ceb')
    </div>

    <footer class="application-notice-footer">
        <button type="button" data-privacy-cancel class="min-h-11 rounded-lg border border-slate-300 px-4 font-semibold">Close</button>
        <button type="button" data-privacy-accept class="min-h-11 rounded-lg bg-[#125db2] px-4 font-semibold !text-white">I acknowledge and agree</button>
    </footer>
</dialog>
