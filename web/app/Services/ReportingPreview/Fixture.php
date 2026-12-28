<?php

namespace App\Services\ReportingPreview;

use PDO;
use RuntimeException;

/** Local synthetic data only. The fixed file is unrelated to Laravel's default connection. */
final class Fixture
{
    public static function path(): string
    {
        return dirname(__DIR__, 3).'/storage/app/private/reporting-preview-decimal-v2.sqlite';
    }

    public static function read(): PDO
    {
        $path = self::path();
        if (! is_file($path) || is_link($path)) {
            throw new RuntimeException('Run php scripts/seed-reporting-preview.php to create the local preview database.');
        }
        $db = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA query_only = ON');
        if ($db->query('PRAGMA application_id')->fetchColumn() !== 1095975491) {
            throw new RuntimeException('The file is not an AssocMap reporting preview database.');
        }

        return $db;
    }

    public static function seed(): void
    {
        $path = self::path();
        if (is_link($path)) {
            throw new RuntimeException('The local preview database must not be a symbolic link.');
        }
        if (file_exists($path)) {
            self::read();
        }
        $db = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->beginTransaction();
        try {
            self::schema($db);
            self::records($db);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function id(int $id): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', $id);
    }

    private static function schema(PDO $db): void
    {
        $db->exec('PRAGMA application_id = 1095975491');
        // SQLite NUMERIC affinity may round 16-digit decimals; retain decimal text exactly.
        $db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS associations (id TEXT PRIMARY KEY, name TEXT NOT NULL, municipality TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS commodities (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS field_assignments (association_id TEXT NOT NULL REFERENCES associations(id), field_officer_id TEXT NOT NULL, starts_on TEXT NOT NULL, ends_on TEXT);
            CREATE TABLE IF NOT EXISTS memberships (association_id TEXT NOT NULL REFERENCES associations(id), user_id TEXT NOT NULL, joined_on TEXT NOT NULL, ended_on TEXT);
            CREATE TABLE IF NOT EXISTS projects (id TEXT PRIMARY KEY, association_id TEXT NOT NULL REFERENCES associations(id), commodity_id INTEGER NOT NULL REFERENCES commodities(id), project_name TEXT NOT NULL, production_system TEXT NOT NULL, implementation_status TEXT NOT NULL, start_date TEXT NOT NULL, actual_start_date TEXT, closed_at TEXT, archived_at TEXT);
            CREATE TABLE IF NOT EXISTS project_sites (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), name TEXT NOT NULL, municipality TEXT NOT NULL, longitude REAL NOT NULL, latitude REAL NOT NULL, archived_at TEXT);
            CREATE TABLE IF NOT EXISTS project_units (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), site_id TEXT NOT NULL REFERENCES project_sites(id), label TEXT NOT NULL, unit_type TEXT NOT NULL, status TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS project_inputs (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), item TEXT NOT NULL, unit TEXT NOT NULL, approved_quantity TEXT, recorded_on TEXT NOT NULL, funding_source TEXT NOT NULL, voided_at TEXT);
            CREATE TABLE IF NOT EXISTS project_input_receipts (id TEXT PRIMARY KEY, input_id TEXT NOT NULL REFERENCES project_inputs(id), replaces_receipt_id TEXT REFERENCES project_input_receipts(id), received_on TEXT NOT NULL, quantity TEXT NOT NULL, submitted_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS project_production_cycles (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), unit_id TEXT NOT NULL REFERENCES project_units(id), commodity_id INTEGER NOT NULL REFERENCES commodities(id), production_system TEXT NOT NULL, started_on TEXT NOT NULL, stocked_count INTEGER NOT NULL, survival_fraction TEXT, expected_kg_each TEXT, culture_duration_days INTEGER, expected_kg TEXT, expected_harvest_on TEXT, adjusted_survival_fraction TEXT, adjusted_expected_kg_each TEXT, adjusted_culture_duration_days INTEGER, adjusted_at TEXT, status TEXT NOT NULL, yield_type TEXT NOT NULL, submitted_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS project_stockings (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), cycle_id TEXT NOT NULL REFERENCES project_production_cycles(id), stocked_on TEXT NOT NULL, stocked_count INTEGER NOT NULL, voided_at TEXT);
            CREATE TABLE IF NOT EXISTS project_harvests (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), cycle_id TEXT NOT NULL REFERENCES project_production_cycles(id), harvest_date TEXT NOT NULL, quantity TEXT NOT NULL, unit TEXT NOT NULL, weight_basis TEXT, kind TEXT NOT NULL, voided_at TEXT, submitted_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS project_harvest_sales (id TEXT PRIMARY KEY, harvest_id TEXT NOT NULL REFERENCES project_harvests(id), sale_date TEXT NOT NULL, quantity_sold TEXT NOT NULL, unit_price TEXT NOT NULL, gross_revenue TEXT NOT NULL, status TEXT NOT NULL, submitted_at TEXT NOT NULL, reviewed_at TEXT);
            CREATE TABLE IF NOT EXISTS project_expenses (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), cycle_id TEXT REFERENCES project_production_cycles(id), incurred_on TEXT NOT NULL, category TEXT NOT NULL, amount TEXT NOT NULL, status TEXT NOT NULL, submitted_at TEXT NOT NULL, reviewed_at TEXT);
            CREATE TABLE IF NOT EXISTS project_investment_plans (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), cycle_id TEXT UNIQUE REFERENCES project_production_cycles(id), expense_id TEXT UNIQUE REFERENCES project_expenses(id), planned_on TEXT NOT NULL, amount TEXT);
            CREATE TABLE IF NOT EXISTS project_visits (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), visit_date TEXT NOT NULL, observations TEXT NOT NULL, recommendations TEXT NOT NULL, follow_up_date TEXT);
            CREATE TABLE IF NOT EXISTS project_issues (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), category TEXT NOT NULL, title TEXT NOT NULL, severity TEXT NOT NULL, status TEXT NOT NULL, incident_on TEXT NOT NULL, submitted_at TEXT NOT NULL, investigated_at TEXT, resolved_on TEXT, resolved_at TEXT, corrective_action TEXT, resolution TEXT);
            CREATE TABLE IF NOT EXISTS project_trainings (id TEXT PRIMARY KEY, project_id TEXT NOT NULL REFERENCES projects(id), title TEXT NOT NULL, scheduled_on TEXT NOT NULL, held_on TEXT, status TEXT NOT NULL);
            SQL);
        $cycleColumns = $db->query('PRAGMA table_info(project_production_cycles)')->fetchAll(PDO::FETCH_ASSOC);
        if (! in_array('funding_source', array_column($cycleColumns, 'name'), true)) {
            $db->exec("ALTER TABLE project_production_cycles ADD COLUMN funding_source TEXT NOT NULL DEFAULT 'saad'");
        }
        foreach (['project_trainings', 'project_issues', 'project_visits', 'project_investment_plans', 'project_expenses', 'project_harvest_sales', 'project_harvests', 'project_stockings', 'project_production_cycles', 'project_input_receipts', 'project_inputs', 'project_units', 'project_sites', 'projects', 'memberships', 'field_assignments', 'commodities', 'associations'] as $table) {
            $db->exec('DELETE FROM '.$table);
        }
    }

    private static function records(PDO $db): void
    {
        $id = self::id(...);
        self::insert($db, 'associations', ['id', 'name', 'municipality'], [[$id(1), 'Baybay Aquaculture Association', 'Lapu-Lapu City'], [$id(2), 'Dagat Organics Association', 'Cordova'], [$id(3), 'Talisay Coastal Association', 'Talisay City']]);
        self::insert($db, 'commodities', ['id', 'name'], [[1, 'Milkfish'], [2, 'Tilapia'], [3, 'Seaweed']]);
        self::insert($db, 'field_assignments', ['association_id', 'field_officer_id', 'starts_on', 'ends_on'], [[$id(1), $id(10), '2025-01-01', null], [$id(2), $id(10), '2025-01-01', null], [$id(3), $id(10), '2025-01-01', '2025-12-31']]);
        self::insert($db, 'memberships', ['association_id', 'user_id', 'joined_on', 'ended_on'], [[$id(1), $id(11), '2025-01-01', null]]);
        self::insert($db, 'projects', ['id', 'association_id', 'commodity_id', 'project_name', 'production_system', 'implementation_status', 'start_date', 'actual_start_date', 'closed_at', 'archived_at'], [
            [$id(101), $id(1), 1, 'Bangus cage program', 'Fish cage', 'Ongoing', '2026-01-01', '2026-01-10', null, null],
            [$id(102), $id(2), 2, 'Tilapia grow-out', 'Fishpond', 'Completed', '2026-01-01', '2026-02-01', '2026-10-01', null],
            [$id(103), $id(3), 3, 'Seaweed culture', 'Longline', 'Ongoing', '2026-01-01', '2026-03-01', null, null],
            [$id(104), $id(1), 1, 'New cage expansion', 'Fish cage', 'Not Started', '2026-12-01', null, null, null],
        ]);
        self::insert($db, 'project_sites', ['id', 'project_id', 'name', 'municipality', 'longitude', 'latitude', 'archived_at'], [[$id(201), $id(101), 'North cage', 'Lapu-Lapu City', 123.97, 10.30, null], [$id(202), $id(102), 'Tilapia pond', 'Cordova', 123.95, 10.25, null], [$id(203), $id(103), 'Seaweed site', 'Talisay City', 123.86, 10.24, null], [$id(204), $id(104), 'Expansion site', 'Lapu-Lapu City', 123.99, 10.29, null]]);
        self::insert($db, 'project_units', ['id', 'project_id', 'site_id', 'label', 'unit_type', 'status'], [[$id(301), $id(101), $id(201), 'Cage A', 'Cage', 'ready'], [$id(302), $id(102), $id(202), 'Pond A', 'Pond', 'ready'], [$id(303), $id(103), $id(203), 'Line A', 'Longline', 'ready'], [$id(304), $id(101), $id(201), 'Cage B', 'Cage', 'ready']]);
        self::insert($db, 'project_inputs', ['id', 'project_id', 'item', 'unit', 'approved_quantity', 'recorded_on', 'funding_source', 'voided_at'], [[$id(401), $id(101), 'Feed', 'kg', 1000, '2026-01-01', 'saad', null], [$id(402), $id(102), 'Feed', 'kg', 500, '2026-01-05', 'saad', null], [$id(403), $id(103), 'Propagules', 'kg', 200, '2026-03-01', 'saad', null], [$id(404), $id(104), 'Cages', 'units', 2, '2026-12-01', 'saad', null], [$id(405), $id(101), 'Voided feed', 'kg', 999, '2026-01-02', 'saad', '2026-01-03']]);
        self::insert($db, 'project_input_receipts', ['id', 'input_id', 'replaces_receipt_id', 'received_on', 'quantity', 'submitted_at'], [[$id(501), $id(401), null, '2026-01-10', 400, '2026-01-10 08:00:00'], [$id(502), $id(401), $id(501), '2026-01-10', 350, '2026-01-11 08:00:00'], [$id(503), $id(401), null, '2026-02-10', 500, '2026-02-10 08:00:00'], [$id(504), $id(402), null, '2026-02-01', 500, '2026-02-01 08:00:00'], [$id(505), $id(403), null, '2026-03-01', 200, '2026-03-01 08:00:00'], [$id(506), $id(405), null, '2026-01-02', 999, '2026-01-02 08:00:00']]);
        self::insert($db, 'project_production_cycles', ['id', 'project_id', 'unit_id', 'commodity_id', 'production_system', 'started_on', 'stocked_count', 'survival_fraction', 'expected_kg_each', 'culture_duration_days', 'expected_kg', 'expected_harvest_on', 'adjusted_survival_fraction', 'adjusted_expected_kg_each', 'adjusted_culture_duration_days', 'adjusted_at', 'status', 'yield_type', 'submitted_at'], [
            [$id(601), $id(101), $id(301), 1, 'Fish cage', '2026-01-10', 1000, .8, .5, 90, 400, '2026-04-10', .75, .5, 100, '2026-03-01', 'completed', 'positive', '2026-01-10'],
            [$id(602), $id(102), $id(302), 2, 'Fishpond', '2026-02-01', 1000, .8, .5, 90, 400, '2026-05-02', null, null, null, null, 'completed', 'positive', '2026-02-01'],
            [$id(603), $id(103), $id(303), 3, 'Longline', '2026-03-01', 200, .75, 1, 90, 150, '2026-05-30', null, null, null, null, 'completed', 'positive', '2026-03-01'],
            [$id(604), $id(101), $id(304), 1, 'Fish cage', '2026-09-01', 1000, .8, .5, 90, 400, '2026-11-30', null, null, null, null, 'growing', 'positive', '2026-09-01'],
            [$id(605), $id(101), $id(301), 1, 'Fish cage', '2026-06-01', 500, .8, .5, 90, 200, '2026-08-30', null, null, null, null, 'lost', 'loss', '2026-06-01'],
            [$id(606), $id(101), $id(301), 1, 'Fish cage', '2026-07-01', 1000, .8, .5, 90, 400, '2026-09-29', null, null, null, null, 'voided', 'positive', '2026-07-01'],
        ]);
        $db->prepare("UPDATE project_production_cycles SET funding_source = 'association' WHERE id = ?")->execute([$id(601)]);
        self::insert($db, 'project_stockings', ['id', 'project_id', 'cycle_id', 'stocked_on', 'stocked_count', 'voided_at'], [[$id(701), $id(101), $id(601), '2026-01-10', 1000, null], [$id(702), $id(102), $id(602), '2026-02-01', 1000, null], [$id(703), $id(103), $id(603), '2026-03-01', 200, null], [$id(704), $id(101), $id(604), '2026-09-01', 1000, null]]);
        self::insert($db, 'project_harvests', ['id', 'project_id', 'cycle_id', 'harvest_date', 'quantity', 'unit', 'weight_basis', 'kind', 'voided_at', 'submitted_at'], [
            [$id(801), $id(101), $id(601), '2026-04-01', 100, 'kg', 'fresh', 'partial', null, '2026-04-01'], [$id(802), $id(101), $id(601), '2026-04-12', 260, 'kg', 'fresh', 'final', null, '2026-04-12'],
            [$id(803), $id(102), $id(602), '2026-05-02', 420, 'kg', 'fresh', 'final', null, '2026-05-02'], [$id(804), $id(103), $id(603), '2026-05-30', 120, 'kg', 'dry', 'final', null, '2026-05-30'],
            [$id(805), $id(101), $id(601), '2026-04-02', 50, 'kg', 'fresh', 'partial', '2026-04-03', '2026-04-02'], [$id(806), $id(101), $id(606), '2026-09-29', 999, 'kg', 'fresh', 'final', null, '2026-09-29'], [$id(807), $id(101), $id(605), '2026-08-30', 0, 'kg', 'fresh', 'final', null, '2026-08-30'],
        ]);
        self::insert($db, 'project_harvest_sales', ['id', 'harvest_id', 'sale_date', 'quantity_sold', 'unit_price', 'gross_revenue', 'status', 'submitted_at', 'reviewed_at'], [[$id(901), $id(801), '2026-04-02', 100, 120, 12000, 'verified', '2026-04-02', '2026-04-03'], [$id(902), $id(802), '2026-04-13', 200, 150, 30000, 'verified', '2026-04-13', '2026-04-14'], [$id(903), $id(803), '2026-05-03', 400, 100, 40000, 'verified', '2026-05-03', '2026-05-04'], [$id(904), $id(804), '2026-05-31', 100, 80, 8000, 'verified', '2026-05-31', '2026-06-01'], [$id(905), $id(802), '2026-04-15', 30, 150, 4500, 'pending_verification', '2026-04-15', null], [$id(906), $id(802), '2026-04-16', 20, 150, 3000, 'returned', '2026-04-16', '2026-04-17'], [$id(907), $id(805), '2026-04-03', 50, 100, 5000, 'verified', '2026-04-03', '2026-04-04']]);
        self::insert($db, 'project_expenses', ['id', 'project_id', 'cycle_id', 'incurred_on', 'category', 'amount', 'status', 'submitted_at', 'reviewed_at'], [[$id(1001), $id(101), $id(601), '2026-02-01', 'Feed', 7000, 'verified', '2026-02-01', '2026-02-02'], [$id(1002), $id(102), $id(602), '2026-03-01', 'Feed', 5000, 'verified', '2026-03-01', '2026-03-02'], [$id(1003), $id(103), $id(603), '2026-04-01', 'Materials', 2000, 'verified', '2026-04-01', '2026-04-02'], [$id(1004), $id(101), $id(604), '2026-10-01', 'Feed', 1000, 'pending_verification', '2026-10-01', null], [$id(1005), $id(101), $id(606), '2026-09-01', 'Feed', 9999, 'verified', '2026-09-01', '2026-09-02']]);
        self::insert($db, 'project_investment_plans', ['id', 'project_id', 'cycle_id', 'expense_id', 'planned_on', 'amount'], [
            [$id(1051), $id(101), $id(601), $id(1001), '2026-02-01', null],
            [$id(1052), $id(101), $id(604), null, '2026-09-01', 1200],
        ]);
        self::insert($db, 'project_visits', ['id', 'project_id', 'visit_date', 'observations', 'recommendations', 'follow_up_date'], [[$id(1101), $id(101), '2026-03-05', 'Stock observed feeding', 'Check nets', '2026-03-19'], [$id(1102), $id(101), '2026-12-10', 'Growth check', 'Review harvest schedule', '2026-12-20'], [$id(1103), $id(102), '2026-05-01', 'Harvest preparations', 'Prepare market transport', null], [$id(1104), $id(103), '2026-05-15', 'Seaweed checked', 'Monitor drying process', null]]);
        self::insert($db, 'project_issues', ['id', 'project_id', 'category', 'title', 'severity', 'status', 'incident_on', 'submitted_at', 'investigated_at', 'resolved_on', 'resolved_at', 'corrective_action', 'resolution'], [[$id(1201), $id(101), 'site', 'Net damage', 'high', 'resolved', '2026-03-05', '2026-03-05 08:00:00', '2026-03-06', '2026-03-10', '2026-03-10 12:00:00', 'Replace net', 'Net replaced'], [$id(1202), $id(101), 'production', 'Delayed harvest preparation', 'medium', 'open', '2026-12-10', '2026-12-10 09:00:00', '2026-12-12', null, null, 'Inspect cage', null], [$id(1203), $id(102), 'inputs', 'Feed delivery concern', 'low', 'resolved', '2026-02-01', '2026-02-01 08:00:00', '2026-02-02', '2026-02-20', '2026-02-20 08:00:00', 'Review receipts', 'Resolved'], [$id(1204), $id(103), 'environment', 'Weather disruption', 'high', 'open', '2026-12-01', '2026-12-01 08:00:00', null, null, null, 'Inspect site', null]]);
        self::insert($db, 'project_trainings', ['id', 'project_id', 'title', 'scheduled_on', 'held_on', 'status'], [[$id(1301), $id(101), 'Cage management', '2026-01-12', '2026-01-12', 'completed'], [$id(1302), $id(102), 'Harvest handling', '2026-04-20', '2026-04-21', 'completed'], [$id(1303), $id(103), 'Seaweed drying', '2026-05-31', '2026-05-31', 'completed']]);
    }

    private static function insert(PDO $db, string $table, array $columns, array $rows): void
    {
        $statement = $db->prepare('INSERT INTO '.$table.' ('.implode(', ', $columns).') VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')');
        foreach ($rows as $row) {
            $statement->execute($row);
        }
    }
}
