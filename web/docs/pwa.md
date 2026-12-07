# AssocMap PWA foundation

AssocMap remains an online application. The service worker stores only the static offline notice, its stylesheet, script, public icon, and two decorative illustrations. It does not cache pages, API responses, application forms, ID images, or uploaded documents.

## Local development

1. Run `npm.cmd run build` in `web` so Laravel can resolve the Vite assets.
2. Run `php artisan serve` and open the localhost URL. Service workers work on localhost as a secure context.
3. In Chrome or Edge DevTools, check Application > Manifest and Application > Service Workers.
4. Load a page once, reload so the service worker controls it, then use DevTools Offline and navigate to another route. The offline notice should appear. Retry while offline, then reconnect and retry; the restored message appears only after Laravel and its database respond.
5. Check Application > Cache Storage. Only the `assocmap-offline-*` cache and its eight public fallback files should be present from this worker. No submissions are queued or retried automatically.

Offline assets are fetched without credentials and redirects are rejected before caching. Navigations, including form submissions, go to the network once; if the network fails, the fallback is returned with HTTP 503 and `no-store`. A lost response does not prove whether a submission was saved.

The stateless `/connection-status` route checks the database without reading a session. Database connection failures return a generic 503 page or JSON. Other unexpected server errors use the same illustration with a generic message and their original server status; client errors keep Laravel's normal handling. A successful connection check cannot prove an unrelated server error is fixed. After an interrupted form submission, check its status before trying again.

PostgreSQL connection attempts use `DB_CONNECT_TIMEOUT` (default: 3 seconds per address, minimum: 2). This bounds the connection attempt, not DNS resolution or queries on an established connection. Slow DNS, multiple addresses, and network interruptions may take longer. Restart the local server after changing environment settings and rebuild any configuration cache as part of deployment.

## Updates and deployment

Deploy over HTTPS. Serve `/manifest.webmanifest`, `/service-worker.js`, and `/offline.html` from the site root so the worker controls all AssocMap routes. Serve the manifest as `application/manifest+json` if the web server needs an explicit MIME mapping. Do not cache `/service-worker.js` aggressively at the HTTP layer.

Build the web assets during deployment with `npm ci` and `npm run build` in `web`. The generated `public/build` and `public/vendor/id-processing` directories are ignored by Git; the deployed web root must contain both, including the OpenCV, jscanify, Tesseract worker, core, and language files. The ID scanner needs a network connection to load these files. Camera capture requires a secure context (HTTPS on a phone, or localhost for local development) and camera permission.

When changing the fallback files, increment `CACHE_NAME` in `service-worker.js`. The new worker waits and offers a reload choice instead of interrupting a form. Browser installation controls vary by platform; test on the intended devices before claiming install support. Offline application entry or background sync requires a separate design and is not part of this foundation.

The update notice is included on public, sign-in, staff and offline/error pages. A visible page checks for service-worker updates at most once per minute and also checks when revisited or reconnected; if another tab activates an update, the page offers a reload without doing it automatically. Changes to other app files do not by themselves trigger the notice: update the worker's cache version with each release that needs users to reload.

The old `/sw.js` remains a small compatibility entry point for browsers that have not yet refreshed their registration; it imports `/service-worker.js`. Keep both available during the transition.
