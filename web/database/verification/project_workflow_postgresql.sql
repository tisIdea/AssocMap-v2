-- Run with psql -X -v ON_ERROR_STOP=1 on the disposable PostgreSQL database.
BEGIN;
SET LOCAL search_path = assocmap, pg_catalog;

DO $guard$
BEGIN
    IF current_database() <> 'assocmap_phase1_test'
        OR inet_server_addr() IS DISTINCT FROM inet '127.0.0.1'
        OR inet_server_port() IS DISTINCT FROM 55433 THEN
        RAISE EXCEPTION 'This script requires assocmap_phase1_test on 127.0.0.1:55433';
    END IF;

    IF to_regclass('assocmap.project_audit_logs') IS NULL THEN
        RAISE EXCEPTION 'Apply the project migrations before running verification';
    END IF;
END;
$guard$;

CREATE TEMP TABLE verification_fixture AS
SELECT
    gen_random_uuid() AS actor_id,
    gen_random_uuid() AS association_id,
    gen_random_uuid() AS document_id,
    gen_random_uuid() AS project_id,
    gen_random_uuid() AS site_id,
    gen_random_uuid() AS unit_id,
    gen_random_uuid() AS other_unit_id,
    gen_random_uuid() AS growing_cycle_id,
    gen_random_uuid() AS loss_cycle_id,
    gen_random_uuid() AS harvest_cycle_id,
    gen_random_uuid() AS issue_id,
    gen_random_uuid() AS other_issue_id,
    gen_random_uuid() AS input_id,
    gen_random_uuid() AS receipt_id,
    gen_random_uuid() AS final_id,
    -pg_backend_pid()::bigint AS lookup_id;

-- Explicit lookup IDs avoid advancing persistent sequences.
INSERT INTO regions (id, psgc_code, name)
SELECT lookup_id, lpad((-lookup_id)::text, 10, '9'), 'SQL verification region' FROM verification_fixture;

INSERT INTO provinces (id, region_id, psgc_code, name)
SELECT lookup_id, lookup_id, lpad((-lookup_id)::text, 10, '9'), 'SQL verification province' FROM verification_fixture;

INSERT INTO municipalities (id, province_id, psgc_code, name)
SELECT lookup_id, lookup_id, lpad((-lookup_id)::text, 10, '9'), 'SQL verification municipality' FROM verification_fixture;

INSERT INTO barangays (id, municipality_id, psgc_code, name)
SELECT lookup_id, lookup_id, lpad((-lookup_id)::text, 10, '9'), 'SQL verification barangay' FROM verification_fixture;

INSERT INTO commodities (id, name)
SELECT lookup_id, 'SQL verification ' || project_id::text FROM verification_fixture;

INSERT INTO users (id, first_name, last_name, email, password, staff_role, role)
SELECT actor_id, 'Synthetic', 'Verifier', actor_id::text || '@example.invalid',
       'unused synthetic fixture', 'field_officer', 'field_officer'
FROM verification_fixture;

INSERT INTO associations (id, name, barangay_id, created_by, coverage_from)
SELECT association_id, 'SQL verification association', lookup_id, actor_id, DATE '2026-01-01'
FROM verification_fixture;

INSERT INTO field_assignments (id, association_id, field_officer_id, capacity_slot, starts_on)
SELECT gen_random_uuid(), association_id, actor_id, 1, DATE '2026-01-01' FROM verification_fixture;

INSERT INTO project_approval_documents (id, storage_key, sha256, original_filename, size_bytes, uploaded_by)
SELECT document_id, 'verification/' || document_id::text,
       encode(sha256(convert_to(document_id::text, 'UTF8')), 'hex'), 'synthetic.pdf', 100, actor_id
FROM verification_fixture;

INSERT INTO projects (id, project_code, project_name, association_id, commodity_id,
                      production_system, implementation_status, approval_document_id, created_by)
SELECT project_id, 'VERIFY-' || project_id::text, 'SQL verification project', association_id, lookup_id,
       'Fish Cage', 'Ongoing', document_id, actor_id
FROM verification_fixture;

-- Raise on a no-op, unexpected acceptance, or rejection by an unrelated constraint.
CREATE FUNCTION pg_temp.verify_write(
    check_name text,
    statement text,
    expected_state text DEFAULT NULL,
    expected_constraint text DEFAULT NULL,
    expected_message text DEFAULT NULL
) RETURNS void LANGUAGE plpgsql AS $verify$
DECLARE
    affected_rows bigint;
    actual_constraint text;
    actual_message text;
