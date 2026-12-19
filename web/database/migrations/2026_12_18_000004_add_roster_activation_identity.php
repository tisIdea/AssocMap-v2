<?php

use App\Support\RosterIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->string('identity_key', 64)->nullable();
            $table->json('canonical_identity')->nullable();
            $table->index(['association_id', 'identity_key', 'birth_date'], 'memberships_activation_lookup');
        });
        Schema::table('membership_activations', function (Blueprint $table): void {
            $table->timestampTz('delivery_failed_at')->nullable();
            $table->string('roster_email_before_approval')->nullable();
            $table->string('roster_identity_at_verification', 64)->nullable();
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestampTz('activation_rejected_at')->nullable());

        DB::table('memberships')->select('id', 'first_name', 'middle_name', 'last_name', 'suffix')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('memberships')->where('id', $row->id)->update(RosterIdentity::columns((array) $row));
                }
            });

        $duplicates = DB::table('memberships')->selectRaw('1')->whereNull('ended_on')->whereNotNull('birth_date')
            ->groupBy('association_id', 'identity_key', 'birth_date')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Resolve duplicate open roster identities before applying the activation migration.');
        }

        DB::statement('CREATE UNIQUE INDEX memberships_open_activation_identity_unique
            ON memberships (association_id, identity_key, birth_date) WHERE ended_on IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX memberships_open_activation_identity_unique');
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropIndex('memberships_activation_lookup');
            $table->dropColumn(['identity_key', 'canonical_identity']);
        });
        Schema::table('membership_activations', fn (Blueprint $table) => $table->dropColumn(['delivery_failed_at', 'roster_email_before_approval', 'roster_identity_at_verification']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('activation_rejected_at'));
    }
};
