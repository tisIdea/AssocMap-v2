@use('App\Support\PublicApplicationRequirements')

<ul data-application-help-step="{{ $step }}" @if ($step !== $currentStep) hidden @endif @class([
    'mt-4 list-disc pl-4 text-sm text-slate-700',
    'space-y-1.5 leading-5' => $step === 1,
    'space-y-2 leading-6' => $step !== 1,
])>
    @switch($step)
        @case(1)
            <li><strong>Eligibility.</strong> You must be {{ PublicApplicationRequirements::MINIMUM_AGE }} or older. Choose the municipality where you live and an association accepting applications there.</li>
            <li><strong>Valid ID.</strong> Prepare front and back photos of a PhilSys card, Philippine driver’s license, or voter’s ID. For ePhilID or Digital National ID, prepare one image showing your photo and details.</li>
            <li><strong>Personal and contact details.</strong> Full name (with any suffix), birth date, sex, active email, 11-digit Philippine mobile starting with 09, and address (barangay and sitio or street).</li>
            <li><strong>Livelihood.</strong> Prepare a short description of how you earn a living.</li>
            <li><strong>Uploads.</strong> A 2×2 portrait (white background, taken within six months) and a barangay residency certificate or clearance. A fishing or livelihood certificate is optional.</li>
            <li><strong>Review and submit.</strong> Check your details and files, then accept the Privacy Notice and Terms of Use. After submitting, save your full tracking number.</li>
            @break
        @case(2)
            <li>Know the association’s name? Enter it in <strong>Search associations</strong>.</li>
            <li>Look for the <strong>Accepting applications</strong> badge. Choose <strong>View association</strong> to check its location and projects before applying.</li>
            @break
        @case(3)
            @if (app(\App\Services\MembershipIntake::class)->isOpen($association))
                <li>Check the association’s barangay and projects. Choose <strong>Apply for membership</strong> to start.</li>
                <li>Have one of these ready for the next step. A PhilSys card, Philippine driver’s license, or voter’s ID needs both sides. An ePhilID or Digital National ID needs one image showing your photo and details.</li>
            @else
                <li>Applications are closed here. Choose <strong>Back to associations</strong> and look for the <strong>Accepting applications</strong> badge.</li>
            @endif
            @break
        @case(4)
            <li>Use your camera or add clear JPG or PNG images, up to 5 MB each. A physical card needs both sides. An ePhilID or Digital National ID needs one image.</li>
            <li>Check that your name, including any middle name or suffix, and your birth date and sex match your ID.</li>
            <li>Next, you’ll need an active mobile number, an email you can open, your barangay, and your sitio or street address.</li>
            @break
        @case(5)
            <li>Use an 11-digit Philippine mobile number starting with <strong>09</strong> and an email you can open.</li>
            <li>Select your barangay of residence and enter your sitio or street address. Briefly describe how you earn a living.</li>
            <li>For the next step, prepare a separate 2×2 portrait and either a barangay residency certificate or barangay clearance.</li>
            @break
        @case(6)
            <li>Upload a <strong>2×2 portrait</strong> taken within the last six months against a white background. Use JPG or PNG.</li>
            <li>Upload either a <strong>barangay residency certificate</strong> or <strong>barangay clearance</strong>. Use JPG, PNG, or PDF.</li>
            <li>Each file can be up to 5 MB. Your ID images are already included. The {{ implode(', ', PublicApplicationRequirements::OPTIONAL_DOCUMENTS) }} is optional.</li>
            @break
        @case(7)
            <li>Check your name, birth date, contact details, address, and uploads. Choose <strong>Back</strong> if you need to correct anything.</li>
            <li>Read and accept the <strong>Privacy Notice and Terms of Use</strong>. Choose <strong>Submit application</strong>, then confirm.</li>
            <li>Copy the full tracking number from your receipt and keep it private. Use it on <strong>Track your application</strong> to check your status.</li>
            @break
    @endswitch
</ul>
