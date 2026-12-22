<?php

namespace App\Services\Project;

use DomainException;

final class DomainRuleException extends DomainException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
