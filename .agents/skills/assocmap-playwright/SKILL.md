---
name: assocmap-playwright
description: Use Playwright with Google Chrome to verify AssocMap browser interactions, responsive layouts, accessibility, and PWA behavior.
---

# AssocMap Playwright browser and PWA verification

1. Follow root AGENTS.md and use the browser checks in web/docs/pwa.md. Choose checks that match the change. Use available browser tools and an authorized environment with synthetic data or an approved test account. An approved test account does not itself authorize data-changing checks. Do not submit forms, upload files, send real email, or create/change/delete hosted records unless explicitly authorized by the task. Prefer an isolated test environment for checks that change application data.
2. For UI changes, verify the affected interaction by keyboard and at representative viewport sizes. Check focus, readable labels, overflow, and the states relevant to the task.
3. For PWA changes, check the manifest and active worker, then exercise installation, updates, sign-in, logout, or offline navigation as applicable. Inspect Cache Storage when caching changes and verify that private responses are excluded and offline writes are never reported as successful.
4. Use the existing service worker tests when relevant. Report automated results separately from browser results, including the browser and viewport used. List device checks and other behavior that could not be verified.
