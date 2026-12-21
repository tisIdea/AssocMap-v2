<?php

// Defines the application command-line tasks.

use App\Models\User;
use App\Services\Project\ApprovalReviews;
use App\Services\Project\ApprovalReviewSource;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('projects:clean-approval-reviews', function (ApprovalReviewSource $source, ApprovalReviews $reviews): int {
    try {
        $source->sweepExpired();
        $reviews->pruneExpiredCache();
    } catch (Throwable) {
        Log::warning('Expired approval review cleanup could not be completed.');
        $this->error('Private approval cleanup could not be completed.');

        return 1;
    }

    return 0;
})->purpose('Remove expired unreferenced private approval uploads');

Schedule::command('projects:clean-approval-reviews')->hourly()->withoutOverlapping();

Artisan::command('assocmap:first-admin', function () {
    if (! $this->input->isInteractive()) {
        $this->fail('Run this command interactively to enter the administrator credentials.');
    }

    $user = new User;
    $user->setTable('assocmap.users');
    $connection = $user->getConnection();

    if ($connection->getDriverName() !== 'pgsql') {
        $this->fail('This command requires PostgreSQL with the active schema set to assocmap.');
    }

    $checkSchema = function () use ($connection): void {
        $schema = $connection->query()->useWritePdo()
            ->selectRaw('current_schema() as schema')->first();

        if ($schema?->schema !== 'assocmap') {
            $this->fail('The active PostgreSQL schema must be assocmap. No account was created.');
        }
    };

    try {
        $checkSchema();

        $input = [
            'email' => Str::lower(trim((string) $this->ask('Email'))),
            'first_name' => trim((string) $this->ask('First name')),
            'last_name' => trim((string) $this->ask('Last name')),
            'password' => $this->secret('Password (at least 12 characters)', false),
            'password_confirmation' => $this->secret('Confirm password', false),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => [
                'required',
                'string',
                Password::min(12),
                'confirmed',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                        $fail('The password must be at most 72 bytes and contain no null bytes.');
                    }
                },
            ],
            'password_confirmation' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return 1;
        }

        $connection->transaction(function () use ($connection, $checkSchema, $input, $user): void {
            $checkSchema();

            // Serialize first-admin command invocations until the transaction ends.
            $connection->query()->selectRaw('pg_advisory_xact_lock(?, ?)', [1634956141, 1])->first();

            if ($user->newQuery()->whereRaw('lower(email) = ?', [$input['email']])->exists()) {
                $this->fail('An account with that email already exists. No account was created.');
            }

            if ($user->newQuery()->where('staff_role', 'system_admin')->exists()) {
                $this->fail('A System Administrator already exists. No account was created.');
            }

            $user->email = $input['email'];
            $user->first_name = $input['first_name'];
            $user->last_name = $input['last_name'];
            $user->password = $input['password'];
            $user->staff_role = 'system_admin';
            $user->is_active = true;
            $user->save();
        });
    } catch (QueryException) {
        $this->fail('The database operation failed. Check the connection and migrations, then retry.');
    }

    $this->info('The first System Administrator was created successfully.');

    return 0;
})->purpose('Interactively create the first AssocMap System Administrator');
