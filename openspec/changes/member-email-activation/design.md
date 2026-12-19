# Design

Use the Laravel web guard, existing account mail queue, password broker, signed invitations, roster claims, current assignments, and dated officer terms. A forward migration backfills the canonical account fields and the current membership position. The existing staff flags remain available for legacy readers during rollout. Dated terms still govern term expiry and preserve historical appointments.

Role middleware governs workspace entry. Association policies and scoped queries use current assignments or current verified memberships. Existing mutation services continue to check scope inside their transactions. The backend records security events in the structured application log and dispatches invitation mail after commit.

Existing accounts with multiple current roster links lose association access until the roster is reconciled. The migration keeps every historical link. New claims serialize on the user and decline a second current association.

The lookup migration initializes existing rows as Member. Existing dated officer terms and legacy position grants stay effective until a roster position is explicitly assigned. Activation links the account to the roster row, which remains the source of its position. The roster has membership dates and no status column. The unique index covers open memberships, and PostgreSQL also prevents overlapping dated memberships for the same lookup officer position.

The existing CSV reader also handles CSV files exported from Excel. Imports validate positional conflicts across the complete file and recheck against the database while holding the association lock. Direct edits use the existing admin appointment boundary. Assigned Field Officers may import positions on the initial roster for their assigned association.

Officer handovers close date ranges at an exclusive end boundary, including terms that begin and end on the same date. The roster exclusion uses the assignment date when available. Position audit rows commit with the roster changes, and application log entries are written after commit.
