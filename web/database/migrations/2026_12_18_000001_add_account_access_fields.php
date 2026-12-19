<?php

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Membership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', array_column(AccountRole::cases(), 'value'))->default(AccountRole::AssociationMember->value);
            $table->enum('status', array_column(AccountStatus::cases(), 'value'))->default(AccountStatus::Active->value);
            $table->index(['role', 'status']);
        });
        DB::table('users')->where('staff_role', 'system_admin')->update(['role' => AccountRole::Admin->value]);
        DB::table('users')->where('staff_role', 'field_officer')->update(['role' => AccountRole::FieldOfficer->value]);
        DB::table('users')->where('is_active', false)->update(['status' => AccountStatus::Suspended->value]);
        DB::table('users')->where('is_active', false)->whereIn('id', DB::table('membership_activations')
            ->where('pending_approval', true)->select('user_id'))->update(['status' => AccountStatus::Invited->value]);

        Schema::table('memberships', function (Blueprint $table): void {
            $table->enum('position', [Membership::MEMBER, ...Membership::OFFICER_POSITIONS])->default(Membership::MEMBER);
            $table->index(['association_id', 'position']);
        });
        $today = now('Asia/Manila')->toDateString();
        foreach (array_reverse(Membership::OFFICER_POSITIONS) as $position) {
            DB::table('memberships')->whereIn('id', DB::table('officer_terms')->select('membership_id')
                ->where('position', $position)->where('starts_on', '<=', $today)
                ->where(fn ($terms) => $terms->whereNull('ends_on')->orWhere('ends_on', '>', $today)))
                ->update(['position' => $position]);
        }

        Schema::table('field_officer_invitations', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('field_officer_invitations', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn('user_id');
        });
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropIndex(['association_id', 'position']);
            $table->dropColumn('position');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'status']);
            $table->dropColumn(['role', 'status']);
        });
    }
};