BEGIN
    BEGIN
        EXECUTE statement;
        GET DIAGNOSTICS affected_rows = ROW_COUNT;
    EXCEPTION WHEN OTHERS THEN
        GET STACKED DIAGNOSTICS actual_constraint = CONSTRAINT_NAME, actual_message = MESSAGE_TEXT;
        IF expected_state IS DISTINCT FROM SQLSTATE
            OR (expected_constraint IS NOT NULL AND expected_constraint IS DISTINCT FROM actual_constraint)
            OR (expected_message IS NOT NULL AND expected_message IS DISTINCT FROM actual_message) THEN
            RAISE;
        END IF;
        RAISE NOTICE 'PASS [%] rejected (%)', check_name, coalesce(expected_constraint, actual_message);
        RETURN;
    END;

    IF expected_state IS NOT NULL THEN
        RAISE EXCEPTION 'FAIL [%]: expected SQLSTATE %, but statement succeeded', check_name, expected_state;
    END IF;
    IF affected_rows <> 1 THEN
        RAISE EXCEPTION 'FAIL [%]: expected one affected row, got %', check_name, affected_rows;
    END IF;
    RAISE NOTICE 'PASS [%] accepted', check_name;
END;
$verify$;

SAVEPOINT site_outside_cebu;
SELECT pg_temp.verify_write('site_outside_cebu', $sql$
    INSERT INTO project_sites (id, project_id, barangay_id, name, longitude, latitude)
    SELECT gen_random_uuid(), project_id, lookup_id, 'SQL verification site', 125, 10.31
    FROM verification_fixture
$sql$, '23514', 'project_sites_cebu_bounds');
RELEASE SAVEPOINT site_outside_cebu;

