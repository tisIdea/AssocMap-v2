<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['project_units', 'project_production_cycles'] as $table) {
            DB::unprepared(<<<SQL
                ALTER TABLE assocmap.{$table}
                    ADD COLUMN dimension_kind varchar(24),
                    ADD COLUMN length_m numeric(12,3),
                    ADD COLUMN width_m numeric(12,3),
                    ADD COLUMN depth_m numeric(12,3),
                    ADD COLUMN diameter_m numeric(12,3),
                    ADD COLUMN area_m2 numeric(12,3),
                    ADD COLUMN line_count integer,
                    ADD COLUMN line_length_m numeric(12,3),
                    ADD COLUMN total_length_m numeric(12,3),
                    ADD COLUMN dimensions_verified_by uuid REFERENCES assocmap.users(id) ON DELETE RESTRICT,
                    ADD COLUMN dimensions_verified_at timestamptz,
                    ADD CONSTRAINT {$table}_dimensions CHECK (
                        (dimension_kind IS NULL AND num_nonnulls(length_m,width_m,depth_m,diameter_m,area_m2,
                            line_count,line_length_m,total_length_m,dimensions_verified_by,dimensions_verified_at) = 0)
                        OR (dimension_kind IS NOT NULL AND dimensions_verified_by IS NOT NULL AND dimensions_verified_at IS NOT NULL
                            AND least(length_m,width_m,depth_m,diameter_m,area_m2,line_count,line_length_m,total_length_m) > 0
                            AND greatest(length_m,width_m,depth_m,diameter_m,area_m2,line_count,line_length_m,total_length_m) < 'NaN'::numeric
                            AND CASE dimension_kind
                                WHEN 'rectangle' THEN num_nonnulls(length_m,width_m,depth_m) = 3
                                    AND num_nonnulls(diameter_m,area_m2,line_count,line_length_m,total_length_m) = 0
                                WHEN 'circle' THEN num_nonnulls(diameter_m,depth_m) = 2
                                    AND num_nonnulls(length_m,width_m,area_m2,line_count,line_length_m,total_length_m) = 0
                                WHEN 'pond' THEN num_nonnulls(length_m,width_m) = 2
                                    AND num_nonnulls(diameter_m,area_m2,line_count,line_length_m,total_length_m) = 0
                                WHEN 'measured_pond' THEN area_m2 IS NOT NULL
                                    AND num_nonnulls(diameter_m,length_m,width_m,line_count,line_length_m,total_length_m) = 0
                                WHEN 'lines' THEN num_nonnulls(line_count,line_length_m) = 2
                                    AND num_nonnulls(length_m,width_m,depth_m,diameter_m,area_m2,total_length_m) = 0
                                WHEN 'measured_lines' THEN total_length_m IS NOT NULL
                                    AND num_nonnulls(length_m,width_m,depth_m,diameter_m,area_m2,line_count,line_length_m) = 0
                                ELSE false END)
                    );
                CREATE INDEX {$table}_dimensions_verifier ON assocmap.{$table}(dimensions_verified_by)
                    WHERE dimensions_verified_by IS NOT NULL;
                SQL);
        }

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION assocmap.preserve_cycle_dimensions() RETURNS trigger
                LANGUAGE plpgsql SET search_path=pg_catalog AS $$
            BEGIN
                IF (OLD.dimension_kind IS NOT NULL OR OLD.status <> 'growing' OR NEW.status <> 'growing')
                    AND ROW(OLD.dimension_kind, OLD.length_m, OLD.width_m, OLD.depth_m, OLD.diameter_m, OLD.area_m2,
                        OLD.line_count, OLD.line_length_m, OLD.total_length_m, OLD.dimensions_verified_by, OLD.dimensions_verified_at)
                    IS DISTINCT FROM ROW(NEW.dimension_kind, NEW.length_m, NEW.width_m, NEW.depth_m, NEW.diameter_m, NEW.area_m2,
                        NEW.line_count, NEW.line_length_m, NEW.total_length_m, NEW.dimensions_verified_by, NEW.dimensions_verified_at)
                THEN
                    RAISE EXCEPTION 'Preserve historical unit dimensions' USING ERRCODE='23514';
                END IF;
                RETURN NEW;
            END $$;
            REVOKE ALL ON FUNCTION assocmap.preserve_cycle_dimensions() FROM PUBLIC;
            CREATE TRIGGER preserve_cycle_dimensions BEFORE UPDATE ON assocmap.project_production_cycles
                FOR EACH ROW EXECUTE FUNCTION assocmap.preserve_cycle_dimensions();
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve verified measurements with a reviewed forward migration.');
    }
};
