import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/id-processor.js',
                'resources/js/pwa.js',
                'resources/js/workspace.js',
                'resources/js/audit-panel.js',
                'resources/js/reports.js',
                'resources/css/reports.css',
                'resources/css/admin/audit.css',
                'resources/js/association-geography.js',
                'resources/js/roster-selection.js',
                'resources/js/project-map.js',
                'resources/js/project-inventory.js',
                'resources/js/project-sites-units.js',
                'resources/js/project-production.js',
                'resources/js/project-finance.js',
                'resources/js/project-continuation.js',
                'resources/js/project-visits.js',
                'resources/js/training-schedule.js',
                'resources/css/membership-flow.css',
                'resources/js/gis-workspace.js',
                'resources/js/site-status-map.js',
                'resources/css/layout.css',
                'resources/css/staff-login.css',
                'resources/css/password-recovery.css',
                'resources/css/auth/password-fields.css',
                'resources/js/password-fields.js',
                'resources/css/public.css',
                'resources/css/admin/dashboard.css',
                'resources/css/admin/records.css',
                'resources/css/projects/approval-intake.css',
                'resources/css/workspace.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
