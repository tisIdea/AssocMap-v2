@use('App\Support\PublicApplicationRequirements')

<ul class="mt-3 list-disc space-y-3 pl-5 text-sm leading-5 text-slate-800">
    <li><strong>Membership:</strong> Any current association membership must end before you can join another.</li>
    <li><strong>Residence:</strong> Choose the municipality where you live. Have your barangay and sitio or street address ready. Your barangay can differ from the association's barangay if both are in the same municipality.</li>
    <li>
        <strong>One valid ID:</strong> Take a clear photo or have a JPG or PNG ready (up to 5 MB per image). Choose one:
        <ul class="mt-2 list-[circle] space-y-1 pl-4">
            @foreach (PublicApplicationRequirements::VALID_IDS as $id)
                <li>{{ $id['label'] }}: {{ $id['image'] }}.</li>
            @endforeach
        </ul>
    </li>
    <li><strong>Eligibility:</strong> You must be at least 18 when you apply and live in the association’s municipality. Your barangay may be different.</li>
    <li><strong>Personal and contact details:</strong> First name, last name, birth date, sex, an email you can access, and an 11-digit Philippine mobile number starting with 09. Add your middle name and suffix if applicable.</li>
    <li><strong>Livelihood:</strong> Briefly describe how you currently earn a living, up to 2,000 characters. If you have no current livelihood or fishing experience, say so. You may also select a fishing activity and give a reason for applying (up to 300 words and 2,000 characters).</li>
    <li><strong>One recent 2×2 ID photo:</strong> This is a separate portrait with a white background, taken within the last six months. Upload as a JPG or PNG, up to 5 MB.</li>
    <li><strong>Residency / clearance:</strong> Upload a barangay certificate of residency or barangay clearance. JPG, PNG, or PDF, up to 5 MB.</li>
    <li><strong>Optional upload:</strong> {{ implode(', ', PublicApplicationRequirements::OPTIONAL_DOCUMENTS) }}, if available. JPG, PNG, or PDF, up to 5 MB.</li>
    <li><strong>Before submitting:</strong> Check your details and read and accept the Privacy Notice and Terms of Use. Save the tracking number shown after submission.</li>
</ul>
