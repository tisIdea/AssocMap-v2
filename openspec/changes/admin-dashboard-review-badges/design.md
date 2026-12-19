# Design

The dashboard counts every row in the user and project tables. The cards link to the System Users and Projects directories. The dashboard keeps its existing project schema availability check.

The requests page and `AdminNavigationBadges` share the claim review and pending activation queries in `MembershipClaims`. Manual sign-up marks `membership_activations.pending_approval` and older pending activations use the same flag. The badge service combines the two lists in one count query.

While an account approval is pending, it represents overlapping claims in the queue. Match by requester user ID when present. A guest claim overlaps when its association and email match the pending activation's association and login email, ignoring email case. Keep the existing claim and activation routes and approval actions.

The JSON endpoint uses the administrator route group, the existing private response middleware, and a rate limit of 60 requests per minute. The shared workspace script polls every 45 seconds on pages that render the admin badge. It uses the true count for the link's accessible name and caps the visible badge at 99+. The dashboard count and attention status update from the same response.
