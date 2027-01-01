# AssocMap PWA foundation

AssocMap remains an online application. The service worker stores only the static offline notice, its public styles, script and illustrations, the manifest, and a public icon. It does not cache pages, API responses, application forms, ID images, or uploaded documents.

## Local development

1. Run `npm.cmd run build` in `web` so Laravel can resolve the Vite assets.
2. Follow the [disposable setup](../../README.md#daily-development). Run `php artisan serve --env=disposable --port=8001` and open [the landing page](http://127.0.0.1:8001/). The [manifest](../public/manifest.webmanifest) starts the installed app at the site root.
3. In Chrome or Edge DevTools, check Application > Manifest and Application > Service Workers.
4. Load a page once, reload so the service worker controls it, then use DevTools Offline and navigate to another route. The offline notice should appear. Reconnect and retry.
5. Check Application > Cache Storage. Only the `assocmap-public-*` cache and its allowlisted public fallback files should be present from this worker.

## Updates and deployment

The [isolated Railway rehearsal](../Caddyfile) deliberately returns 404 for `/sw.js`. The [capstone profile](../deploy/railway/Caddyfile.capstone) allows GET and HEAD for the listed public offline assets before the tester gate. Check the actual profile before testing installation. A successful health check alone cannot establish that Laravel or the installed PWA works.

Deploy over HTTPS. Serve `/manifest.webmanifest`, `/sw.js`, and `/offline.html` from the application’s public path so the worker controls all AssocMap routes. Serve the manifest as `application/manifest+json` if the web server needs an explicit MIME mapping. Do not cache `/sw.js` aggressively at the HTTP layer.

When changing the fallback files, increment `CACHE_NAME` in `sw.js`. The new worker waits and offers a reload choice instead of interrupting a form. Browser installation controls vary by platform; test on the intended devices before claiming install support. Offline application entry or background sync requires a separate design and is not part of this foundation.
