# AGENTS.md — iPad Survey

Laravel app for a workshop survey that runs on iPads in kiosk mode, plus an admin side to manage the iPads and view the answers. School project (MBO 4 Software Development, Firda).

## Stack
- Laravel 13, PHP 8.4+
- Blade + Alpine.js + Tailwind, built with Vite
- SQLite (`database/database.sqlite`)
- Breeze for login (email + password)
- OpenSpout for the Excel export

## Running locally
All commands run from `iPad-Survey/`.

```sh
composer setup        # first time: install, .env, key, migrate, build
composer dev          # server + queue + vite
php artisan migrate   # after pulling new migrations
npm run build         # after changing CSS/JS
```

Note: `php artisan serve` always uses `database/database.sqlite`, even if `DB_DATABASE` is exported in your shell.
If the styles look old, delete `public/hot` and run `npm run build` again.

## Tests (run before every PR)
```sh
composer test                 # PHP tests (PHPUnit)
node --test tests/js/*.test.js # JS tests
npm run build                 # must succeed
```

## Parts of the app
- **Kiosk** (`/`, `/pair`, `/survey`): an attendee gets the iPad's code from Marcel or the admin. Entering that code on the iPad opens the survey for that iPad instance. Answers that can't be sent are parked in the browser and resent later.
- **View answers** (`/bekijk-antwoorden`): after the survey, the attendee with that same code can see the answers of that iPad. The admin doesn't have to be there. The page is reachable without logging in, but only with the code.
- **Admin** (login required): manage iPad instances (`/ipad-instances`), workshop archive (`/workshop-archive`), answers and Excel export (`/responses`).

## House rules
- All UI text and error messages are in **Dutch**. The app locale is `nl` (`lang/nl`).
- **Workshops**: one shared catalog (`workshops` table, unique names, case-insensitive). Each iPad instance links to workshops by `workshop_id`.
- **Archive, don't delete**: workshops are never hard-deleted. Unchecking a workshop only unlinks it from that one instance.
- An iPad instance needs **at least 1 workshop**. Block saving with 0.
- Answer options belong to each iPad instance, with **min 2 and max 5**. Header text (Koptekst) and question text (Vraagtekst) stay.
- Names made of spaces only are rejected.
- GET requests must never write to the database.
- Fonts are self-hosted (`resources/fonts/`), so don't add Google Fonts or any other CDN. The app has to work offline.
- Every schema change goes in a new migration. Never edit old migrations.

## Git
- Work on a feature branch, then open a PR into `agent-test`. `agent-test` is merged into `main` later.
- Never commit `.env` or secrets.
- Documentation (FO, TO, project plan) lives in `Documentation/` in the repo root.
