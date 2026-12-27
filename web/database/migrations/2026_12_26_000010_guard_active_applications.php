<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.membership_applications DROP CONSTRAINT membership_applications_association_id_contact_email_unique;
            CREATE UNIQUE INDEX active_application_email ON assocmap.membership_applications(association_id,lower(contact_email))
                WHERE status IN ('submitted','returned','verified');
            CREATE UNIQUE INDEX active_application_person ON assocmap.membership_applications
                (association_id,birth_date,lower(btrim(first_name)),lower(btrim(coalesce(middle_name,''))),lower(btrim(last_name)),lower(btrim(coalesce(suffix,''))))
                WHERE status IN ('submitted','returned','verified');
            CREATE FUNCTION assocmap.guard_application_archive() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog AS $$
            BEGIN
                IF NEW.archived_at IS NOT NULL AND OLD.archived_at IS NULL AND EXISTS (
                    SELECT FROM assocmap.membership_applications WHERE association_id=NEW.id AND status IN ('submitted','returned','verified')
                ) THEN
                    RAISE EXCEPTION 'Resolve membership applications before archival' USING ERRCODE='23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER protect_open_applications BEFORE UPDATE OF archived_at ON assocmap.associations
                FOR EACH ROW EXECUTE FUNCTION assocmap.guard_application_archive();
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only. Preserve lifecycle history.');
    }
};
