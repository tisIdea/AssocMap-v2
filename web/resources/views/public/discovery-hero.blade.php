@push('styles')
    @vite('resources/css/membership-flow.css')
@endpush

<div class="membership-discovery">
    <x-membership-hero :title="$heading" eyebrow="Membership application" :description="$intro" />
</div>
