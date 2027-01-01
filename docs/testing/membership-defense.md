# Membership defense walkthrough

Use a fresh, isolated clone with synthetic people, separate browser sessions, private test storage and a dedicated empty queue. Keep receipts, mail, codes and documents off the projector. The Windows array mailer discards messages. Rehearse with a private test inbox or the automated mail capture fixture. Prepare started meetings for a short demo, respecting the submission cutoff.

| Role | Demonstrate | Expected result |
| --- | --- | --- |
| President | Open My Association and enable intake. | A closed association remains discoverable. Only the current President can reopen it. |
| Public applicant | Select a Cebu municipality and association, verify the permanent application email, provide a valid ID, photo, residency evidence and consent, then submit. Enter the saved receipt in Track application. | One submitted record. Tracking shows progress without exposing the documents, contact data or receipt. |
| Assigned Field Officer | Open Membership Applications, preview evidence and explicitly confirm verification. | Verified, awaiting attendance. A different officer cannot open the documents. |
| President | Schedule three qualifying meetings in Manila time, all starting after submission. | Check that eligible applicants receive individual emails with meeting details. The Secretary can manage the meetings. Attendance cannot be recorded before the start. |
| Secretary | Save presence, correct a selection, review totals and explicitly finalize each meeting. Pause before the third confirmation. | Saving alone leaves approval pending. Finalization locks the record. The third consecutive attendance triggers one automatic approval and one roster entry. |
| Applicant and member | Track again, claim using roster details, confirm a password and privately enter the newest code. Sign in again in a fresh session. | The same roster entry is linked once. The member can open My Association and cannot use staff or officer actions. |
| Returning member | From the new approved application’s private tracking session, enter the previous account email, password and birth date privately. | The eligible account keeps its UUID and former history. Old officer duties do not transfer. |
| Signed-in roster claimant | Use a separate eligible roster entry and confirm the latest link sent to the matching mailbox within 24 hours. | Only the intended account can complete the claim. Replaying the link fails. |
| Acting Secretary and assigned Field Officer | On a separate fixture with a vacant Secretary position, record attendance as another current officer with a reason. After finalization request a correction and have the FO review it. | The original meeting stays closed. An approved correction updates effective attendance and triggers the qualifying eligibility check. |
| System Administrator | Open Association Account Requests with an empty queue. Review a former account using the new approved receipt, then use a different synthetic account to search an imported roster. Confirm both independent checks and enter a reason. | The account UUID and former records remain intact. A fresh login gives Member access only in the new association. Separate suspension still blocks sign-in. A stale review fails. |
| System Administrator | Filter Membership Applications by applicant, association and status. Open View Details and inspect attendance and status history. | No private documents, receipt, editing, decision or linking controls. Direct Field Officer review requests are denied. |
| System Administrator | Use a separate manual request. Show pending login denial, reject and resubmit, then approve the new request. | Only the current request can be decided. Approval queues a sign-in notice. |
| Assigned Field Officer | Decline a separate pending application with a required internal reason. Repeat the attempt as President and Vice President. | The applicant receives the decision without private notes. Both association officers are denied. Approval is automatic. |

**Reverse-order check** — With another applicant, finalize three qualifying attendances before verification. The application stays submitted until the assigned officer verifies it. Confirm a single automatic approval and one roster entry.

**Explain the safeguards** — A started unresolved meeting pauses the streak. A finalized absence resets it. Cancelled and nonqualifying meetings do not count. Approval establishes membership. Separate proof of identity or administrator approval enables account access.
