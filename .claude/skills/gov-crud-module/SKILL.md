---
name: gov-crud-module
description: Standard way to build one Laravel + Inertia + Vue module (model, migration, policy, form request, controller, pages, tests, audit log). Use whenever adding a new record type to a government system.
---

# Gov CRUD module

Build every module the same way so reviewers know where to look.

## Backend (Laravel)
1. Migration: `id`, fields, `created_by`, `updated_by`, timestamps, `softDeletes()`. Add indexes on columns used in filters and searches.
2. Model: `$fillable` (never `$guarded = []`), casts, relationships, `use SoftDeletes`, and the `Auditable` trait (see the audit-logging skill).
3. Form Requests: `Store<Name>Request` and `Update<Name>Request`. All validation lives here, with plain-language messages.
4. Policy: `viewAny, view, create, update, delete, restore`. Register it and call `$this->authorize()` in every controller method.
5. Controller: thin. Use `paginate()` (never `all()`), eager load relations, return Inertia responses.
6. Routes: resource routes inside `auth` and `verified` middleware, with role middleware where needed.
7. Factory and seeder: fake data only.

## Frontend (Vue 3 + Inertia)
- Pages: `Index` (search, filter, pagination), `Create`, `Edit`, `Show`.
- Reuse shared components: form field, data table, status badge, confirm dialog.
- Follow the accessible-gov-forms skill.
- Hide actions the user's role cannot perform, but never rely on this for security.

## Tests (Pest/PHPUnit)
- Each role: allowed actions succeed, forbidden actions return 403.
- Validation failures, pagination, soft delete and restore.
- An audit log row is created for create, update and delete.

## Done when
`php artisan test` passes, the policy is registered, and the module appears in the audit log.
