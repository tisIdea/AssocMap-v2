# Phase 7G release file inventory

Snapshot against aad41869. Paths are relative to the repository root. This is a review list only. Keep tests, owner SQL and documentation with the source. Only the allowlisted runtime subset belongs in the eventual container. Never include environment files, recovery artifacts, credentials, generated bundles or disposable fixtures.

## Tracked paths edited during 7G, including shared files (29)

- `docs/project-workflow.md`
- `docs/railway-staging.md`
- `docs/restricted-database-runtime.md`
- `docs/testing/test-results.md`
- `openspec/changes/project-management-workflow/design.md`
- `openspec/changes/project-management-workflow/specs/project-management/spec.md`
- `openspec/changes/project-management-workflow/tasks.md`
- `web/README.md`
- `web/app/Http/Controllers/AdminAssociationController.php`
- `web/app/Http/Controllers/AdminSessionController.php`
- `web/app/Services/AccountAudit.php`
- `web/app/Services/AccountPasswords.php`
- `web/app/Services/AssociationMeetings.php`
- `web/app/Services/AssociationRegistrationReferences.php`
- `web/app/Services/AssociationRegistrationService.php`
- `web/app/Services/MembershipApplications.php`
- `web/app/Services/MembershipClaims.php`
- `web/app/Services/MembershipContactService.php`
- `web/app/Services/Project/ApprovalImport.php`
- `web/app/Services/Project/TrainingSchedule.php`
- `web/bootstrap/app.php`
- `web/database/runtime/provision.sql`
- `web/database/runtime/rehearse-denials.sql`
- `web/database/runtime/verify-login.sql`
- `web/deploy/railway/New-Upload.ps1`
- `web/railpack.json`
- `web/routes/web.php`
- `web/tests/ProjectPhase2A/ProjectPhase2ATest.php`
- `web/vite.config.js`

## New 7G files that require review before staging source (35)

- `docs/phase-7g-files.md`
- `docs/phase-7g-owner.md`
- `docs/phase-7g.md`
- `web/app/Http/Controllers/AdminAuditExportController.php`
- `web/app/Http/Controllers/AdminAuditLogController.php`
- `web/app/Http/Controllers/ReportsController.php`
- `web/app/Http/Middleware/WorkflowAudit.php`
- `web/app/Http/Requests/AuditLogFilterRequest.php`
- `web/app/Http/Requests/ReportRequest.php`
- `web/app/Services/AuditLogQuery.php`
- `web/app/Services/AuditRecorder.php`
- `web/app/Services/Reporting/Analytics.php`
- `web/app/Services/Reporting/Export.php`
- `web/app/Services/Reporting/PhaseSevenData.php`
- `web/app/Services/Reporting/PythonRuntime.php`
- `web/app/Services/Reporting/ReportingAccess.php`
- `web/config/reports.php`
- `web/database/migrations/2026_12_29_000001_create_audit_logs_table.php`
- `web/database/runtime/compare-business.sql`
- `web/database/runtime/phase7g-source.sql`
- `web/database/runtime/Prepare-Phase7G.ps1`
- `web/database/runtime/Test-Phase7GRestore.ps1`
- `web/reporting/export.py`
- `web/reporting/requirements.txt`
- `web/reporting/test_export.py`
- `web/resources/css/admin/audit.css`
- `web/resources/css/reports.css`
- `web/resources/js/audit-panel.js`
- `web/resources/js/reports.js`
- `web/resources/views/admin/audit/index.blade.php`
- `web/resources/views/admin/audit/show.blade.php`
- `web/resources/views/reports/chart.blade.php`
- `web/resources/views/reports/index.blade.php`
- `web/resources/views/reports/table.blade.php`
- `web/tests/ProjectPhase2A/AuditReportingScenarios.php`

## Earlier untracked prerequisites, including both guards updated in 7G (15)

- `web/app/Services/Project/UnitDimensions.php`
- `web/database/bootstrap.sql`
- `web/database/migrations/2026_12_28_000001_add_verified_unit_dimensions.php`
- `web/database/runtime/activate.sql`
- `web/database/runtime/assert-catalog.sql`
- `web/database/runtime/assert-permissions.sql`
- `web/database/runtime/assert-runtime-boundary.sql`
- `web/database/runtime/catalog.sql`
- `web/database/runtime/check-template1.sql`
- `web/database/runtime/dedicated-local.sql`
- `web/database/runtime/managed-roles.sql`
- `web/database/runtime/permissions.sql`
- `web/resources/js/unit-dimensions.js`
- `web/resources/views/projects/unit-dimensions.blade.php`
- `web/tests/ProjectPhase2A/UnitDimensionScenarios.php`

## Other tracked changes already present and preserved (40)

- `web/.env.example`
- `web/app/Http/Controllers/ProjectProductionController.php`
- `web/app/Http/Controllers/ProjectSiteWorkflowController.php`
- `web/app/Http/Requests/ProjectProductionRequest.php`
- `web/app/Http/Requests/ProjectSiteRequest.php`
- `web/app/Models/ProjectProductionCycle.php`
- `web/app/Models/ProjectUnit.php`
- `web/app/Providers/AppServiceProvider.php`
- `web/app/Services/Project/ProductionCycles.php`
- `web/app/Services/Project/ProductionWorkspace.php`
- `web/app/Services/Project/Stocking.php`
- `web/app/Services/Project/Units.php`
- `web/app/Support/DevelopmentEnvironment.php`
- `web/composer.json`
- `web/config/database.php`
- `web/config/project-workflow.php`
- `web/database/runtime/inspect.sql`
- `web/database/runtime/preflight-hosted.sql`
- `web/database/runtime/rollback.sql`
- `web/database/seeders/CebuBarangaySeeder.php`
- `web/database/seeders/CebuGeographySeeder.php`
- `web/database/seeders/DatabaseSeeder.php`
- `web/resources/css/projects/finance.css`
- `web/resources/js/project-production.js`
- `web/resources/js/project-sites-units.js`
- `web/resources/views/projects/finance-entry.blade.php`
- `web/resources/views/projects/finance.blade.php`
- `web/resources/views/projects/production-editor.blade.php`
- `web/resources/views/projects/production-list.blade.php`
- `web/resources/views/projects/production.blade.php`
- `web/resources/views/projects/sites-units.blade.php`
- `web/routes/web/shared.php`
- `web/start-container.sh`
- `web/tests/ProjectPhase2A/ProjectAcceptanceHttpScenarios.php`
- `web/tests/ProjectPhase2A/ProjectFinanceHttpScenarios.php`
- `web/tests/ProjectPhase2A/ProjectPhase2BScenarios.php`
- `web/tests/ProjectPhase2A/ProjectProductionHttpScenarios.php`
- `web/tests/ProjectPhase2A/ProjectSiteHttpScenarios.php`
- `web/tests/ProjectPhase2A/stocking-race-worker.php`
- `web/tests/Unit/DevelopmentEnvironmentTest.php`
