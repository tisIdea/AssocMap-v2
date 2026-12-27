<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Quantity remains the accepted amount for every existing stock and reporting query.
        DB::statement(<<<'SQL'
            ALTER TABLE assocmap.project_input_receipts
                ADD COLUMN excess_quantity numeric(16,3),
                ADD COLUMN excess_status varchar(16),
                ADD COLUMN excess_explanation text,
                DROP CONSTRAINT project_receipts_quantity_check,
                ADD CONSTRAINT project_receipts_quantity_check CHECK (
                    quantity >= 0 AND quantity < 'Infinity'::numeric AND
                    (quantity > 0 OR replaces_receipt_id IS NOT NULL OR excess_status IS NOT DISTINCT FROM 'pending')
                ),
                ADD CONSTRAINT receipt_excess_check CHECK (
                    (excess_status IS NULL AND excess_quantity IS NULL AND excess_explanation IS NULL)
                    OR (excess_status IS NOT NULL AND excess_quantity IS NOT NULL
                        AND excess_quantity > 0 AND excess_quantity < 'Infinity'::numeric
                        AND CASE excess_status
                            WHEN 'direct' THEN quantity >= excess_quantity AND replaces_receipt_id IS NULL
                                AND covered_role IS NOT DISTINCT FROM 'secretary'
                                AND excess_explanation IS NOT NULL AND excess_explanation ~ '[^[:space:]]'
                            WHEN 'verified' THEN quantity >= excess_quantity AND replaces_receipt_id IS NOT NULL AND excess_explanation IS NULL
                            WHEN 'pending' THEN excess_explanation IS NULL
                            ELSE excess_status IN ('returned', 'withdrawn') AND replaces_receipt_id IS NOT NULL AND excess_explanation IS NULL
                        END)
                )
            SQL);
        DB::statement("CREATE INDEX receipt_unresolved_excess ON assocmap.project_input_receipts (input_id) WHERE excess_status IN ('pending', 'returned')");
    }

    public function down(): void
    {
        if (DB::table('project_input_receipts')->whereNotNull('excess_status')->exists()) {
            throw new RuntimeException('Preserve existing excess history.');
        }

        DB::statement(<<<'SQL'
            ALTER TABLE assocmap.project_input_receipts
                DROP CONSTRAINT receipt_excess_check,
                DROP CONSTRAINT project_receipts_quantity_check,
                DROP COLUMN excess_status, DROP COLUMN excess_quantity, DROP COLUMN excess_explanation,
                ADD CONSTRAINT project_receipts_quantity_check CHECK (
                    quantity < 'Infinity'::numeric AND (quantity > 0 OR (quantity = 0 AND replaces_receipt_id IS NOT NULL))
                )
            SQL);
    }
};
