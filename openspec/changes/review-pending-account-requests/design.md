## Context
Badge queries already suppress overlapping claims. Direct claim URLs previously checked completion only.

## Goals / Non-Goals
Combine pending requests without changing activation, sign-in, member linking or history.

## Decisions
Union the existing queries before filtering and pagination. Keep manual requested addresses visible to the reviewer and mask other activation emails. Bind activation forms to the reviewed request UUID. Recheck claim scope under lock. Use existing eligibility and confirmation services.

## Risks / Trade-offs
Record timestamps only when known. A later change can invalidate a displayed roster match, so submission repeats eligibility checks.
