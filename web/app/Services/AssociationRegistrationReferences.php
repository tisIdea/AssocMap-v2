<?php

namespace App\Services;

use App\Models\Association;
use App\Models\AssociationRegistrationReference;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AssociationRegistrationReferences
{
    public function update(User $actor, Association $association, array $data): void
    {
        $this->withAttachment($data['registration_attachment'] ?? null, function (?string $path) use ($actor, $association, $data): void {
            DB::transaction(function () use ($actor, $association, $data, $path): void {
                $admin = User::query()->lockForUpdate()->find($actor->id);
                abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
                $current = Association::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($association->id);
                $this->save($current, $data, $path);
            }, 3);
        });
    }

    public function withAttachment(?UploadedFile $upload, Closure $persist): mixed
    {
        $path = null;

        try {
            if ($upload !== null) {
                $path = 'association-registration-references/'.Str::uuid().'.'.$upload->guessExtension();
                if (! Storage::disk('local')->putFileAs(dirname($path), $upload, basename($path), 'private')) {
                    throw ValidationException::withMessages(['registration_attachment' => 'The supporting file could not be stored. Please try again.']);
                }
            }

            return $persist($path);
        } catch (Throwable $exception) {
            if ($path !== null) {
                $this->deleteUnreferencedFile($path);
            }

            throw $exception;
        }
    }

    public function save(Association $association, array $data, ?string $path): void
    {
        $reference = $association->registrationReference()->firstOrNew();
        $previousPath = $reference->attachment_path;
        $reference->issuing_agency = $data['issuing_agency'];
        $reference->registration_number = trim($data['registration_number']);
        if ($path !== null) {
            $reference->attachment_path = $path;
            $filename = mb_scrub($data['registration_attachment']->getClientOriginalName(), 'UTF-8');
            $reference->attachment_name = mb_substr(str_replace("\0", '', $filename), 0, 255);
        }

        try {
            throw_unless($reference->save(), RuntimeException::class, 'The registration reference could not be saved.');
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['registration_number' => 'This registration number is already recorded for the issuing agency.']);
        }

        if ($path !== null && $previousPath !== null) {
            DB::afterCommit(fn () => $this->deleteUnreferencedFile($previousPath));
        }
    }

    private function deleteUnreferencedFile(string $path): void
    {
        try {
            // A failed commit response may still have left a live reference to the file.
            if (AssociationRegistrationReference::query()->useWritePdo()->where('attachment_path', $path)->exists()
                || Storage::disk('local')->delete($path)) {
                return;
            }
        } catch (Throwable) {
            // Preserve the file when its database state cannot be confirmed.
        }

        Log::error('Association registration attachment cleanup could not be confirmed.', ['storage_key' => $path]);
    }
}
