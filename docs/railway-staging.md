# Developer staging on Railway

> **Isolated rehearsal only.** For the current one-service capstone setup, follow [Railway with Supabase Development](railway-capstone-database.md). Do not create the resources or run the bootstrap procedure below for that deployment.

Use a new Railway project with a `staging` environment. Start with **two services** in the same region. These steps create billable Railway resources when you apply them.

## 1. Set up the Railway dashboard

1. Create an **Empty Project** named `AssocMap Developer Staging`. In the environment selector, create an empty environment named `staging` and select it.
2. In `staging`, choose **New → Database → PostgreSQL**. Name it `assocmap-db`. Keep the template's data volume and private networking. In **Settings → Networking**, verify that no public domain or TCP proxy is enabled. Use the current Railway template, which ships PostGIS, and leave extension installation to the SQL in step 2. [Railway PostgreSQL](https://docs.railway.com/databases/postgresql)
3. Choose **New → Empty Service**. Name it `assocmap-web`. Leave the source and Root Directory blank. In **Settings**, select **Railpack**, set **Start Command** to `sh /app/start-container.sh`, leave **Pre-deploy Command** and **Healthcheck Path** blank, and use one replica with Serverless off. Under the canvas **New → Volume**, attach a volume to `assocmap-web` at `/app/storage/app`. This lets the web process, worker and scheduler share private files. The protected `/up` check is available for manual verification. [Railway volumes](https://docs.railway.com/volumes)
4. In `assocmap-web` **Settings → Networking → Public Networking**, choose **Generate Domain** and target port `8080`. Copy the generated hostname. Add the variables in step 3 before uploading the application. Railway terminates HTTPS at its edge. [Railway domains](https://docs.railway.com/networking/domains/working-with-domains)

## 2. Initialize the database as its owner

Install the Railway CLI and make sure `php -v` and `psql --version` work in PowerShell. If needed, add your PostgreSQL installation's `bin` folder to `PATH`. From the repository root, run the following. Copy the project ID from Railway **Project Settings**. Open `assocmap-db` in Railway and use **Ctrl+K → Copy Service Instance ID** for the SSH target.

```powershell
npm.cmd install -g @railway/cli
railway login
$projectId = Read-Host 'Railway staging project ID'
railway ssh -p $projectId -e staging -s assocmap-db -- true
$dbInstance = Read-Host 'assocmap-db service instance ID'
ssh -N -o ExitOnForwardFailure=yes -L '127.0.0.1:55489:127.0.0.1:5432' "$dbInstance@ssh.railway.com"
```

**Phase 7F gate.** Stop unless the owner has verified the certificate chain and hostname for both the administrative endpoint and the Railway private database hostname. A tunnel addressed as 127.0.0.1 alone cannot authenticate a certificate issued to a different hostname. Do not fall back to encryption-only TLS. Keep owner credentials off Railway application services.

Use [the installation guide](restricted-database-runtime.md) on the owner's workstation. For an independently verified dedicated staging database use the reviewed staging-only bootstrap in place of the generic bootstrap and local hardening. Never run that staging bootstrap on Supabase. Use the verified administrative hostname with verify-full and the trusted root for psql and the external owner profile. Set the database to `assocmap_railway_staging`. Run standard owner migrations and initialize reference data and the administrator. The historical demo rehearsal below does not authorize demo seeding.

Review all 63 migration names and the current catalog before provisioning. Use the installation guide's permission and activation commands with `runtime_queue=staging`, `runtime_cache_prefix=assocmap-staging-`, `training_writes=false`, `expected_temp=false` and `require_backend_tls=true`. Verify that neither login can access any other database before allowing traffic.

Use a different generated password for each database role and save both in your password manager. Both checks should end in `ROLLBACK` with `ssl = t`. Close the owner PowerShell window and the SSH tunnel after initialization. On later deploys, skip initialization and seeding. The owner runs any newly approved migrations separately before deploying dependent code.

## 3. Set the web service variables

Generate a fresh app key and derive a bcrypt hash from a separate, generated ASCII developer-gate password of 24–64 characters. Run inside a private PowerShell session and put the two outputs in Railway's **Variables** tab. Treat the app key and gate hash as secrets.

```powershell
'base64:' + (php -r 'echo base64_encode(random_bytes(32));')
$gateSecret = Read-Host 'Developer gate password' -AsSecureString
[pscredential]::new('developer', $gateSecret).GetNetworkCredential().Password |
  php -r 'echo password_hash(rtrim(stream_get_contents(STDIN)), PASSWORD_BCRYPT), PHP_EOL;'
Remove-Variable gateSecret
```

| `assocmap-web` variable | Value |
| --- | --- |
| `APP_KEY` | New `base64:…` key from above |
| `STAGING_HOST` | Generated hostname, without `https://` or a trailing slash |
| `APP_URL` | `https://` followed by that hostname, without a trailing slash |
| `STAGING_GATE_USER` | `developer` |
| `STAGING_GATE_HASH` | Bcrypt hash from above. Paste it as a literal value in the dashboard |
| `PORT` | `8080` |
| `DB_CONNECTION` / `DB_DATABASE` | `pgsql` / `assocmap_railway_staging` |
| `DB_HOST` / `DB_PORT` | `${{assocmap-db.RAILWAY_PRIVATE_DOMAIN}}` / `5432` |
| `DB_USERNAME` / `DB_PASSWORD` | `assocmap_web` / restricted web password |
| `STAGING_WORKER_DB_PASSWORD` | Restricted `assocmap_worker` password |
| `DB_SSLMODE` / `PGSSLROOTCERT` | `verify-full` and a readable trusted root certificate path |
| `DB_QUEUE` / `CACHE_PREFIX` | `staging` / `assocmap-staging-` |
| `RAILPACK_SKIP_MIGRATIONS` | `true` |
| `RAILPACK_PHP_EXTENSIONS` | `pdo_pgsql,pcntl,gd,intl,mbstring,bcmath,zip,opcache,curl,dom,xml,fileinfo` |

Startup sets `APP_ENV=staging`, `APP_DEBUG=false`, encrypted secure session cookies, database sessions/cache/queue, array mail, disabled SMS and disabled training writes. Leave database URL and connection overrides, `TRUSTED_PROXIES`, and all live provider credentials unset. The database connection uses TLS on Railway's private network. The certificate must validate for the private database hostname. [Railway private networking](https://docs.railway.com/networking/private-networking)

## 4. Upload the application from PowerShell

The snapshot copies the current contents of allowlisted application paths. It excludes local environment files, storage, fixtures, seeders, evidence, backups, docs and Git metadata. `-ExecutionPolicy Bypass` applies only to the child PowerShell running the snapshot helper.

```powershell
Set-Location 'C:\AssocMap v2'
$upload = powershell.exe -NoProfile -ExecutionPolicy Bypass -File web/deploy/railway/New-Upload.ps1
if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $upload)) { throw 'Upload snapshot failed.' }
$projectId = Read-Host 'Railway staging project ID'
Push-Location -LiteralPath $upload
try {
    railway link --project $projectId --environment staging --service assocmap-web
    if ($LASTEXITCODE -ne 0) { throw 'Railway link failed.' }
    railway up . --path-as-root --environment staging --service assocmap-web --ci
    if ($LASTEXITCODE -ne 0) { throw 'Railway deployment failed.' }
} finally {
    Pop-Location
}
```

The build runs Vite and puts the checksum-pinned OpenDataLoader 2.6.0 JAR in the application image. Java and Poppler run locally in the container. The worker and scheduler start alongside the web server. [Railway CLI uploads](https://docs.railway.com/cli/deploying) · [OpenDataLoader artifact](https://pypi.org/project/opendataloader-pdf/2.6.0/#files)

## 5. Sign in and smoke test

1. In PowerShell, run `curl.exe -I https://YOUR-DOMAIN/up`, and repeat for `/`, `/login`, `/build/manifest.json`, `/map/project-sites.geojson` and `/sw.js`. Each should return `401`. `curl.exe -I http://YOUR-DOMAIN/` should redirect to HTTPS. In a private browser window, sign in to the developer prompt and confirm `/up` loads and `/connection-status` reports `available: true`.
2. Use `/login` for `admin@assocmap.test`. Use `/account/sign-in` for `field-a@assocmap.test` and `president-a`, `vice-president-a`, `secretary-a`, `treasurer-a`, or `member-a` at `@assocmap.test`. Replace `-a` with `-b` for the second association. All use the synthetic password chosen during seeding. Public guest and applicant routes are available after the developer gate without a Laravel login.
3. Confirm the Admin can see both associations and the public map returns an empty GeoJSON feature collection. The demo projects start without approved inputs and the demo pins start unpublished. Confirm each Field Officer and member sees their own association. With a group B account, try a group A staff or member detail URL. Expect a denied response, typically `403` or `404`. Confirm a bad Laravel password is rejected and training scheduling stays unavailable.
4. As Admin, upload a synthetic PDF through **Register approved project**. Check the approval review progresses to extracted suggestions or manual review. Use the checked-in [synthetic proposal](testing/AssocMap_Cebu_Project_Proposal_Synthetic.pdf) for this check. Its association labels may require manual matching. Confirm the worker processes the review and inspect Railway logs if it remains pending. To test public pins, confirm a synthetic approval allocation, then verify and publish its site through the app. Use synthetic content for every upload. The staging host blocks service-worker registration to keep requests behind the developer gate.

## Local verification

An earlier isolated PostgreSQL/PostGIS rehearsal applied the then-current 47 migrations and seeded 13 demo accounts across two associations. The restricted roles passed privilege checks. Laravel HTTP checks covered sign-in, cross-association denials, the disabled training response, and production assets. The worker processed four array-mail messages and one synthetic PDF, and the web role read the finished review. The Railpack image, Railway HTTPS gate, persistent volume and hosted database TLS still need the hosted checks above.

## Phase 7G release gate

Staging remains blocked. Follow the [release review](phase-7g.md#installation-and-release) for reporting dependencies, source inventory, gallery restrictions and unresolved private PostgreSQL, storage and training assumptions. Do not apply the personal Development provider exception.
