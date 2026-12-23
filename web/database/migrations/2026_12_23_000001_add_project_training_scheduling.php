<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // The historical default preserves existing rows and legacy actual-only inserts.
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.project_trainings
                ADD COLUMN scheduled_on date,
                ADD COLUMN scheduled_time time without time zone,
                ADD COLUMN description text,
                ADD COLUMN venue text,
                ADD COLUMN status varchar(9) NOT NULL DEFAULT 'Completed',
                ADD COLUMN cancellation_reason text,
                ADD COLUMN cancelled_by uuid,
                ADD COLUMN cancelled_at timestamp with time zone,
                ADD CONSTRAINT project_trainings_cancelled_by_foreign
                    FOREIGN KEY (cancelled_by) REFERENCES assocmap.users (id) ON DELETE RESTRICT,
                ADD CONSTRAINT project_trainings_schedule_shape_check CHECK (
                    (status = 'Completed' AND held_on IS NOT NULL AND scheduled_on IS NULL
                        AND scheduled_time IS NULL AND description IS NULL AND venue IS NULL)
                    OR (status IN ('Scheduled', 'Cancelled') AND held_on IS NULL
                        AND scheduled_on IS NOT NULL
                        AND scheduled_on BETWEEN DATE '0001-01-01' AND DATE '9999-12-31'
                        AND scheduled_time IS NOT NULL AND scheduled_time < TIME '24:00'
                        AND EXTRACT(SECOND FROM scheduled_time) = 0
                        AND covered_role IS NULL AND fallback_reason IS NULL
                        AND title ~ '[^[:space:]]'
                        AND description IS NOT NULL AND description ~ '[^[:space:]]'
                        AND venue IS NOT NULL AND venue ~ '[^[:space:]]')
                ),
                ADD CONSTRAINT project_trainings_cancellation_shape_check CHECK (
                    (status <> 'Cancelled' AND cancellation_reason IS NULL
                        AND cancelled_by IS NULL AND cancelled_at IS NULL)
                    OR (status = 'Cancelled' AND cancellation_reason IS NOT NULL
                        AND cancellation_reason ~ '[^[:space:]]'
                        AND cancellation_reason !~ '^[[:space:]]|[[:space:]]$'
                        AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL
                        AND isfinite(cancelled_at)
                        AND (cancelled_at AT TIME ZONE 'Asia/Manila')::date < scheduled_on)
                ),
                ALTER COLUMN held_on DROP NOT NULL;

            CREATE INDEX project_trainings_association_scheduled_idx
                ON assocmap.project_trainings (association_id, scheduled_on) WHERE scheduled_on IS NOT NULL;
            CREATE INDEX project_trainings_association_held_idx
                ON assocmap.project_trainings (association_id, held_on) WHERE held_on IS NOT NULL;
            CREATE INDEX project_trainings_cancelled_by_idx
                ON assocmap.project_trainings (cancelled_by) WHERE cancelled_by IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            // Exclude concurrent inserts and cancellations between the guard and the ALTER.
            DB::statement('LOCK TABLE assocmap.project_trainings IN ACCESS EXCLUSIVE MODE');
            if (DB::table('assocmap.project_trainings')->whereIn('status', ['Scheduled', 'Cancelled'])->exists()) {
                throw new RuntimeException('Rollback refused while scheduled or cancelled training records exist.');
            }

            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_trainings ALTER COLUMN held_on SET NOT NULL;
                DROP INDEX assocmap.project_trainings_association_held_idx;

                ALTER TABLE assocmap.project_trainings
                    DROP CONSTRAINT project_trainings_cancellation_shape_check,
                    DROP CONSTRAINT project_trainings_schedule_shape_check,
                    DROP CONSTRAINT project_trainings_cancelled_by_foreign,
                    DROP COLUMN scheduled_on,
                    DROP COLUMN scheduled_time,
                    DROP COLUMN description,
                    DROP COLUMN venue,
                    DROP COLUMN status,
                    DROP COLUMN cancellation_reason,
                    DROP COLUMN cancelled_by,
                    DROP COLUMN cancelled_at;
                SQL);
        });
    }
};
