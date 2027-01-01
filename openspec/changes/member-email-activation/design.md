# Design

Use the Laravel web guard, existing account mail queue, password broker, signed invitations, roster claims, current assignments, and dated officer terms. A forward migration backfills the canonical account fields and the current membership position. The existing staff flags remain available for legacy readers during rollout. Dated terms still govern term expiry and preserve historical appointments.

Role middleware governs workspace entry. Association policies and scoped queries use current assignments or current memberships with verified roster identity. Existing mutation services continue to check scope inside their transactions. The backend records security events in the structured application log and dispatches invitation mail after commit.

Existing accounts with multiple current roster links lose association access until the roster is reconciled. The migration keeps every historical link. New claims serialize on the user and decline a second current association.

The lookup migration initializes existing rows as Member. Existing dated officer terms and legacy position grants stay effective until a roster position is explicitly assigned. Activation links the account to the roster row, which remains the source of its position. The roster has membership dates and no status column. The unique index covers open memberships, and PostgreSQL also prevents overlapping dated memberships for the same lookup officer position.

The existing CSV reader also handles CSV files exported from Excel. Imports validate positional conflicts across the complete file and recheck against the database while holding the association lock. Direct edits use the existing admin appointment boundary. Assigned Field Officers may import positions on the initial roster for their assigned association.

Officer handovers close date ranges at an exclusive end boundary, including terms that begin and end on the same date. The roster exclusion uses the assignment date when available. Position audit rows commit with the roster changes, and application log entries are written after commit.


## Current sign-up

Use the existing six-digit activation challenge for the roster address or a new address after FishR matching. Only an absent address qualifies. Bind the proof to the session and roster record, recheck it under lock, throttle failures across restarts and leave the eight-digit replacement proof separate. Reject shared and registered destinations before sending and completing. Import warnings do not affect eligibility. Restart invalidates only the session's own unfinished challenge.

FishR is an identifier. A person with the roster details and registry number could claim an unlinked membership, including an officer position, using their own mailbox. Record the activation method without logging the identifier. Keep review available. No schema change.

## Historical multi-channel design (SMS retired)

The guest session binds the normalized roster match, destination, candidate email, and password hash to the current challenge. Membership rows serialize code sends and final activation. Email uses the existing encrypted queue. TextBee receives the normalized roster mobile through a bounded HTTPS call after the challenge commits. Provider failures invalidate only the affected challenge and allow a retry within the same hourly budgets. The existing stage column tracks the channel and preserves historic stage values.

Mailbox verification and roster identity approval are distinct. An email OTP sets the existing mailbox timestamp. An SMS OTP or a manual approval records roster identity verification and continues through the existing role, status, and membership checks. The manual path relies on the applicant to report inaccessible contacts, and the administrator must independently verify identity and the requested address. New manual requests also snapshot the normalized roster mobile for approval. In-flight sessions from the previous sign-up flow expire on rollout, and previously linked pending accounts remain reviewable.

The SMS email change evidence commits with the account and membership in the existing activation row. Full addresses are encrypted with the application key. Operational logs retain masked addresses. The approved login email remains the address used by the existing password recovery flow.
