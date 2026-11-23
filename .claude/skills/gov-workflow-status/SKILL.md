---
name: gov-workflow-status
description: Pattern for request/application workflows with statuses (submitted, under review, approved, rejected) and a history trail. Use for any service request, permit, certificate or application feature.
---

# Workflow with statuses

## Design
1. Define statuses as a PHP backed enum (for example `Submitted, UnderReview, NeedsInfo, Approved, Rejected, Released`) and a map of allowed transitions.
2. Add a `status` column on the record and a `request_status_histories` table: `request_id`, `from_status`, `to_status`, `changed_by`, `remarks`, `created_at`.
3. A single service method `transition($record, $toStatus, $remarks, $user)`:
   - rejects transitions not in the map (throw a validation error),
   - checks the user's role may perform that transition,
   - requires remarks for Rejected and NeedsInfo,
   - writes the history row and the audit log row inside one DB transaction.
4. Give each record a human-friendly reference number (for example `YYYY-000123`) so citizens can quote it.

## Citizen-facing
- A status tracking page by reference number. Show status and public remarks only, with no internal notes or personal data of others.
- Optional notifications on status changes (email or SMS). Log that a notification was sent, not its secret content.

## Tests
- Every allowed transition works; every other transition is refused.
- Wrong roles get 403 on transitions.
- History and audit rows are created exactly once per transition.
