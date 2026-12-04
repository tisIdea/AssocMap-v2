<?php

// Loads the administrator dashboard.

namespace App\Http\Controllers;

use App\Models\Association;
use Illuminate\Http\Response;

class AdminDashboardController extends Controller
{
    public function index(): Response
    {
        $associations = Association::query()->whereNull('archived_at')
            ->with(['barangay.municipality', 'currentFieldAssignment.officer', 'currentPresidentTerm.membership'])
            ->orderBy('name')->orderBy('id')->paginate(15);

        return response()->view('admin.index', compact('associations'))
            ->header('Cache-Control', 'no-store, private');
    }
}
