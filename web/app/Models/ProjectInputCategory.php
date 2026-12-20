<?php

namespace App\Models;

enum ProjectInputCategory: string
{
    case StockingMaterial = 'stocking_material';
    case InstallationMaterial = 'installation_material';
    case HarvestMaterial = 'harvest_material';
    case Feed = 'feed';
    case Other = 'other';
}
