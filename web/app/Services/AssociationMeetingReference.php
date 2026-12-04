<?php

namespace App\Services;

final readonly class AssociationMeetingReference
{
    public function __construct(public string $associationId, public string $meetingId) {}
}
