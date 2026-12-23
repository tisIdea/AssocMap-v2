<span class="inline-flex w-fit rounded-full px-2.5 py-1 text-xs font-bold {{ $association->membership_applications_open ? 'bg-[#e8f5ee] !text-[#0b462b]' : 'bg-[#fff4e5] !text-[#5c3600]' }}">
    {{ $association->membership_applications_open ? 'Accepting applications' : 'Not accepting applications' }}
</span>
