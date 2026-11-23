---
name: deployment-checklist
description: Pre-deployment and go-live checklist for a Laravel + Vue system on a VPS or shared hosting. Use when preparing deployment notes. Prepare only; a human performs the deployment.
---

# Deployment checklist (prepare, never execute)

## Before go-live
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, new `APP_KEY`, no real secrets committed
- [ ] HTTPS enforced; secure and httpOnly session cookies; `SESSION_SECURE_COOKIE=true`
- [ ] Database user has only the privileges the app needs; strong unique passwords
- [ ] `composer install --no-dev --optimize-autoloader`, `npm run build`
- [ ] `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`, `storage:link`
- [ ] Writable only: `storage/` and `bootstrap/cache/`; web root points to `public/`; `.env` and dotfiles are not served
- [ ] Default and seeded accounts removed or changed; first admin created securely
- [ ] Email/SMS credentials configured; test messages sent
- [ ] Security headers set (HSTS, X-Content-Type-Options, frame protection, a sensible CSP)
- [ ] Rate limiting on login and public forms; CAPTCHA considered for public submissions

## Backups
- [ ] Daily database dump and file backup, stored off the server, with retention agreed
- [ ] A restore was tested on a separate machine and the time it took was written down

## Monitoring
- [ ] Error log location known and rotated; disk space alert; uptime check on the main page

## After go-live
- [ ] Smoke test each role's main flow; check the audit log records them
- [ ] Rollback plan written: previous release, database backup taken just before migration

The deployment itself is done by a human. List anything that could not be verified.
