# AssocMap PWA foundation

AssocMap remains an online application. The service worker stores only the static offline notice, its public styles, script and illustrations, the manifest, and a public icon. It does not cache pages, API responses, application forms, ID images, or uploaded documents.

## Local development

1. Run `npm.cmd run build` in `web` so Laravel can resolve the Vite assets.
2. Run `php artisan serve` and open the localhost URL. Service workers work on localhost as a secure context.
3. In Chrome or Edge DevTools, check Application > Manifest and Application > Service Workers.
4. Load a page once, reload so the service worker controls it, then use DevTools Offline and navigate to another route. The offline notice should appear. Reconnect and retry.
5. Check Application > Cache Storage. Only the `assocmap-public-*` cache and its allowlisted public fallback files should be present from this worker.

## Updates and deployment

Deploy over HTTPS. Serve `/manifest.webmanifest`, `/sw.js`, and `/offline.html` from the application’s public path so the worker controls all AssocMap routes. Serve the manifest as `application/manifest+json` if the web server needs an explicit MIME mapping. Do not cache `/sw.js` aggressively at the HTTP layer.

When changing the fallback files, increment `CACHE_NAME` in `sw.js`. The new worker waits and offers a reload choice instead of interrupting a form. Browser installation controls vary by platform; test on the intended devices before claiming install support. Offline application entry or background sync requires a separate design and is not part of this foundation.

After deploying, verify that `/pwa-icons/icon-192.png`, `/pwa-icons/icon-512.png`, and `/pwa-icons/apple-touch-icon-180.png` return PNG images over HTTPS. The dedicated path avoids Apache's commonly configured `/icons/` alias. Check the manifest and service worker in browser developer tools, then test installation, updates, offline navigation, sign-in, and logout on actual phones. Android browsers generally offer installation in their menu; on iPhone use Share > Add to Home Screen. Availability and wording vary by browser and OS; links opened inside another app may need to be opened in a full browser first.