SAVEPOINT site_inside_cebu;
SELECT pg_temp.verify_write('site_inside_cebu', $sql$
    INSERT INTO project_sites (id, project_id, barangay_id, name, longitude, latitude)
    SELECT site_id, project_id, lookup_id, 'SQL verification site', 123.9, 10.31
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT site_inside_cebu;

INSERT INTO project_units (id, project_id, site_id, label, unit_type)
SELECT unit_id, project_id, site_id, 'Unit A', 'cage' FROM verification_fixture
UNION ALL
SELECT other_unit_id, project_id, site_id, 'Unit B', 'cage' FROM verification_fixture;

INSERT INTO project_production_cycles (id, project_id, unit_id, commodity_id, production_system,
                                       funding_source, cycle_number, status, started_on, stocked_count, recorded_by)
SELECT cycle.id, project_id, unit_id, lookup_id, 'Fish Cage', 'saad',
       cycle.number, cycle.status, DATE '2026-01-01', 100, actor_id
FROM verification_fixture
CROSS JOIN LATERAL (
    VALUES (growing_cycle_id, 1, 'growing'), (loss_cycle_id, 2, 'completed'),
           (harvest_cycle_id, 3, 'completed')
) AS cycle(id, number, status);

SELECT to_regclass('assocmap.project_issues_one_unresolved_loss') IS NOT NULL AS loss_review_ready \gset
\if :loss_review_ready
INSERT INTO project_issues (id, project_id, cycle_id, category, title, incident_on, description, recorded_by, loss_state)
SELECT issue.id, project_id, issue.cycle_id, 'production_loss', 'Synthetic loss', DATE '2026-02-01',
       'Synthetic remaining loss', actor_id, 'pending'
FROM verification_fixture
CROSS JOIN LATERAL (VALUES (issue_id, loss_cycle_id), (other_issue_id, growing_cycle_id)) AS issue(id, cycle_id);

SELECT pg_temp.verify_write('duplicate_unresolved_loss', $sql$
    INSERT INTO project_issues (id, project_id, cycle_id, category, title, incident_on, description, recorded_by, loss_state)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, 'production_loss', 'Duplicate', DATE '2026-02-01',
           'Synthetic remaining loss', actor_id, 'pending' FROM verification_fixture
$sql$, '23505', 'project_issues_one_unresolved_loss');

UPDATE project_issues i SET loss_state = 'confirmed', status = 'resolved', resolved_by = f.actor_id,
    resolved_on = DATE '2026-02-02', resolved_at = now(), resolution = 'Confirmed by inspection'
FROM verification_fixture f WHERE i.id = f.issue_id;
\else
INSERT INTO project_issues (id, project_id, cycle_id, category, title, incident_on, description, recorded_by)
SELECT issue.id, project_id, issue.cycle_id, 'production_loss', 'Synthetic loss', DATE '2026-02-01',
       'Synthetic zero-yield incident', actor_id
FROM verification_fixture
CROSS JOIN LATERAL (VALUES (issue_id, loss_cycle_id), (other_issue_id, growing_cycle_id)) AS issue(id, cycle_id);
\endif

SAVEPOINT lost_without_issue;
SELECT pg_temp.verify_write('lost_without_issue', $sql$
    UPDATE project_production_cycles AS cycle
    SET status = 'lost', loss_issue_id = NULL
    FROM verification_fixture AS fixture
    WHERE cycle.id = fixture.loss_cycle_id
$sql$, '23514', 'project_cycle_loss_check');
RELEASE SAVEPOINT lost_without_issue;

SAVEPOINT lost_with_other_cycle_issue;
SELECT pg_temp.verify_write('lost_with_other_cycle_issue', $sql$
    UPDATE project_production_cycles AS cycle
    SET status = 'lost', loss_issue_id = fixture.other_issue_id
    FROM verification_fixture AS fixture
    WHERE cycle.id = fixture.loss_cycle_id
$sql$, '23503', 'project_cycle_loss_issue_fk');
RELEASE SAVEPOINT lost_with_other_cycle_issue;

SAVEPOINT lost_with_same_cycle_issue;
SELECT pg_temp.verify_write('lost_with_same_cycle_issue', $sql$
    UPDATE project_production_cycles AS cycle
    SET status = 'lost', loss_issue_id = fixture.issue_id
    FROM verification_fixture AS fixture
    WHERE cycle.id = fixture.loss_cycle_id
$sql$);
RELEASE SAVEPOINT lost_with_same_cycle_issue;

SAVEPOINT lost_cycle_positive_yield;
SELECT pg_temp.verify_write('lost_cycle_positive_yield', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, loss_cycle_id, DATE '2026-02-02', 5, 'final', NULL, actor_id
    FROM verification_fixture
$sql$, '23503', 'project_harvest_cycle_yield_fk');
RELEASE SAVEPOINT lost_cycle_positive_yield;

\if :loss_review_ready
SELECT pg_temp.verify_write('manual_zero_final_blocked', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, loss_cycle_id, DATE '2026-02-02', 0, 'final', issue_id, actor_id
    FROM verification_fixture
$sql$, '23514', 'project_new_harvest_positive');

SAVEPOINT remaining_loss;
SELECT pg_temp.verify_write('partial_during_review', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-01', 300, 'partial', actor_id FROM verification_fixture
$sql$);
SELECT pg_temp.verify_write('mixed_cannot_become_lost', $sql$
    UPDATE project_production_cycles c SET status = 'lost', loss_issue_id = f.other_issue_id
    FROM verification_fixture f WHERE c.id = f.growing_cycle_id
$sql$, '23503', 'project_harvest_cycle_yield_fk');
SELECT pg_temp.verify_write('confirm_remaining_loss', $sql$
    UPDATE project_issues i SET loss_state = 'confirmed', status = 'resolved', resolved_by = f.actor_id,
        resolved_on = DATE '2026-02-02', resolved_at = now(), resolution = 'Inspected after harvest'
    FROM verification_fixture f WHERE i.id = f.other_issue_id
$sql$);
SELECT pg_temp.verify_write('mixed_completion', $sql$
    UPDATE project_production_cycles c SET status = 'completed', loss_issue_id = f.other_issue_id, loss_closed_on = DATE '2026-02-02'
    FROM verification_fixture f WHERE c.id = f.growing_cycle_id
$sql$);
ROLLBACK TO SAVEPOINT remaining_loss;
RELEASE SAVEPOINT remaining_loss;
\else
SAVEPOINT lost_cycle_zero_yield;
SELECT pg_temp.verify_write('lost_cycle_zero_yield', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, loss_cycle_id, DATE '2026-02-02', 0, 'final', issue_id, actor_id
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT lost_cycle_zero_yield;

SELECT to_regclass('assocmap.project_cycles_accepts_zero_final_unique') IS NOT NULL AS mixed_yield_ready \gset
\if :mixed_yield_ready
SAVEPOINT mixed_yield_checks;
SELECT pg_temp.verify_write('mixed_prepare', $sql$
    UPDATE project_production_cycles SET status = 'completed' WHERE id = (SELECT growing_cycle_id FROM verification_fixture)
$sql$);

SELECT pg_temp.verify_write('mixed_partial', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-01', 12, 'partial', NULL, actor_id FROM verification_fixture
$sql$);

SELECT pg_temp.verify_write('zero_partial', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-02', 0, 'partial', other_issue_id, actor_id FROM verification_fixture
$sql$, '23514', 'project_harvest_quantity_check');

SELECT pg_temp.verify_write('zero_final_without_issue', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-02', 0, 'final', NULL, actor_id FROM verification_fixture
$sql$, '23514', 'project_harvest_quantity_check');

SELECT pg_temp.verify_write('zero_final_with_unrelated_issue', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-02', 0, 'final', issue_id, actor_id FROM verification_fixture
$sql$, '23503', 'project_harvest_loss_issue_fk');

SELECT pg_temp.verify_write('mixed_final', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-02', 0, 'final', other_issue_id, actor_id FROM verification_fixture
$sql$);

SELECT pg_temp.verify_write('mixed_duplicate_final', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, DATE '2026-02-03', 0, 'final', other_issue_id, actor_id FROM verification_fixture
$sql$, '23505', 'project_harvests_one_final');

SELECT pg_temp.verify_write('mixed_cannot_become_lost', $sql$
    UPDATE project_production_cycles c SET status = 'lost', loss_issue_id = f.other_issue_id FROM verification_fixture f WHERE c.id = f.growing_cycle_id
$sql$, '23503', 'project_harvest_cycle_yield_fk');

SELECT pg_temp.verify_write('mixed_cannot_reopen', $sql$
    UPDATE project_production_cycles SET status = 'growing' WHERE id = (SELECT growing_cycle_id FROM verification_fixture)
$sql$, '23503', 'project_harvest_cycle_zero_final_fk');
ROLLBACK TO SAVEPOINT mixed_yield_checks;
RELEASE SAVEPOINT mixed_yield_checks;
\else
\echo 'SKIP mixed-yield checks pending forward migration'
\endif
\endif

SAVEPOINT second_growing_on_same_unit;
SELECT pg_temp.verify_write('second_growing_on_same_unit', $sql$
    INSERT INTO project_production_cycles (id, project_id, unit_id, commodity_id, production_system,
                                           funding_source, cycle_number, started_on, stocked_count, recorded_by)
    SELECT gen_random_uuid(), project_id, unit_id, lookup_id, 'Fish Cage', 'saad',
           4, DATE '2026-02-01', 100, actor_id
    FROM verification_fixture
$sql$, '23505', 'project_cycles_one_growing_unit');
RELEASE SAVEPOINT second_growing_on_same_unit;

SAVEPOINT growing_on_different_unit;
SELECT pg_temp.verify_write('growing_on_different_unit', $sql$
    INSERT INTO project_production_cycles (id, project_id, unit_id, commodity_id, production_system,
                                           funding_source, cycle_number, started_on, stocked_count, recorded_by)
    SELECT gen_random_uuid(), project_id, other_unit_id, lookup_id, 'Fish Cage', 'saad',
           1, DATE '2026-02-01', 100, actor_id
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT growing_on_different_unit;

SAVEPOINT first_unvoided_final;
SELECT pg_temp.verify_write('first_unvoided_final', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT final_id, project_id, harvest_cycle_id, DATE '2026-02-02', 12, 'final', NULL, actor_id
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT first_unvoided_final;

SAVEPOINT second_unvoided_final;
SELECT pg_temp.verify_write('second_unvoided_final', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, harvest_cycle_id, DATE '2026-02-02', 13, 'final', NULL, actor_id
    FROM verification_fixture
$sql$, '23505', 'project_harvests_one_final');
RELEASE SAVEPOINT second_unvoided_final;

SAVEPOINT void_without_reason;
SELECT pg_temp.verify_write('void_without_reason', $sql$
    UPDATE project_harvests AS harvest
    SET voided_at = now(), voided_by = fixture.actor_id, void_reason = NULL
    FROM verification_fixture AS fixture
    WHERE harvest.id = fixture.final_id
$sql$, '23514', 'project_harvests_void_check');
RELEASE SAVEPOINT void_without_reason;

SAVEPOINT void_with_reason;
SELECT pg_temp.verify_write('void_with_reason', $sql$
    UPDATE project_harvests AS harvest
    SET voided_at = now(), voided_by = fixture.actor_id, void_reason = 'Synthetic correction'
    FROM verification_fixture AS fixture
    WHERE harvest.id = fixture.final_id
$sql$);
RELEASE SAVEPOINT void_with_reason;

SAVEPOINT final_after_void;
SELECT pg_temp.verify_write('final_after_void', $sql$
    INSERT INTO project_harvests (id, project_id, cycle_id, harvest_date, quantity, kind, loss_issue_id, recorded_by)
    SELECT gen_random_uuid(), project_id, harvest_cycle_id, DATE '2026-02-02', 13, 'final', NULL, actor_id
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT final_after_void;

SAVEPOINT first_approval_allocation;
SELECT pg_temp.verify_write('first_approval_allocation', $sql$
    INSERT INTO project_inputs (id, project_id, approval_document_id, funding_source, program_year,
                                source_allocation, allocation_fingerprint, item, unit, category,
                                approved_quantity, recorded_by, recorded_on)
    SELECT input_id, project_id, document_id, 'saad', 2026, 'line-a',
           encode(sha256(convert_to(gen_random_uuid()::text, 'UTF8')), 'hex'),
           'Synthetic fingerlings', 'pieces', 'stocking_material', 500, actor_id, DATE '2026-01-01'
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT first_approval_allocation;

SAVEPOINT duplicate_approval_allocation;
SELECT pg_temp.verify_write('duplicate_approval_allocation', $sql$
    INSERT INTO project_inputs (id, project_id, approval_document_id, funding_source, program_year,
                                source_allocation, allocation_fingerprint, item, unit, category,
                                approved_quantity, recorded_by, recorded_on)
    SELECT gen_random_uuid(), project_id, document_id, 'saad', 2026, 'line-a',
           encode(sha256(convert_to(gen_random_uuid()::text, 'UTF8')), 'hex'),
           'Synthetic fingerlings', 'pieces', 'stocking_material', 500, actor_id, DATE '2026-01-01'
    FROM verification_fixture
$sql$, '23505', 'project_input_allocation_unique');
RELEASE SAVEPOINT duplicate_approval_allocation;

SAVEPOINT distinct_allocation_same_document;
SELECT pg_temp.verify_write('distinct_allocation_same_document', $sql$
    INSERT INTO project_inputs (id, project_id, approval_document_id, funding_source, program_year,
                                source_allocation, allocation_fingerprint, item, unit, category,
                                approved_quantity, recorded_by, recorded_on)
    SELECT gen_random_uuid(), project_id, document_id, 'saad', 2026, 'line-b',
           encode(sha256(convert_to(gen_random_uuid()::text, 'UTF8')), 'hex'),
           'Synthetic fingerlings', 'pieces', 'stocking_material', 500, actor_id, DATE '2026-01-01'
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT distinct_allocation_same_document;

SAVEPOINT fallback_without_reason;
SELECT pg_temp.verify_write('fallback_without_reason', $sql$
    INSERT INTO project_input_receipts (id, input_id, received_on, quantity, receiver_name,
                                       recorded_by, covered_role, fallback_reason)
    SELECT receipt_id, input_id, DATE '2026-01-02', 100, 'Synthetic receiver', actor_id, 'secretary', NULL
    FROM verification_fixture
$sql$, '23514', 'project_input_receipts_fallback_check');
RELEASE SAVEPOINT fallback_without_reason;

SAVEPOINT fallback_with_reason;
SELECT pg_temp.verify_write('fallback_with_reason', $sql$
    INSERT INTO project_input_receipts (id, input_id, received_on, quantity, receiver_name,
                                       recorded_by, covered_role, fallback_reason)
    SELECT receipt_id, input_id, DATE '2026-01-02', 100, 'Synthetic receiver', actor_id, 'secretary', 'Synthetic secretary absence'
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT fallback_with_reason;

SELECT pg_temp.verify_write('stocking_fixture', $sql$
    INSERT INTO project_stockings (id, project_id, cycle_id, input_id, stocked_on, stocked_count, quantity_used, recorded_by)
    SELECT gen_random_uuid(), project_id, growing_cycle_id, input_id, DATE '2026-01-03', 50, 50, actor_id
    FROM verification_fixture
$sql$);

SELECT pg_temp.verify_write('stocking_missing_actor', $sql$
    UPDATE project_stockings SET voided_at = now(), void_reason = 'Synthetic mistake'
    WHERE cycle_id = (SELECT growing_cycle_id FROM verification_fixture)
$sql$, '23514', 'project_stockings_void_check');

SELECT pg_temp.verify_write('stocking_blank_reason', $sql$
    UPDATE project_stockings SET voided_at = now(), voided_by = fixture.actor_id, void_reason = ' '
    FROM verification_fixture fixture WHERE cycle_id = fixture.growing_cycle_id
$sql$, '23514', 'project_stockings_void_check');

SELECT pg_temp.verify_write('stocking_complete_void', $sql$
    UPDATE project_stockings SET voided_at = now(), voided_by = fixture.actor_id, void_reason = 'Synthetic mistake'
    FROM verification_fixture fixture WHERE cycle_id = fixture.growing_cycle_id
$sql$);

SELECT pg_temp.verify_write('receipt_blank_correction_reason', $sql$
    INSERT INTO project_input_receipts (id, input_id, received_on, quantity, receiver_name, recorded_by, replaces_receipt_id, correction_reason)
    SELECT gen_random_uuid(), input_id, DATE '2026-01-02', 90, 'Synthetic receiver', actor_id, receipt_id, ' '
    FROM verification_fixture
$sql$, '23514', 'project_receipt_correction_check');

SELECT pg_temp.verify_write('receipt_explained_correction', $sql$
    INSERT INTO project_input_receipts (id, input_id, received_on, quantity, receiver_name, recorded_by, replaces_receipt_id, correction_reason)
    SELECT gen_random_uuid(), input_id, DATE '2026-01-02', 90, 'Synthetic receiver', actor_id, receipt_id, 'Synthetic mistake'
    FROM verification_fixture
$sql$);

SAVEPOINT receipt_update;
SELECT pg_temp.verify_write('receipt_update', $sql$
    UPDATE project_input_receipts
    SET quantity = 99
    WHERE id = (SELECT receipt_id FROM verification_fixture)
$sql$, 'P0001', NULL, 'Project history is append-only');
RELEASE SAVEPOINT receipt_update;

SAVEPOINT receipt_delete;
SELECT pg_temp.verify_write('receipt_delete', $sql$
    DELETE FROM project_input_receipts
    WHERE id = (SELECT receipt_id FROM verification_fixture)
$sql$, 'P0001', NULL, 'Project history is append-only');
RELEASE SAVEPOINT receipt_delete;

SAVEPOINT receipt_append;
SELECT pg_temp.verify_write('receipt_append', $sql$
    INSERT INTO project_input_receipts (id, input_id, received_on, quantity, receiver_name,
                                       recorded_by, covered_role, fallback_reason)
    SELECT gen_random_uuid(), input_id, DATE '2026-01-03', 100, 'Synthetic receiver', actor_id, 'secretary', 'Synthetic second delivery'
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT receipt_append;

SAVEPOINT audit_append;
SELECT pg_temp.verify_write('audit_append', $sql$
    INSERT INTO project_audit_logs (id, project_id, actor_id, actor_role, action,
                                   record_type, record_id, effective_on)
    SELECT gen_random_uuid(), project_id, actor_id, 'field_officer', 'created',
           'project_input_receipt', receipt_id, DATE '2026-01-02'
    FROM verification_fixture
$sql$);
RELEASE SAVEPOINT audit_append;

-- CASCADE reaches the receipt trigger despite inbound foreign keys. Any effects are transactional.

SAVEPOINT receipt_truncate;
SELECT pg_temp.verify_write('receipt_truncate', $sql$
    TRUNCATE TABLE assocmap.project_input_receipts CASCADE
$sql$, 'P0001', NULL, 'Project history is append-only');
RELEASE SAVEPOINT receipt_truncate;

SAVEPOINT audit_truncate;
SELECT pg_temp.verify_write('audit_truncate', $sql$
    TRUNCATE TABLE assocmap.project_audit_logs
$sql$, 'P0001', NULL, 'Project history is append-only');
RELEASE SAVEPOINT audit_truncate;

SET CONSTRAINTS ALL IMMEDIATE;
ROLLBACK;
