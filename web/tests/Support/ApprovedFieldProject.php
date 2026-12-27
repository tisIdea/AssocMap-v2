<?php

namespace Tests\Support;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectInputCategory;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use Illuminate\Http\UploadedFile;

trait ApprovedFieldProject
{
    private function approvedFieldProject(User $admin, Association $association, string $label): Project
    {
        $source = file_get_contents(base_path('../docs/testing/alcantara-synthetic-project-approval.pdf'));
        $file = UploadedFile::fake()->createWithContent('approval.pdf', $source."\n% Synthetic $label\n");

        return app(ApprovalImport::class)->import($admin, $association, Commodity::firstOrCreate(['name' => 'Milkfish']), $file, [
            'approved' => true, 'program_year' => 2026, 'project_name' => "$label Project", 'production_system' => 'Cage culture',
            'lines' => [[
                'item' => "$label Feed", 'unit' => 'bags', 'quantity' => 20,
                'category' => ProjectInputCategory::Feed->value, 'source_allocation' => 'Demo allocation',
            ]],
        ]);
    }
}
