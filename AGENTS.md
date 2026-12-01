# AssocMap development instructions

- Read the relevant code and preserve working behavior before changing it. Group role-specific pages and logic by actual user role, with shared code in shared locations. Allow at most one subfolder level inside each role folder. Follow Laravel's required framework structure when it needs deeper paths.
- Build one responsive, installable PWA. Add a manifest, service worker, HTTPS deployment, careful asset caching, and a clear offline fallback. The application itself requires an internet connection; do not add offline data entry or automatic syncing without a new user decision. Never cache sensitive records or private responses by default.
- Use Tailwind for common layout and component styling. Keep necessary custom CSS in focused stylesheets and JavaScript in separate files. Do not embed CSS or JavaScript in Blade templates.
- Keep names descriptive, functions focused, and user roles and permissions explicit. Association membership and BFAR SAAD beneficiary profiling are separate workflows. OCR assists data entry but never replaces human verification.
- Make forms and navigation accessible, responsive, and clear about loading, errors, success, and unavailable features. Respect reduced-motion preferences.
- Add or update meaningful tests for behavior changes. Run relevant formatting, test, build, and PWA checks; report what was verified and what remains unverified.
