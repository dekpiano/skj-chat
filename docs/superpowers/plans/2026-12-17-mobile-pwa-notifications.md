# SKJ Mobile PWA and Notifications Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Make the authenticated staff console installable as a mobile-first PWA and notify only signed-in staff about new visitor messages.

**Architecture:** Keep the existing CodeIgniter 4 root front controller and authenticated session model. Add a root-scoped service worker/manifest, responsive staff UI controls, and authenticated endpoints/storage for browser push subscriptions; send notifications only for new visitor messages.

**Tech Stack:** CodeIgniter 4, PHP, MySQL, Web App Manifest, Service Worker, Web Push.

**Spec:** Approved in chat: PWA for staff and notifications exclusively for logged-in users.

## Global Constraints
- Keep the root `index.php` front controller and `/var/www/html` document root.
- Require `checkAuth()` on all subscription endpoints and associate subscriptions with `$this->currentAgent`.
- Preserve SKJ pink/blue tokens, K2D Thai typography, and mobile safe-area support.
- Do not ask for notification permission automatically; request only after an explicit staff action.

## Review Focus
- Anonymous subscription attempts are rejected; subscriptions cannot be registered for another agent.
- VAPID configuration absence is surfaced without breaking chat messages.
- Only visitor messages produce staff push notifications, not bot or staff messages.
- Worker remains root-scoped with correct deployment asset paths.
- Mobile layout remains usable with safe-area insets and keyboard.

### Task 1: PWA shell and mobile entry
**Files:** `public/manifest.webmanifest`, `public/service-worker.js`, `app/Views/layout/main.php`, `public/assets/images/` icons.

### Task 2: Authenticated push subscription lifecycle
**Files:** new migration/table, explicit routes, authenticated controller, `.env.example`, Composer Web Push dependency.

### Task 3: Push on visitor messages and mobile UX
**Files:** message intake path in `WidgetApi`, staff layout/desk CSS and JavaScript, opt-in controls.

### Task 4: Verify deploy/config requirements
Check PHP syntax, route/migration consistency, manifest paths, and document VAPID key setup and HTTPS requirement.
