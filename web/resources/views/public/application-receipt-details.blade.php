{{-- Both receipt dialogs present the same submission details. --}}
<dl class="mt-5 space-y-4 rounded-lg bg-slate-50 p-4 text-sm">
    <div><dt class="text-slate-600">Application No. / Tracking number</dt><dd data-{{ $receiptPrefix }}receipt-tracking class="mt-1 break-all font-bold text-[#00274e]"></dd></div>
    <div><dt class="text-slate-600">Status</dt><dd data-{{ $receiptPrefix }}receipt-status class="mt-1 font-semibold text-[#00274e]"></dd></div>
    <div><dt class="text-slate-600">Association</dt><dd data-{{ $receiptPrefix }}receipt-association class="mt-1 break-words font-semibold text-[#00274e]"></dd></div>
    <div><dt class="text-slate-600">Date and time submitted</dt><dd data-{{ $receiptPrefix }}receipt-date class="mt-1 font-semibold text-[#00274e]"></dd></div>
    <div class="border-t border-slate-200 pt-4"><dt class="text-slate-600">Private access code</dt><dd data-{{ $receiptPrefix }}receipt-code class="mt-1 break-all font-bold text-[#00274e]"></dd></div>
</dl>
