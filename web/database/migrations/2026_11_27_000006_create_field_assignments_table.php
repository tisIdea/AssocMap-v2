<?php

// Creates the field assignments table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->index()->constrained('associations')->restrictOnDelete();
            $table->foreignUuid('field_officer_id')->index()->constrained('users')->restrictOnDelete();
            $table->smallInteger('capacity_slot');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
        });

        // SQLite can exercise the ordinary schema, but not PostgreSQL's rules.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Adapted from the revised AssocMap baseline: fixed SQL, no input interpolation.
        $this->setUpBtreeGist();
        $this->addAssignmentConstraints();
        $this->createOfficerEligibilityProtection();
        $this->createCoverageTriggers();
        $this->createOfficerDeactivationProtection();
        $this->enableRowLevelSecurity();
    }

    private function setUpBtreeGist(): void
    {
        DB::unprepared(<<<'SQL'
            -- PostgreSQL 14+ is required for the baseline's multirange coverage check.
            DO $extension$
            BEGIN
                IF current_setting('server_version_num')::integer < 140000 THEN
                    RAISE EXCEPTION 'Dated field assignments require PostgreSQL 14 or newer';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_extension WHERE extname = 'btree_gist') THEN
                    CREATE SCHEMA IF NOT EXISTS extensions;
                    CREATE EXTENSION btree_gist WITH SCHEMA extensions;
                END IF;
            END;
            $extension$;
            SQL);
    }

    private function addAssignmentConstraints(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.field_assignments
                ADD CONSTRAINT field_assignments_capacity_slot_check CHECK (capacity_slot BETWEEN 1 AND 4),
                ADD CONSTRAINT field_assignments_dates_check CHECK (ends_on IS NULL OR ends_on > starts_on);

            -- Laravel exposes only assocmap. Resolve extension operator classes locally
            -- while building the indexes; never relocate a shared extension.
            DO $exclusions$
            DECLARE
                original_search_path text := current_setting('search_path');
                extension_schema name;
            BEGIN
                SELECT n.nspname INTO extension_schema
                FROM pg_catalog.pg_extension e
                JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace
                WHERE e.extname = 'btree_gist';

                CASE extension_schema
                    WHEN 'extensions' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap, extensions', true);
                    WHEN 'public' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap, public', true);
                    WHEN 'assocmap' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap', true);
                    ELSE
                        RAISE EXCEPTION 'btree_gist schema % is unsupported; review the migration before proceeding', extension_schema;
                END CASE;

                ALTER TABLE assocmap.field_assignments
                    ADD CONSTRAINT association_one_officer EXCLUDE USING gist
                        (association_id WITH =, daterange(starts_on, ends_on, '[)') WITH &&)
                        DEFERRABLE INITIALLY IMMEDIATE,
                    ADD CONSTRAINT officer_four_slots EXCLUDE USING gist
                        (field_officer_id WITH =, capacity_slot WITH =, daterange(starts_on, ends_on, '[)') WITH &&)
                        DEFERRABLE INITIALLY IMMEDIATE;

                PERFORM set_config('search_path', original_search_path, true);
            END;
            $exclusions$;
            SQL);
    }

    private function createOfficerEligibilityProtection(): void
    {
        DB::unprepared(<<<'SQL'
            -- Occupancy begins on coverage_from. An archive date is exclusive (Manila).
            -- Archiving and ending coverage are one transaction. A transfer on day D
            -- ends the old row on D and begins its replacement on D.
            CREATE FUNCTION assocmap.lock_assignment_parents() RETURNS trigger
            LANGUAGE plpgsql SET search_path = assocmap, pg_catalog AS $function$
            DECLARE
                owner_id uuid;
                eligible boolean;
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.association_id <> OLD.association_id THEN
                    RAISE EXCEPTION 'Assignment association is immutable' USING ERRCODE = '23514';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    owner_id := OLD.association_id;
                ELSE
                    owner_id := NEW.association_id;
                    IF NEW.ends_on IS NULL OR NEW.ends_on > (now() AT TIME ZONE 'Asia/Manila')::date THEN
                        SELECT is_active AND staff_role IS NOT DISTINCT FROM 'field_officer'
                          INTO eligible FROM users WHERE id = NEW.field_officer_id FOR SHARE;
                        IF eligible IS DISTINCT FROM true THEN
                            RAISE EXCEPTION 'Current or future coverage requires an active field officer' USING ERRCODE = '23514';
                        END IF;
                    END IF;
                END IF;
                -- Write-lock the parent even at snapshot isolation, serializing its timeline.
                UPDATE associations SET coverage_from = coverage_from WHERE id = owner_id;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $function$;
            CREATE TRIGGER serialize_assignment_changes BEFORE INSERT OR UPDATE OR DELETE ON assocmap.field_assignments
            FOR EACH ROW EXECUTE FUNCTION assocmap.lock_assignment_parents();
            SQL);
    }

    private function createCoverageTriggers(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION assocmap.check_association_coverage() RETURNS trigger
            LANGUAGE plpgsql SET search_path = assocmap, pg_catalog AS $function$
            DECLARE
                owner_id uuid;
                coverage_start date;
                coverage_end date;
                period_union datemultirange;
            BEGIN
                IF TG_TABLE_NAME = 'associations' THEN owner_id := NEW.id;
                ELSIF TG_OP = 'DELETE' THEN owner_id := OLD.association_id;
                ELSE owner_id := NEW.association_id;
                END IF;
                SELECT coverage_from, (archived_at AT TIME ZONE 'Asia/Manila')::date
                  INTO coverage_start, coverage_end FROM associations WHERE id = owner_id;
                IF NOT FOUND THEN RETURN NULL; END IF;
                IF coverage_start > (now() AT TIME ZONE 'Asia/Manila')::date
                   OR (coverage_end IS NOT NULL AND coverage_end < coverage_start) THEN
                    RAISE EXCEPTION 'Invalid association coverage dates' USING ERRCODE = '23514';
                END IF;
                SELECT coalesce(range_agg(daterange(starts_on, ends_on, '[)')), '{}'::datemultirange)
                  INTO period_union FROM field_assignments WHERE association_id = owner_id;
                IF period_union <> datemultirange(daterange(coverage_start, coverage_end, '[)')) THEN
                    RAISE EXCEPTION 'Association % needs uninterrupted officer coverage during its active period', owner_id
                        USING ERRCODE = '23514';
                END IF;
                RETURN NULL;
            END;
            $function$;
            CREATE CONSTRAINT TRIGGER check_new_association AFTER INSERT ON assocmap.associations
            DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION assocmap.check_association_coverage();
            CREATE CONSTRAINT TRIGGER check_association_dates AFTER UPDATE ON assocmap.associations
            DEFERRABLE INITIALLY DEFERRED FOR EACH ROW
            WHEN (OLD.coverage_from IS DISTINCT FROM NEW.coverage_from OR OLD.archived_at IS DISTINCT FROM NEW.archived_at)
            EXECUTE FUNCTION assocmap.check_association_coverage();
            CREATE CONSTRAINT TRIGGER check_assignment_dates AFTER INSERT OR UPDATE OR DELETE ON assocmap.field_assignments
            DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION assocmap.check_association_coverage();
            SQL);
    }

    private function createOfficerDeactivationProtection(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION assocmap.check_officer_departure() RETURNS trigger
            LANGUAGE plpgsql SET search_path = assocmap, pg_catalog AS $function$
            BEGIN
                IF EXISTS (SELECT 1 FROM field_assignments WHERE field_officer_id = OLD.id
                           AND (ends_on IS NULL OR ends_on > (now() AT TIME ZONE 'Asia/Manila')::date)) THEN
                    RAISE EXCEPTION 'Transfer current and future assignments before deactivation or role change'
                        USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $function$;
            CREATE TRIGGER protect_assigned_officer BEFORE UPDATE OF staff_role, is_active ON assocmap.users
            FOR EACH ROW WHEN (OLD.is_active AND OLD.staff_role = 'field_officer'
                               AND (NOT NEW.is_active OR NEW.staff_role IS DISTINCT FROM 'field_officer'))
            EXECUTE FUNCTION assocmap.check_officer_departure();
            SQL);
    }

    private function enableRowLevelSecurity(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.field_assignments ENABLE ROW LEVEL SECURITY;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS protect_assigned_officer ON assocmap.users;
                DROP TRIGGER IF EXISTS check_new_association ON assocmap.associations;
                DROP TRIGGER IF EXISTS check_association_dates ON assocmap.associations;
                SQL);
        }

        Schema::dropIfExists('field_assignments');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP FUNCTION IF EXISTS assocmap.check_officer_departure();
                DROP FUNCTION IF EXISTS assocmap.check_association_coverage();
                DROP FUNCTION IF EXISTS assocmap.lock_assignment_parents();
                SQL);
        }
    }
};
