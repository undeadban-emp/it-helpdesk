# IT Helpdesk — Existing Application Summary

_Read date: 2026-11-21_

## Purpose

Internal LGU IT helpdesk. Office staff (requesters) file support tickets; IT technicians accept and resolve them; dispatchers and admins oversee the pool and assign work. The system also hosts the Android companion app's APK builds and a version-check/download API.

---

## Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 12, PHP ^8.2, started from the Laravel Vue starter kit |
| Frontend | Inertia v2 + Vue 3 + TypeScript, Vite 6, Tailwind 3, shadcn-vue components (`resources/js/components/ui`) |
| Icons | `lucide-vue-next` |
| Client routing | Ziggy (`route()` available in JS) |
| Database (primary) | SQL Server (`sqlsrv`), database `IT_Helpdesk` |
| Database (read-only) | `DTRPayroll` via `app/Support/OfficeDirectory.php` — office list only |
| Tests | PHPUnit-style, run with `D:\laragon\bin\php\php-8.3.21-...\php.exe artisan test`, sqlite `:memory:` |
| Mobile | Flutter Android app in `mobile/` |

---

## Roles (`app/Enums/Role.php`)

| Role | Key abilities |
|---|---|
| `requester` | File tickets for own office; request backjobs; request personnel; item-arrived |
| `technician` | Accept / release tickets (My Jobs); accept from pool; resolve |
| `dispatcher` | Assign tickets; approve/decline/assign personnel requests; Ticket Board; reports |
| `admin` | All of the above + manage users, app releases |

Helpers: `isAdmin()`, `canDispatch()`, `isStaff()` (any non-requester), `isTechnician()`.

---

## Database (migrations in `database/migrations/`)

Key tables (in migration order):

| Table | Purpose |
|---|---|
| `users` | All users; has `role`, `office_code`, `employee_id` |
| `categories` | Ticket categories/skills |
| `tickets` | Core: status, priority, office, category, assignee, findings, solution, backjob link |
| `ticket_updates` | Timeline entries (comments, status changes, etc.) |
| `ticket_attachments` | Private-disk files |
| `trips`, `location_pings` | Historical GPS data only (feature removed) |
| `app_releases` | Android APK metadata and stored files |
| `notifications` | Laravel DB notifications |
| `personal_access_tokens` | Sanctum tokens (mobile) |
| `personnel_requests` | IT-staff event requests (`PR-YYYY-NNNNN`) |
| `personnel_request_assignments` | Pivot: request ↔ IT staff |
| `personnel_request_updates` | Timeline for personnel requests |

---

## Backend structure (`app/`)

```
app/
  Enums/          Role, TicketStatus, TicketPriority, PersonnelRequestStatus
  Models/         Ticket, TicketUpdate, TicketAttachment, Category,
                  Trip, LocationPing, Office, User, AppRelease,
                  PersonnelRequest, PersonnelRequestUpdate, Employee
  Policies/       TicketPolicy, PersonnelRequestPolicy
  Services/       TicketWorkflow, PersonnelRequestWorkflow,
                  EmployeeSignup, ReportService
  Support/        OfficeDirectory, TicketNotifier,
                  MobileTicketPresenter, PersonnelRequestPresenter,
                  PersonnelRequestOptions
  Notifications/  Various DB notifications (ticket & personnel events)
  Http/
    Controllers/
      (root)        DashboardController, TicketController,
                    TicketActionController, TicketAssignmentController,
                    TicketBoardController, TechnicianController,
                    PersonnelRequestController, PersonnelRequestActionController,
                    ReportController, NotificationController
      Admin/        UserController, AppReleaseController
      Api/          AppVersionController
      Api/Mobile/   AuthController, HomeController, TicketController,
                    TechnicianController, PersonnelRequestController,
                    NotificationController
      Auth/         Standard Laravel kit + EmployeeSignupController
      Settings/     ProfileController, PasswordController
```

Shared business logic lives in **Services** (`TicketWorkflow`, `PersonnelRequestWorkflow`). Both web and mobile controllers call the same service methods — behaviour changes go there, not in controllers.

---

## Routes

### Web (`routes/web.php`) — all behind `auth` + `verified`

| Prefix | Feature |
|---|---|
| `/tickets*` | CRUD, comments, status, attachments, cancel, backjob |
| `/tickets/{t}/accept|release|assign` | Assignment actions |
| `/tech/jobs` | My Jobs (gate `technician`) |
| `/personnel-requests*` | Personnel request CRUD + actions + calendar |
| `/dispatch/board` | Ticket Board (gate `dispatch`) |
| `/reports*` | Reports + CSV export (gate `staff`) |
| `/admin/users*` | User management (gate `manage-users`) |
| `/admin/app-releases*` | APK management (gate `manage-users`) |

### API (`routes/api.php`)

| Prefix | Auth | Purpose |
|---|---|---|
| `/api/app/*` | Public (throttle 60/min) | Version check + APK download |
| `/api/mobile/login` | None (throttle 20/min) | Sanctum token issue |
| `/api/mobile/*` | Sanctum bearer (throttle 240/min) | Full mobile API |

