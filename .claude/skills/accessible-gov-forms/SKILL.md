---
name: accessible-gov-forms
description: Checklist for accessible, plain-language, mobile-first public forms and pages (WCAG 2.1 AA). Use when designing or building any citizen-facing screen.
---

# Accessible government forms

## Structure
- One `<label>` per input, linked with `for`/`id`. Placeholders are hints only, never labels.
- Group related fields with `<fieldset>` and `<legend>`. Mark required fields clearly and say how many steps a long form has.
- Use correct input types (`email`, `tel`, `date`) and `autocomplete` attributes.
- Buttons say what they do ("Submit request"), not "OK".

## Errors
- Show an error summary at the top (focus moves to it) plus a message next to each field.
- Say what to fix in plain words: "Enter your mobile number, for example 0917 123 4567", not "Invalid input".
- Never rely on color alone; add an icon or text.

## Visual
- Body text at least 16px; contrast at least 4.5:1 (3:1 for large text).
- Visible keyboard focus outline on every interactive element.
- Touch targets at least 44x44px; layout works at 320px width with no horizontal scroll.

## Behavior
- Everything works by keyboard only (Tab order follows reading order).
- Avoid timeouts that lose data; save progress or warn before expiry.
- Provide text alternatives for images; avoid text inside images.
- Keep pages light: no large hero images or heavy libraries on public pages (slow connections).

## Language
- Short sentences, everyday words, one idea per sentence. Explain abbreviations once.
- If a second language is required, keep all UI strings in language files, not hard-coded.

## Quick checks
Tab through the page without a mouse, zoom to 200%, test at 320px, and run Lighthouse accessibility or axe.
