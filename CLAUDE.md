# IT Helpdesk — repo guide

Internal IT helpdesk. Office staff file tickets; IT technicians accept and resolve them; dispatchers and admins assign work and watch the Ticket Board (every ticket and who took it). It also hosts the Android companion app's APK builds and a version-check API.

## Stack
- **Backend:** Laravel 12, PHP ^8.2, from the Laravel Vue starter kit. Ziggy provides `route()` in JS.
- **Frontend:** Inertia v2 + Vue 3 + TypeScript, Vite 6, Tailwind 3, shadcn-vue components in `resources/js/components/ui`, icons from `lucide-vue-next`. The only Blade file is `resources/views/app.blade.php`.
- **DB:** SQL Server (`sqlsrv`, database `IT_Helpdesk`). A second **read-only** connection to `DTRPayroll` supplies the office list, through `app/Support/OfficeDirectory.php`. `.env.example` still says sqlite.
- **Tests:** PHPUnit-style classes run through `php artisan test`, on sqlite `:memory:` (see `phpunit.xml`).

## Commands
**Use PHP 8.2+.** The `php` on PATH is 8.1.4 and fails Composer's platform check. Use Laragon's 8.3 instead:
```
D:\laragon\bin\php\php-8.3.21-Win32-vs16-x64\php.exe artisan test
D:\laragon\bin\php\php-8.3.21-Win32-vs16-x64\php.exe artisan migrate
npm run dev        # or: npm run build
composer dev       # serve + queue + pail + vite
php artisan helpdesk:make-admin {username}
```
`npx vue-tsc` currently fails on tsconfig `types` entries. That is a pre-existing problem; `npm run build` works.

## Layout
- `routes/web.php` holds all app routes, inside the `auth` + `verified` group. `routes/auth.php` and `routes/settings.php` come from the starter kit.
- `routes/api.php` holds the JSON API, registered in `bootstrap/app.php`. `/api/app/*` is public (update check); `/api/mobile/*` is for the Android app and uses Sanctum bearer tokens.
- `mobile/` is the Flutter Android app (see "Mobile app" below).
- Controllers are in `app/Http/Controllers`; admin ones live under `Admin/` and API ones under `Api/`.
- Models: `Ticket`, `TicketUpdate`, `TicketAttachment`, `Category`, `Trip`/`LocationPing` (old trip history only), `Office`, `User`, `AppRelease`.
- `app/Support`: `OfficeDirectory` (offices from DTRPayroll), `TicketNotifier`.
- `app/Notifications/*` are the database notifications, served by `NotificationController`.
- `config/helpdesk.php` holds backjob days and old-trip-ping retention.
- Pages are in `resources/js/pages/{tickets,tech,dispatch,reports,admin,settings,auth}`. Shared TS helpers and types (`fieldClass`, `formatDate`, `Paginated<T>`) are in `resources/js/lib/helpdesk.ts`.

## Roles and access
- `app/Enums/Role.php` defines requester (office staff), technician, dispatcher and admin. `isStaff()` is true for any role except requester.
- User helpers: `isAdmin()`, `canDispatch()` (admin or dispatcher), `isStaff()`, `isTechnician()`.
- **Only technicians take tickets:** accept (`TicketPolicy::accept`, both accept endpoints), be assigned (`TicketAssignmentController` validation, assign lists, Ticket Board strip) and see My Jobs (gate `technician`, shared prop `auth.is_technician`, app tab). Admins and dispatchers assign. Personnel-request (event) assignments still allow any IT staff.
- Gates in `AppServiceProvider`: `manage-users` (admin), `staff`, `dispatch`. Routes use `can:<gate>` middleware, and `/admin/*` is behind `can:manage-users`.
- `TicketPolicy` handles ticket-level checks.
- `HandleInertiaRequests` shares `auth.is_admin`, `auth.is_staff`, `auth.can_dispatch`, `flash.success` and `pool_count` with the frontend.

