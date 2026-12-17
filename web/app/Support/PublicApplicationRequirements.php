<?php

namespace App\Support;

final class PublicApplicationRequirements
{
    // The ID keys match the browser's capture and OCR profiles.
    public const VALID_IDS = [
        'PhilSys ID' => ['label' => 'Physical National ID (PhilSys)', 'image' => 'front and back of the card', 'requires_back' => true],
        'ePhilID' => ['label' => 'Printed ePhilID or Digital National ID', 'image' => 'page or screen showing your photo and details', 'requires_back' => false],
        "Driver's license" => ['label' => "Philippine driver's license", 'image' => 'front and back of the card', 'requires_back' => true],
        "Voter's ID" => ['label' => "Voter's ID", 'image' => 'front and back of the card', 'requires_back' => true],
    ];

    public const REQUIRED_PHOTO = '2x2 ID photo';

    public const MINIMUM_AGE = 18;

    public const SEX_OPTIONS = ['Female', 'Male'];

    public const REQUIRED_RESIDENCY = 'Residency / clearance';

    public const OPTIONAL_DOCUMENTS = [
        'Barangay Certificate of Fishing or Livelihood',
    ];

    public const FISHING_ACTIVITIES = ['Fish capture', 'Aquaculture', 'Gleaning', 'Fish processing', 'Fish vending', 'Other'];
}