---

## Frontend pages (`resources/js/pages/`)

| Folder | Pages |
|---|---|
| `auth/` | Login, Signup (Employee ID + OTP), ForgotPassword, ResetPassword, VerifyEmail, ConfirmPassword |
| `tickets/` | Index, Create, Show |
| `dispatch/` | TicketBoard |
| `tech/` | Jobs |
| `personnel/` | Index, Create, Show, Calendar |
| `reports/` | Index |
| `admin/` | Users, UserForm, AppReleases |
| `settings/` | Profile, Password, Appearance |

Design tokens: Plus Jakarta Sans, brand teal `#187f65`, canvas `#f7f8f7`, dark sidebar `#14201c`, 5 px radius. Shared classes: `.surface-card`, `.data-table`, `.badge-soft`, `PageHeader`, `Pagination`, `StatusBadge`.

---

## Shared Vue components (`resources/js/components/`)

`AppSidebar`, `AppHeader`, `AppShell`, `PageHeader`, `Pagination`, `FlashMessage`, `StatusBadge`, `PriorityBadge`, `PersonnelStatusBadge`, `NotificationBell`, `InputError`, `NavMain`, `NavUser`, `NavFooter`, `Icon`, `AppLogo`.

UI primitives under `ui/`: `button`, `input`, `label`, and other shadcn-vue components.

---

## Mobile app (`mobile/lib/`)

Flutter Android app. Single codebase for all roles — tabs shown depend on the user's role (Home · Tickets · Requests · Alerts · Profile).

| File | Purpose |
|---|---|
| `config.dart` | `kBaseUrl` defaults to live server; override with `--dart-define=API_BASE_URL=...` |
| `api/api_client.dart` | HTTP client + bearer token + 422 field-error handling |
| `api/helpdesk_api.dart` | One method per API endpoint |
| `state/session.dart` | Login / restore / logout; token in secure storage |
| `services/update_checker.dart` | Calls `/api/app/version`; opens download URL if update available |
| `theme.dart` | `AppColors`, Plus Jakarta Sans, brand colours, 5 px corners |
| `widgets/ui.dart` | `StatCard`, `SectionHeader`, `AppListRow`, `FilterPills`, etc. |
| `widgets/common.dart` | `TicketRow` |
| `screens/*` | login, home_shell (tabs), tickets, ticket_detail, new_ticket, jobs, requests, request_detail, notifications, profile, welcome |

---

## Key features

| Feature | Service / Controller | Pages |
|---|---|---|
| Ticket lifecycle (submit → ack → hold → resolve) | `TicketWorkflow` | `tickets/*` |
| Backjobs (re-repair after resolution) | `TicketWorkflow::backjob` | `tickets/Show` |
| Ticket Board (pool + workload) | `TicketBoardController` | `dispatch/TicketBoard` |
| My Jobs (pool + assigned) | `TechnicianController` | `tech/Jobs` |
| Personnel requests for events | `PersonnelRequestWorkflow` | `personnel/*` |
| Reports + CSV export | `ReportService` | `reports/Index` |
| User management | `Admin/UserController` | `admin/Users`, `admin/UserForm` |
| Employee ID + OTP sign-up | `EmployeeSignup` service | `auth/Signup` |
| Android APK releases + public download | `AppReleaseController`, `AppVersionController` | `admin/AppReleases` |
| DB notifications (bell + mobile) | `TicketNotifier`, `app/Notifications/*` | bell widget |
| Mobile home stats + pool | `Api/Mobile/HomeController` | `home_screen.dart` |

---

## Tests (`tests/Feature/`)

`TicketTest`, `AssignmentTest`, `BackjobTest`, `TicketBoardTest`, `PersonnelRequestTest`, `NotificationTest`, `ReportTest`, `MobileApiTest`, `MobilePersonnelApiTest`, `DashboardTest`, `AppReleaseTest` (under `Admin/`), `UserManagementTest`, `RegistrationTest`, plus standard Auth tests.

All tests use sqlite `:memory:` via `phpunit.xml`. Run with `D:\laragon\bin\php\php-8.3.21-Win32-vs16-x64\php.exe artisan test`.

---

## Important conventions

- Validate inline in controllers with `$request->validate([...], [messages])`.
- Redirects: `to_route(...)` or `back()->with('success', ...)`. Flash shown by `FlashMessage.vue`.
- Index queries: `paginate(20)->withQueryString()->through(fn ...)` → plain arrays → `Pagination.vue`.
- File uploads: `form.post(url, { forceFormData: true })`; files stored on `local` private disk.
- Mobile ticket responses always return `{message, ticket}` so the app can redraw from one response.
- Admin CRUD follows the pattern in `Admin/UserController` (validate → act → redirect with flash).
- Do not rely on the `public` disk (`storage:link` has not been run).
- `php` on PATH is 8.1 — always use the Laragon 8.3 binary explicitly.