## Conventions
- **Admin CRUD** follows `Admin/UserController`:
  - validate inline with `$request->validate([...], [custom messages])`
  - finish with `to_route(...)` or `back()->with('success', ...)`; `components/FlashMessage.vue` shows the message
  - report non-field errors with `back()->withErrors(['delete' => ...])`
- **Index pages** use `paginate(20)->withQueryString()->through(fn ...)` to send plain arrays, rendered with `components/Pagination.vue`.
- **Uploads** go on the private `local` disk (`storage/app/private`) and are streamed back through a controller with `Storage::disk('local')->response()/download()`. `storage:link` has not been run, so don't rely on the `public` disk.
- **Vue forms** use `useForm`. File uploads use `form.post(url, { forceFormData: true })` (see `tickets/Create.vue`, `admin/AppReleases.vue`).
- **Pages** wrap in `AppLayout` with `breadcrumbs`, and use `ui/button`, `ui/input`, `ui/label` and `InputError`.
- **Design system** (look based on a Tailwind admin reference): tokens in `resources/css/app.css` (font Plus Jakarta Sans, brand teal-green `#187f65`, canvas `#f7f8f7`, dark sidebar `#14201c`, 5px radius). Use the shared classes instead of ad-hoc styles:
  - page title: `<PageHeader title description>` with an `#actions` slot (or `.page-title` / `.page-subtitle`)
  - cards: `.surface-card`; card headings: `.card-title`
  - tables: `<table class="data-table">` inside a `.surface-card`, toolbar (search/filters) at the top, `<Pagination>` in a `border-t p-3.5` footer
  - badges: `.badge-soft` + `.badge-success|warning|danger|info|primary|violet|accent|neutral` (`StatusBadge`, `PersonnelStatusBadge` use these)
  - inputs/selects: `ui/input` and `fieldClass` (grey fill, green focus ring); `ui/label` is small uppercase grey
  - buttons: `ui/button` (primary = green gradient with glow)
  - don't put `text-sidebar-foreground` on wrappers: the sidebar is dark, so page text would turn light grey
- **Sidebar:** `resources/js/components/AppSidebar.vue`. Admin links go in `dispatchNavItems` under `auth.is_admin`.
- **Migrations** are named `2026_11_17_0000NN_*.php`.

## Features
| Feature | Backend | Page(s) |
|---|---|---|
| Tickets, comments, status, attachments | `TicketController`, `TicketActionController` | `tickets/*` |
| New ticket office lock: office users (requesters) always file for their own `office_code` (`StoreTicketRequest::prepareForValidation`); the dropdown is locked (`officeLocked` web / `office_locked` in mobile meta). IT staff can pick any office. Same for personnel requests. | `StoreTicketRequest`, `StorePersonnelRequest` | `tickets/Create`, `personnel/Create` |
| Assignment (accept/release/assign) | `TicketAssignmentController` | `tickets/Show`, `tech/Jobs` |
| My Jobs (pool + my tickets) | `TechnicianController` | `tech/Jobs` |
| Ticket Board (dispatch): tickets + who took them, staff workload | `TicketBoardController` (`/dispatch/board`, tabs active/unassigned/acknowledged/on_hold/resolved_today, `?tech=`) | `dispatch/TicketBoard` |
| Reports and CSV export | `ReportController` | `reports/Index` |
| Users | `Admin/UserController` | `admin/Users`, `admin/UserForm` |
| Sign-up with Employee ID + OTP | `Auth/EmployeeSignupController`, `EmployeeSignup` | `auth/Signup` |
| Android APK releases | `Admin/AppReleaseController`, `Api/AppVersionController` | `admin/AppReleases` |
| Notifications | `NotificationController`, `app/Notifications` | header bell |
| Personnel requests (IT staff for events) | `PersonnelRequestController`, `PersonnelRequestActionController` | `personnel/{Index,Create,Show,Calendar}` |

