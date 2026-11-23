---
name: audit-logging
description: Pattern for recording who changed what and when in a Laravel government system. Use when creating the audit log or making a model auditable.
---

# Audit logging

Government systems must show who did what, when, and from where.

## Table `audit_logs`
`id`, `user_id` (nullable for system actions), `action` (created/updated/deleted/restored/login/logout/exported/viewed_sensitive), `auditable_type`, `auditable_id`, `old_values` (json, nullable), `new_values` (json, nullable), `ip_address`, `user_agent`, `created_at`.
No `updated_at`. Rows are append-only: no update or delete routes, and no UI that edits them.

## Implementation
1. An `Auditable` trait with model event hooks (`created`, `updated`, `deleted`, `restored`) that writes a row via an `AuditLog::record()` helper.
2. On `updated`, store only changed fields (`getChanges()` / `getOriginal()`).
3. Never store secrets or full sensitive values: exclude `password`, tokens and anything flagged in `$auditExclude`; mask national ID or similar fields (for example last 4 characters only).
4. Also log: login success and failure, logout, role changes, data exports, and views of sensitive records.
5. Queue the write only if volume requires it; the default is synchronous so nothing is lost.

## Viewing
An admin-only, read-only page with filters (user, date range, action, record type) and pagination. Policy: only the admin role may view.

## Tests
- Create, update and delete each produce one correct row.
- Excluded fields never appear in `old_values` or `new_values`.
- No route or policy allows editing or deleting an audit row.
