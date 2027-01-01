# Restricted Railway capstone database review

> **Release boundary for 30 December 2026.** The [owner check](../web/database/runtime/assert-capstone-owner.sql) pins the earlier Phase 7G ledger at 64 migrations and batch 27. The [site readiness migration](../web/database/migrations/2026_12_30_000001_add_project_site_production_readiness.php) adds two columns required by the current application. Earlier login checks do not establish that this schema is present. Before deploying this revision, the owner must reconcile the actual ledger, schema and permissions with the intended release. Preserve the existing checks and stop on a mismatch. See the [upgrade procedure](restricted-database-runtime.md#b-upgrade-a-populated-database).

**Staging draft only.** The owner reported successful provisioning, activation and login verification for both restricted roles on 29 December 2026. Changing the Railway service does not require repeating those steps. Keep application writers, workers and schedulers stopped until separately authorized. Leave historical jobs untouched.

Local development uses [disposable PostgreSQL and Laravel on 8001](../web/README.md#local-development-on-windows). Railway staging is the shared testing target. Use synthetic data. Keep the personal Supabase profile and laptop workers stopped. The separate rehearsal guide creates different infrastructure and does not apply here.

## Original pre-provisioning review

The following baseline expects no runtime roles. Skip it when recovering Railway variables for the existing roles.

Open a fresh PowerShell 7.4+ window. Confirm the session pooler and reference privately against Koinonia / Assocmap-Development in Seoul. Have the retained external `7g-...` folder path, trusted CA path and independently verified CA SHA256 ready. Run the first command with the leading dot and space. It checks the retained archive against its checksum, the old inventory against the release files and the stopped restore directory. Confirm the previous successful restore only for that same archive. This does not repeat or independently prove the earlier restore. Never rerun the old 62-entry preparation script. On any failure, stop and close the window.

```powershell
. 'C:\AssocMap v2\web\database\runtime\Resume-RailwayCapstone.ps1'
& 'C:\AssocMap v2\web\database\runtime\Test-RailwayCapstone.ps1'
```

Enter the existing owner password only at PostgreSQL prompts. The script rechecks the local archive and CA hashes. It uses the original project login suffix, session pooler port 5432, verify-full and read-only transactions. It checks the reviewed ledger, catalog, trigger fingerprint, PUBLIC permissions and empty queue/cache namespace. It never selects job payloads. Where PUBLIC CONNECT is possible, it tries a separate read-only connection to template1 on that same endpoint and then reconnects to postgres.

- Expect **Capstone baseline passed** and **Read-only checks complete**. For the observed open template1, require `identity_tls_ok t schemas_ok t reviewed_object_functions 3 unsafe_object_functions 0 exposed_definers 0` and **template1 PUBLIC check passed**.
- Stop on any error, missing completion line, routing refusal, timeout, unexpected grant or changed fingerprint. A failed connection does not prove the template is closed. Never change provider ACLs or run local hardening on Supabase.
- The `public_function` table reports metadata without calling those functions. The three allowed signatures must each show provider ownership, internal language, invoker rights and no grant option. An unexpected grant can halt the check before this table prints. Keep both roles unprovisioned.
- Otherwise return the baseline and completion messages and the template1 summary, or the first sanitized error. Remove hosts, user names, project references, paths and credentials. A matching fingerprint identifies the prior snapshot. The owner must also review the actual trigger definitions and privileged routines privately.

## Limits of the exception

| Boundary | Required selection |
| --- | --- |
| Railway | Krys L's Projects / pleasing-essence / staging / grand-gratitude only. The helper and SQL compare the declared project, environment and service IDs. The launcher checks the actual Railway IDs at startup. |
| Database | The profile checks the SHA256 of the Development project reference from the owner handoff, the original session endpoint and the Phase 7G batch 27 ledger and trigger fingerprints. Laravel uses only the postgres database and private assocmap schema. A new project, release or trigger change requires review. |
| Exception | In postgres and separately in reachable template1, accept only ordinary PUBLIC execution of the provider-owned internal functions `pg_catalog.lo_creat(integer)`, `lo_create(oid)` and `lo_from_bytea(oid,bytea)`. Reject direct runtime grants, grant options, import/export and other constructors. Only the capstone helper selects `railway_capstone_template1=reviewed_public_v1`. Personal Development, production and isolated rehearsal retain strict template checks. |
| Accounts | `assocmap_web` and `assocmap_worker` only. Keep the owner credentials on the workstation. Existing app grants, RLS, permission fingerprints and role checks apply. Training writes stay off. |
| Queue | `DB_QUEUE=assocmap_capstone_staging` for the application and that queue alone for the worker. RLS limits job access. Both jobs and failed jobs must be empty for this queue before initial provisioning and activation. |
| Cache | `CACHE_PREFIX=assocmap_capstone_staging_` for all hosted processes. The prefix separates application keys and constrains worker RLS. The existing web role retains broader cache and session access. Do not share this installation with untrusted clients. |

The same two fixed role names can serve one provisioned policy at a time. Keep the personal Supabase profile paused while the hosted policy is installed. Switching back requires the reviewed [withdrawal and replacement procedure](restricted-database-runtime.md#permission-and-provider-decisions). Never widen the worker policy to accept two queues. Disposable and isolated rehearsal settings stay unchanged.

## Subsequent gates

The owner approved preparing the template exception locally. PostgreSQL can copy persistent objects in template1 into databases created from it. A compromised login could consume storage in either database. Include both databases in the ownership review. Any unexpected object or missing visibility blocks further use pending investigation. Never write test objects to template1.

1. Resolve all preflight findings. Confirm synthetic data, approved recipients, private storage isolation, restricted HTTPS access and the intended testing window. Review the storage risk with the owner. A compromised login could allocate persistent objects outside the application schema. Check storage and unexpected role-owned objects before, during and after the test. Stop access, disable both logins, drain sessions and investigate unexpected growth or ownership. NOLOGIN alone leaves existing connections alive.
2. Only with explicit owner authorization, build a fresh argument array using `Get-RailwayCapstonePolicy.ps1 -Operation provision` in Window A. Use it in place of the personal `@policy` throughout the owner procedure. Never mix selectors. Supply separately reviewed current ledger and trigger inputs. Provision repeats the read-only checks before creating disabled roles and rechecks the release in its transaction. Require COMMIT, 58 RLS tables, both roles disabled and the expected permission fingerprint. Inspect both real roles with `check-template1.sql` before any activation.
3. After separate approval use the `activate` operation with the reviewed boundary confirmation. Activation repeats template and release checks before password prompts. Use distinct private passwords. Use the `verify` operation for each actual login with expected TEMP and required backend TLS both true. Require successful ROLLBACKs, correct identities and active RLS. Verify denial of ledger access, cross-queue reads and writes, unrelated worker cache access and web payload reads using synthetic tests on the approved disposable target.
4. Keep hosted access blocked until the actual staging identity, credentials, TLS, access gate and dedicated queue have been verified. Never start a worker as a connectivity test. After the authorized window stop the service, disable access, drain connections and review withdrawal. No automated expiration or service-side enforcement is provided by this owner procedure.

The operation labels guard against accidental reuse. They cannot authorize an owner action. Keep these tools and recovery artifacts outside the uploaded application.

## Railway configuration after approval

Confirm the [Railway identifiers](https://docs.railway.com/variables/reference) before applying settings. No production changes. Wait for both restricted login checks and deployment approval.

| Setting | Proposed value or source |
| --- | --- |
| Target | Krys L's Projects / pleasing-essence / staging / grand-gratitude (`a32073d6-7438-4ae7-8176-91a196bb8120`). Check the pending changes for other services before applying anything. |
| Source | `tisIdea/AssocMap-v2`, branch `staging`, root `/web`. Verify the published launcher expects the selected service ID before deployment. |
| Build | Railpack with `railpack.json`, no custom build or pre-deploy command. Set `RAILPACK_SKIP_MIGRATIONS=true` before building and `RAILPACK_PHP_EXTENSIONS=pdo_pgsql,pcntl,gd,intl,mbstring,bcmath,zip,opcache,curl,dom,xml,fileinfo`. |
| Start | `sh /app/start-container.sh`, one replica, sleeping off while testing, Railway-assigned PORT. No Railway database or volume required. [Health path](https://docs.railway.com/deployments/healthchecks) `/up` only checks the HTTP listener. Verify Laravel login separately. |
| Web | `ASSOCMAP_RAILWAY_PROFILE=capstone`, generated public hostname as `STAGING_HOST`, matching `APP_URL=https://<host>`. Private `STAGING_GATE_USER` and bcrypt `STAGING_GATE_HASH`. Set `TRUSTED_PROXIES` only for verified ingress peers. Check [client IP](https://docs.railway.com/networking/public-networking/specs-and-limits) and rate limiting before tester access. |
| Encryption | A stable secret `APP_KEY` shared by staging processes. Verify compatibility with existing encrypted Development data. Never rotate keys during setup. |
| Database | `DB_CONNECTION=pgsql`, `DB_DATABASE=postgres`, `DB_PORT=5432`, `DB_SSLMODE=verify-full`. Supply the reviewed session pooler as both `DB_HOST` and `SUPABASE_POOLER_HOST`, plus `SUPABASE_PROJECT_REF` and `DB_USERNAME=assocmap_web.<project-ref>`. Store only the restricted web password in `DB_PASSWORD`. Omit database URLs. |
| TLS and queues | `SUPABASE_CA_BASE64` is Base64 of the approved PEM bytes. Supply independent `SUPABASE_CA_SHA256`. Set `DB_QUEUE=assocmap_capstone_staging` and `CACHE_PREFIX=assocmap_capstone_staging_`. |
| Private uploads | `R2_ENDPOINT` from the staging bucket's S3 API, `R2_BUCKET` and bucket-scoped secrets `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`. Verify access and cross-association denial. |
| Activation | Keep `CAPSTONE_WORKER_ENABLED`, `CAPSTONE_SCHEDULER_ENABLED` and `CAPSTONE_DELIVERY_ENABLED` false initially. Authorized email delivery needs `RESEND_API_KEY`. Worker activation also needs delivery enabled and a distinct secret `STAGING_WORKER_DB_PASSWORD`. |

Enter private values only in Railway's staging variables. Keep testers out of email workflows while the worker is paused. Mail can still be queued. Verify the dedicated queue count before activation and never consume historical jobs. The scheduler uses the web identity and performs hourly upload cleanup, so verify bucket isolation before enabling it separately.

Check that only health and the approved static PWA files bypass the tester gate. Verify authenticated access, private downloads, mobile install, offline fallback, worker delivery, Java PDF extraction and Python exports on the deployed release.
