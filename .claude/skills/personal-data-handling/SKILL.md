---
name: personal-data-handling
description: Rules for collecting, storing, showing and exporting citizens' personal data in a Laravel system. Use when designing tables with personal data, building exports, or reviewing privacy.
---

# Personal data handling

This is a technical checklist, not legal advice. Confirm the applicable law and agency policy with the human; do not assume a jurisdiction.

## Collect less
- For every field ask: is it needed for the service? If not, remove it.
- Mark each personal field in the architecture document (name, address, contact, ID numbers, birth date, anything sensitive).

## Store safely
- Encrypt especially sensitive fields at rest using Laravel's `encrypted` cast, and remember encrypted columns cannot be searched directly (use a separate hashed lookup column if search is needed).
- Store uploads outside `public/`, serve through an authorized controller, validate type and size, and rename files.
- Never put personal data in logs, error messages, URLs or query strings.
- Use fake data in seeders, tests and screenshots.

## Show carefully
- Mask by default (for example show only the last 4 characters of an ID) and reveal only to roles that need it; log each reveal.
- Authorize at record level, not only by page, to prevent one citizen from viewing another's record (check IDOR).

## Export and share
- Exports require a specific permission, are audit logged, and exclude fields not needed for the purpose.
- Do not send personal data to third-party services without the human's explicit approval.

## Keep and delete
- Define a retention period per record type with the human, and provide a way to anonymize or delete after it.
- Backups follow the same retention and are access-restricted.

## Citizens' rights
- Provide a privacy notice where data is collected and a contact for access or correction requests, worded as the agency's policy requires.
