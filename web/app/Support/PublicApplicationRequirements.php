<?php

namespace App\Support;

final class PublicApplicationRequirements
{
    // The ID keys match the browser's capture and OCR profiles.
    public const VALID_IDS = [
        'PhilSys ID' => ['label' => 'Physical National ID (PhilSys)', 'image' => 'front of the card. You can also add the back to help fill in the sex field'],
        'ePhilID' => ['label' => 'Printed ePhilID or Digital National ID', 'image' => 'page or screen showing your photo and details'],
        "Driver's license" => ['label' => "Philippine driver's license", 'image' => 'front of the card. The back is optional'],
        "Voter's ID" => ['label' => "Voter's ID", 'image' => 'front of the card'],
    ];

    public const REQUIRED_PHOTO = '2x2 ID photo';

    public const REQUIRED_RESIDENCY = 'Residency / clearance';

    public const OPTIONAL_DOCUMENTS = [
        'Barangay Certificate of Fishing or Livelihood',
    ];

    public const FISHING_ACTIVITIES = ['Fish capture', 'Aquaculture', 'Gleaning', 'Fish processing', 'Fish vending', 'Other'];
}