## Sign-up (Employee ID + OTP)
`/register` no longer lets people pick an office. Users sign up with their **Employee ID** from `DTRPayroll.dbo.Employees`:
1. Enter Employee ID → `EmployeeSignup::find()` requires: active (`isActive`), no existing account (`users.employee_id`), a usable mobile in `ContactNumber`, and an office that exists in `Office` (`OfficeCode2`, falling back to `OfficeCode` when blank or unknown).
2. A 6-digit code is sent to that phone (`sendCode()`; hashed in the cache, 5 min expiry, 5 wrong tries, 60 s resend wait, 5 sends/hour).
3. Verify the code → choose username, password, optional email.
4. Account is created as a requester with **name, office and phone from payroll** (form values are ignored), then redirect to `/login?username=...`.

**Code:** `app/Models/Employee.php` (read-only, selects only `Employee::COLUMNS`), `app/Services/EmployeeSignup.php`, `Auth/EmployeeSignupController.php` (progress in session key `signup`), page `auth/Signup.vue`. Routes `register`, `register.lookup|resend|verify|restart|store`.

**OTP delivery:** `App\Contracts\OtpSender`, bound in `AppServiceProvider` by `config('helpdesk.otp.driver')`. Only `preview` exists: nothing is sent and the page shows the code in a browser alert. To go live, add an SMS sender class and bind it (env `HELPDESK_OTP_DRIVER`).

**DB:** the `helpdesk_reader` login needs `SELECT` on `DTRPayroll.dbo.Office` and `dbo.Employees`. `users.employee_id` has a filtered unique index on SQL Server.

**Tests:** `tests/Feature/Auth/RegistrationTest.php` (the test base fakes `Employees` in sqlite; helper `payrollEmployee()`).

## Ticket workflow (statuses)
```
Submitted --accept/assign--> Acknowledged --resolve--> Resolved (final)
                                 |    ^
                   put on hold   v    |  "Item arrived" (office) / Resume (IT)
                               On Hold
Cancelled: the office withdraws a ticket while it is still Submitted.
```
The values are defined in `app/Enums/TicketStatus.php`: `submitted`, `acknowledged`, `on_hold`, `resolved`, `cancelled`.

- **Acknowledged** means a technician has taken it and is coming. Accept and assign both set it.
- **Release** sends a ticket back to Submitted, in the pool. The pool is unassigned + Submitted.
- **Work actions** use `PATCH tickets/{t}/status` (`UpdateTicketStatusRequest`), applied by `TicketWorkflow::applyStatus()`:
  - `on_hold`, from Acknowledged: `note` (reason) is required.
  - `acknowledged`, from On Hold (resume): note optional.
  - `resolved`, from either: `findings` (issue found) and `solution` are required. They are stored on `tickets.findings` / `tickets.solution` and shown to the office.
- **Item arrived:** `POST tickets/{t}/item-arrived` (`TicketPolicy::itemArrived`). The requester or a dispatcher moves On Hold → Acknowledged, and the technician is notified.
- **Resolved is final:** no comments or status changes afterwards. There is no Closed status and no confirm/reopen step. If the problem comes back, use a backjob.
- **Removed:** GPS trip tracking (En Route / On Site, Start trip, arrival geofence). The `trips` / `location_pings` tables remain only as history.
- **Also removed (2026-11-19):** the on-duty toggle, on-duty GPS and the Live Map. Migration `2026_11_19_000004_remove_duty_tracking` dropped `users.on_duty` and `last_*` position columns. `/dispatch/map` redirects to `/dispatch/board`.
- **Also removed:** office map pins (Admin → Office Locations, "Directions to the office"). Migration `2026_11_19_000005_drop_office_locations_table`; Leaflet was uninstalled. "Taken by" uses `tickets.assigned_tech_id`, `accepted_at` and `assignment_source` (`dispatcher` = assigned, otherwise accepted).
- **Data migration:** `2026_11_19_000003_simplify_ticket_statuses` mapped old statuses: assigned / en_route / on_site / in_progress → acknowledged (submitted if unassigned), and closed → resolved.

## Backjobs (re-repair of a resolved ticket)
Use this when a repaired item breaks again after the ticket was **resolved**.

