# AssocMap PWA foundation

AssocMap remains an online application. The service worker stores only the static offline notice, its public styles, script and illustrations, the manifest, and a public icon. It does not cache pages, API responses, application forms, ID images, or uploaded documents.

## Local browser checks

1. Follow the [developer setup](../README.md#developer-setup-on-windows) to build the assets and serve the app locally. Use localhost or HTTPS for service worker checks.
2. In Chrome or Edge DevTools, check Application > Manifest and Application > Service Workers. Confirm that the worker controls the page after a reload. Where installation is available, launch the installed app and verify that sign-in takes the user to the correct workspace. Verify logout with the worker active.
3. Use DevTools Offline and navigate to another route. Expect the offline notice. Reconnect and return to the workspace before retrying an unfinished form. Confirm that the app does not report offline writes as successful.
4. Check Application > Cache Storage. Only the `assocmap-public-*` cache and its allowlisted public fallback files should be present from this worker.

From `web/`, run `node --test tests/JavaScript/service-worker.test.cjs` for the automated worker check. Report this result separately from browser and device checks.

## Updates and deployment

Deploy over HTTPS. Serve `/manifest.webmanifest`, `/sw.js`, and `/offline.html` from the application’s public path so the worker controls all AssocMap routes. Serve the manifest as `application/manifest+json` if the web server needs an explicit MIME mapping. Do not cache `/sw.js` aggressively at the HTTP layer.

When changing the fallback files, increment `CACHE_NAME` in `sw.js`. The new worker waits and offers a reload choice instead of interrupting a form. Browser installation controls vary by platform; test on the intended devices before claiming install support. Offline application entry or background sync requires a separate design and is not part of this foundation.

After deploying, verify that `/pwa-icons/icon-192.png`, `/pwa-icons/icon-512.png`, and `/pwa-icons/apple-touch-icon-180.png` return PNG images over HTTPS. The dedicated path avoids Apache's commonly configured `/icons/` alias. Check the manifest and service worker in browser developer tools, then test installation, updates, offline navigation, sign-in, and logout on actual phones. Android browsers generally offer installation in their menu; on iPhone use Share > Add to Home Screen. Availability and wording vary by browser and OS; links opened inside another app may need to be opened in a full browser first.
