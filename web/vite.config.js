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
                'resources/js/qr-tracking.js',
                'resources/js/qr-secretary.js',
                'resources/js/roster-selection.js',
                'resources/js/project-map.js',
                'resources/js/gis-workspace.js',
                'resources/css/layout.css',
                'resources/css/staff-login.css',
                'resources/css/password-recovery.css',
                'resources/css/auth/member-claim.css',
                'resources/css/membership-flow.css',
                'resources/css/public.css',
                'resources/css/admin/dashboard.css',
                'resources/css/admin/records.css',
                'resources/css/admin/audit.css',
                'resources/js/audit-panel.js',
                'resources/css/workspace.css',
                'resources/css/reporting-preview.css',
                'resources/js/reporting-preview.js',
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
