<?php

namespace App\Services;

enum ProjectActivityType: string
{
    case Delivery = 'project_deliveries';
    case Training = 'project_trainings';

    public function completionDateColumn(): string
    {
        return match ($this) {
            self::Delivery => 'delivered_on',
            self::Training => 'held_on',
        };
    }
}
