# Phase 7C personal testing

## Phase 7C.6D personal demo

Use [the local sign-in page](http://127.0.0.1:8017/login) for all roles. The personal copy is PostgreSQL 18 on loopback port 55437, database `assocmap_personal`, schema `assocmap`. It is independent of the existing cluster on 55433. The following launcher and private fixtures are specific to this Windows checkout and are excluded from Git.

```powershell
Set-Location 'C:\AssocMap v2'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\.private\7d\demo.ps1 start
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\.private\7d\demo.ps1 status
```

Stop only this demo when finished.

```powershell
Set-Location 'C:\AssocMap v2'
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\.private\7d\demo.ps1 stop
```

Open `.private\7d\vault\accounts.json` locally. Use a separate browser profile per role. Never share the vault, the database or captured mail. The launcher uses a dedicated key, file cache and sessions, local private storage, synchronous jobs and an in-memory mailer that saves messages under `.private\7d\runtime\mail` as EML files. No worker or SMTP listener is required. SMS and provider access are disabled. Keep the key and private files with the cluster. Use synthetic data only.

| Key prefix | Association | Members | Project | Intake | Assigned FO |
| --- | --- | ---: | --- | --- | --- |
| A | Alcantara | 20 | Milkfish, Ongoing | Open | field1 |
| B | Badian | 15 | Tilapia, Not Started | Open | field1 |
| C | Ronda | 12 | Milkfish, Suspended | Closed | field1 |
| D | Malabuyoc | 18 | Tilapia, Completed | Closed | field2 |

1. Use `admin` to check all four projects and the pending manual activation for `B-member11`. Leave that request pending until you are ready to decide it.
2. Compare `field1` and `field2`. Check assigned projects, visits and scope denial. The C site has damage and confirmed loss. D is closed. Two scheduled training sessions begin beyond the dashboard's seven-day window. Use Schedule to see them.
3. Sign in as `A-president`, `A-vice_president` and `A-secretary` in turn. Compare permissions, intake and applicant attendance. Applicant-1 through Applicant-3 have private receipts and zero, one and two qualifying meetings respectively. Their records contain no real identity evidence. Use a new synthetic submission to exercise document review.
4. As `A-treasurer`, inspect the 300 kg harvest. The 120 kg verified sale, 60 kg pending sale and 40 kg returned sale leave 80 kg available. Return or revise an entry and review independently as `field1`. B has an untouched allocation for receipt and stocking practice.
5. Use `A-member1` for ordinary member access. Use the unlinked `A-member16` details at [signup](http://127.0.0.1:8017/account/signup) to try email activation with local capture. A pending manual approval and an unlinked roster entry are both included in the 65 memberships.

Phase 7C.6E removed the personal seeder from the application source. Restart the existing copy with the launcher above. It uses the saved cluster and private files directly. The original four synthetic sheets remain in `.private\7d\runtime\demo`. The historical `.private\7d\seed.php` helper depends on the removed class and can no longer reseed. Keep the existing cluster, key and private files together. Do not start a recovery cluster, copy provider credentials or run these fixtures on a shared environment.


## Check local ID scanning

With the demo running, run these commands from `web`.

```powershell
npm.cmd run build
node tests/IdAssetsTest.mjs --demo
```

The build copies the installed English model, worker, browser cores and outline scanner to `public/vendor/id-processing`. The check compares all ten HTTP responses with the built files. If the private router is recreated, serve the exact path `/vendor/id-processing/lang/eng.traineddata.gz` from the public directory before routing requests to Laravel. Return the gzip bytes with `Content-Type: application/gzip` and no `Content-Encoding`. Tesseract decompresses the file in the browser. Keep the loopback restriction and the existing allowlist for other files.

For a manual check, select PhilSys ID on a new application and choose a synthetic front image. Check the suggested fields without submitting. Block the model request in browser developer tools and select the image again. The form should offer manual entry. A stalled worker initialization should release the form after 20 seconds. Unblock the request before retrying.

## Verify

- [ ] As Admin, invite a Field Officer, correct the address, then cancel a second invitation. Old links and stale tabs fail. Accept the current link once. Check that reassignment removes the previous FO's access.
- [ ] Only the current President toggles intake. Apply, save the receipt and have the current FO verify. Three consecutive qualifying finalized meetings plus identity clearance grant membership once. Check both orders. President and VP cannot decide applications. Complete separate activation at `/account/signup` using captured mail. Manual approval alone does not verify a mailbox.
- [ ] Return an application with a reason. Continue attendance through 3/3. At `/application/manage` try an incorrect code, then verify the original mailbox, surname and birth date. Replace a supporting file and propose a corrected birth date. Resubmit and try verification without same-person confirmation. Confirm the original identity stays unchanged until the assigned FO checks the evidence and confirms the correction. Only the assigned FO can retrieve the evidence. Replacing a receipt invalidates the old one at `/track-application`.
- [ ] Withdraw after proof. Reapply with the same email while intake is open. Repeat after decline. Expect a new record and zero attendance. An active duplicate or archival with unresolved applications must fail. Different people cannot inherit credit.
- [ ] Link an ended member using the new acceptance receipt, birth date and original password. Reject overlap, wrong proof and replay. Verify the UUID, closed term, old association denial and continued Admin suspension. Cancel or restart a pending manual activation. A stale approval must fail.
- [ ] At `/account/recovery`, have another Admin assist with lost email. Verify the new mailbox and set a new password. Check old sessions, reset links and replacement link replay fail. Admin self-assistance must fail.
- [ ] Finalize attendance, reject an ordinary edit, request a reasoned correction as Secretary and decline one as the current FO. Approve a separate correction. Check original values, streak recalculation and explicit review without revoking granted membership. Reject an FO attendance edit, duplicate decision and another association's request.
- [ ] Suspend an officer and confirm the office stays occupied. Formally end Secretary and Treasurer terms. Check separate temporary coverage, recorded reasons and loss of each substitute permission when that role is filled. FO meeting coverage remains forbidden.
- [ ] Open the assigned project, record a monitoring visit, check issue and finance history and verify cross-association denial. Check a pending issue blocks completion and that a completed record is read-only. Repeat key pages at phone width.

## Sole administrator emergency

The system owner records an incident and independently verifies identity and the replacement mailbox through established offline contacts. Isolate suspected sessions and preserve evidence. If no other active administrator exists, pause application recovery. The owner must separately authorize a controlled operator intervention to restore an independent administrator, record participants and times, and verify the original UUID and restrictions. Use the ordinary assisted flow with that administrator, confirm old credentials and sessions fail, withdraw temporary access and close the incident with evidence. There is no self-approval endpoint or automatic emergency account. Do not use the first-admin bootstrap to override an existing administrator.