**Who and when:** the requester (or a dispatcher) can request a backjob within `config('helpdesk.backjob_days')` days of `resolved_at` (default 7, env `HELPDESK_BACKJOB_DAYS`). Only one open backjob is allowed per ticket. These rules are in `TicketPolicy::backjob`.

**What happens:** `TicketWorkflow::backjob()` creates a **new** ticket:
- `backjob_of_id` points to the original; subject is "Backjob: …"; status Submitted, in the open pool
- office, category, asset tag and priority are copied from the original
- the original stays resolved, with a `backjob` timeline entry

**Notifications:** `TicketNotifier::backjob` tells dispatchers, technicians with the matching skill, and the original technician.

**Model:** `Ticket::backjobOf()`, `backjobs()`, `isBackjob()`, `backjobDeadline()`. JSON fields come from `TicketController::backjobInfo()`, used by both the web page and the mobile presenter.

**Endpoints:**
- web: `POST tickets/{ticket}/backjob` (validated by `BackjobRequest`: reason + up to 5 photos)
- mobile: `POST /api/mobile/tickets/{ticket}/backjob`
- the ticket lists support the `status=backjob` filter

**Reports:**
- backjobs are counted against the original ticket's technician
- `summary.backjobs` and `summary.backjob_percent` (backjobs ÷ resolved), plus `backjobs` / `backjob_percent` per technician
- the CSV gains a "Backjob of" column

**Tests:** `tests/Feature/BackjobTest.php`.

## Personnel requests
Offices request IT personnel to assist at events (seminars, meetings, trainings).

**Workflow:**
1. An office submits: `pending`.
2. A dispatcher or admin approves (`approved`) or declines (`declined`; a reason is required).
3. The dispatcher assigns one or more IT staff: `assigned`. Removing everyone sends it back to `approved`.
4. Assigned staff (or a dispatcher) mark it `completed`.
5. The requester or a dispatcher can `cancel` before `starts_at`.

**Code:**
- **Tables:** `personnel_requests` (route key `request_no` = `PR-YYYY-NNNNN`, set in `PersonnelRequest::booted`), `personnel_request_assignments` (pivot), and `personnel_request_updates` (timeline, like `ticket_updates`).
- **Rules:** `app/Policies/PersonnelRequestPolicy.php` (view, comment, decide, assign, complete, cancel).
- **Logic:** `app/Services/PersonnelRequestWorkflow.php` (create, approve, decline, assign, complete, cancel, comment, `staffWithConflicts`), shared by web and mobile.
- **JSON shape:** `app/Support/PersonnelRequestPresenter.php`, used by both the Vue pages and the API. Pass the memo route name: `personnel-requests.memo` (web) or `api.mobile.personnel.memo` (API).
- **Form choices:** event types, roles and equipment keys live in `app/Support/PersonnelRequestOptions.php`. Only keys are stored; labels are shown.

**Schedule conflicts:** `staffWithConflicts()` lists, for each staff member, any other approved or assigned event that overlaps. The UI warns; it never blocks.

**List tabs:** `PersonnelRequest::scopeInTab()` defines the tabs:
- `active`, `pending`, `assigned`, `upcoming`, `past`, `all`
- per-role tab sets come from `tabsFor()`, the default from `defaultTab()`

**Notifications:** `app/Notifications/PersonnelRequest*.php` and `PersonnelAssigned.php`. The data carries `request_no` and `url`, so the bell and the app open the request.

**Sidebar:**
- "Personnel Requests" for everyone, with a pending badge for dispatchers via the shared prop `personnel_pending_count`
- "Event Calendar" for staff (`/personnel-requests/calendar?month=YYYY-MM`)

**Tests:** `tests/Feature/PersonnelRequestTest.php`, `tests/Feature/MobilePersonnelApiTest.php`.

## Mobile app (`/mobile`, Flutter)
**One app for everyone.** After login, the role decides the tabs:

