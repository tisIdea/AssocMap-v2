# Developer staging on Railway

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

Leave that window open. In a second PowerShell window, use the **database** service's `PGUSER` and owner password from Railway. This tunnel is for the database you just created. Stop if the identity, TLS check or any command fails.

```powershell
Set-Location 'C:\AssocMap v2\web'
if (Test-Path bootstrap/cache/config.php) { throw 'Clear the local Laravel config cache first.' }
Remove-Item Env:PGHOSTADDR,Env:PGSERVICE,Env:PGSERVICEFILE,Env:PGOPTIONS -ErrorAction SilentlyContinue
$env:PGSSLMODE = 'require'
$dbOwner = Read-Host 'assocmap-db PGUSER'
$ownerSecret = Read-Host 'assocmap-db owner password' -AsSecureString
$env:PGPASSWORD = [pscredential]::new($dbOwner, $ownerSecret).GetNetworkCredential().Password
$db = 'assocmap_railway_staging'
$pg = @('-X','-h','127.0.0.1','-p','55489','-U',$dbOwner,'-v','ON_ERROR_STOP=1')
function Invoke-StagingPsql {
    & psql @pg @args
    if ($LASTEXITCODE -ne 0) { throw 'PostgreSQL command failed. Stop and review the error.' }
}
Invoke-StagingPsql -d postgres -c 'SELECT current_database(), current_user, ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()'
Invoke-StagingPsql -d postgres -c 'CREATE DATABASE assocmap_railway_staging TEMPLATE template0'
Invoke-StagingPsql -d $db -f deploy/railway/bootstrap.sql

$env:APP_ENV = 'staging'
$env:APP_DEBUG = 'false'
$env:DB_CONNECTION = 'pgsql'
$env:DB_URL = ''
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '55489'
$env:DB_DATABASE = $db
$env:DB_USERNAME = $dbOwner
$env:DB_PASSWORD = $env:PGPASSWORD
$env:DB_SSLMODE = 'require'
php artisan db:show
```

Confirm `assocmap_railway_staging`, `127.0.0.1:55489` and the expected owner in `db:show`. On the first run, the application schema should have zero tables.

```powershell
php artisan migrate --force --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Migration failed.' }
php artisan db:seed --class=RailwayStagingSeeder --force
if ($LASTEXITCODE -ne 0) { throw 'Demo seed failed.' }
Invoke-StagingPsql -d $db -f deploy/railway/review.sql
```

Enter a new demo login password when prompted. The seed requires empty users and associations and creates 13 synthetic users. The review prints the trigger inventory, trigger checksum and migration ledger checksum. Expect 47 migrations for this release. Review the inventory against the local migration source before provision. The existing privilege script checks both checksums and rejects drift. It creates two logins with distinct grants and denies training writes, migration ledger access and permanent object creation. [Database role design](restricted-database-runtime.md)

```powershell
$trigger = Read-Host 'Reviewed trigger checksum'
$ledger = Read-Host 'Migration ledger checksum'
Invoke-StagingPsql -d $db -v "expected_database=$db" -v "expected_ledger_checksum=$ledger" -v "reviewed_trigger_checksum=$trigger" -v 'runtime_queue=staging' -v 'runtime_cache_prefix=assocmap-staging-' -f database/runtime/provision.sql
Invoke-StagingPsql -d $db -c '\password assocmap_web' -c '\password assocmap_worker' -c 'ALTER ROLE assocmap_web LOGIN; ALTER ROLE assocmap_worker LOGIN;'
Remove-Item Env:PGPASSWORD,Env:DB_PASSWORD
Remove-Variable ownerSecret
foreach ($role in 'assocmap_web','assocmap_worker') {
    Invoke-StagingPsql -U $role -W -d $db -v "expected_database=$db" -v "expected_role=$role" -v 'expected_temp=false' -v 'require_backend_tls=true' -f database/runtime/verify-login.sql
}
```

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
| `DB_SSLMODE` | `require` |
| `DB_QUEUE` / `CACHE_PREFIX` | `staging` / `assocmap-staging-` |
| `RAILPACK_SKIP_MIGRATIONS` | `true` |
| `RAILPACK_PHP_EXTENSIONS` | `pdo_pgsql,pcntl,gd,intl,mbstring,bcmath,zip,opcache,curl,dom,xml,fileinfo` |

Startup sets `APP_ENV=staging`, `APP_DEBUG=false`, encrypted secure session cookies, database sessions/cache/queue, array mail, disabled SMS and disabled training writes. Leave database URL and connection overrides, `TRUSTED_PROXIES`, and all live provider credentials unset. The database connection uses TLS on Railway's private network. Its `require` mode checks encryption. [Railway private networking](https://docs.railway.com/networking/private-networking)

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

An isolated PostgreSQL/PostGIS rehearsal applied all 47 migrations and seeded 13 demo accounts across two associations. The restricted roles passed privilege checks. Laravel HTTP checks covered sign-in, cross-association denials, the disabled training response, and production assets. The worker processed four array-mail messages and one synthetic PDF, and the web role read the finished review. The Railpack image, Railway HTTPS gate, persistent volume and hosted database TLS still need the hosted checks above.