| User | Tabs |
|---|---|
| Office staff (`is_staff=false`) | My Tickets · Requests · Alerts · Profile |
| Technician | My Jobs · Tickets · Requests · Alerts · Profile |
| Dispatcher, admin | Tickets · Requests · Alerts · Profile (no My Jobs; they assign, they don't take tickets) |

The Requests tab covers personnel requests: `requests_screen`, `new_request_screen`, and `request_detail_screen` (which has the assign bottom sheet with conflict warnings).

**Server URL:** set in `mobile/lib/config.dart` (`kBaseUrl`), or override at build time with `--dart-define=API_BASE_URL=...`. Phones can't resolve `it-helpdesk.test`, so use the LAN IP or the real domain.

**Code layout** (`mobile/lib`):
- `api/api_client.dart`: HTTP client with bearer token and Laravel 422 field errors
- `api/helpdesk_api.dart`: one method per endpoint
- `state/session.dart`: login/restore/logout; the token is kept in secure storage
- `services/update_checker.dart`: calls `/api/app/version` with the app's build number; if there's an update, opens `download_url` in the browser
- `theme.dart`: app theme matching the website (Plus Jakarta Sans bundled in `assets/fonts`, OFL; brand `#187f65`, grey-filled inputs, 5px corners, soft `Pill` badges). Use `AppColors` instead of hard-coded colours.
- `screens/*`: login, home_shell (role tabs), jobs, tickets, ticket_detail (actions shown from the `can` flags), new_ticket (with photos), notifications, profile

**Build and test:**
```
cd mobile
flutter analyze && flutter test
flutter build apk --release
```
The APK is written to `build/app/outputs/flutter-apk/app-release.apk`. It is signed with the debug key for now; add a real keystore before wide rollout.

**Releasing a new version:**
1. Bump `version: X.Y.Z+N` in `mobile/pubspec.yaml`. `N` is the versionCode.
2. Build the APK.
3. Upload it in Admin → Android App with the same name `X.Y.Z` and code `N`.

**Backend for the app:** `routes/api.php` → `/api/mobile/*`, served by `app/Http/Controllers/Api/Mobile/*`.
- **Auth:** Sanctum personal access tokens. `POST /api/mobile/login` with `{username, password}` returns `{token, user}`.
- **Responses:** JSON is shaped by `app/Support/MobileTicketPresenter.php`. Every ticket action returns `{message, ticket}`, so the app redraws from that one response.
- **Shared logic:** ticket actions go through `app/Services/TicketWorkflow.php` (create, comment, transition, applyStatus/resolve, itemArrived, accept, release, backjob), which the web controllers use too. Change behaviour there, not in the controllers.
- **Tests:** `tests/Feature/MobileApiTest.php`.

## Android app updates
- **Storage:** releases live in the `app_releases` table. Files are at `storage/app/private/app-releases/`.
- **Comparing versions:** compare by `version_code` (an integer that matches Android `versionCode`). `version_name` is display-only. Each upload's `version_code` must be higher than every existing one.

**Admin page:** `/admin/app-releases` (sidebar → "Android App"). You can:
- upload an `.apk` (max 200 MB) with a version name, version code, notes and a "mandatory" flag
- download builds
- delete builds

**Public API** (no auth, `throttle:60,1`):
- **`GET /api/app/version?version_code=N`** returns:
  ```json
  {
    "latest_version_name": "1.1.0",
    "latest_version_code": 2,
    "current_version_code": 1,
    "update_available": true,
    "mandatory": false,
    "release_notes": "...",
    "size": 123,
    "sha256": "...",
    "released_at": "...",
    "download_url": "https://host/api/app/download/2"
  }
  ```
  - `mandatory` is true if **any** release newer than `N` is mandatory.
  - If no release exists, it returns 404 with `{ "update_available": false }`.
- **`GET /api/app/download/{versionCode}`** streams the APK (`application/vnd.android.package-archive`).

**Android side:**
1. Call the version endpoint with `BuildConfig.VERSION_CODE`.
2. If `update_available` is true, prompt the user, and block the app if `mandatory` is true.
3. Download `download_url`, verify the `sha256`, and install through a `FileProvider` (requires the `REQUEST_INSTALL_PACKAGES` permission).

**Tests:** `tests/Feature/Admin/AppReleaseTest.php`.
