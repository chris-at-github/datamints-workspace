# Backend Scaffold

## Context & Goal
Set up a running Symfony application in `backend/` inside DDEV, including database access, quality tools and tests. It is the base for all later features.

## Non-Goals
- Business features such as timesheet or tickets.
- Authentication. It is clarified with the first auth feature; until then the application stays local.
- Frontend setup.

## Acceptance Criteria
- A fresh clone works with `ddev start`, `ddev composer install` and the migrations. The backend then responds at the DDEV URL.
- `ddev composer lint` and `ddev composer test` pass without findings.
- Doctrine connects to MariaDB, migrations run, and tests use a separate test database.

## Open Decisions
- **Versions:** PHP 8.4 and MariaDB 11.8, the DDEV defaults. The production server is not fixed yet; DDEV has to be aligned once it is.
- **Symfony:** current 8.x instead of 7.4 LTS, accepting a minor update roughly every six months.
- **API:** custom controllers instead of API Platform, for control and learning value.
- **API errors:** every error below `/api` is returned as Problem Details JSON (RFC 9457), so the frontend needs a single error handler.
- **API documentation:** OpenAPI through NelmioApiDocBundle. Compatibility with the installed Symfony version has to be checked first.
- **PHPStan:** level 8. Level max would add effort for untyped JSON from external APIs such as Odoo.
- **API errors, implementation:** Symfony 8.2 already renders Problem Details for JSON requests. A listener only forces the JSON format below `/api`, so no custom error renderer is needed.
- **Test database:** the DDEV database user may only access `db`. A DDEV `post-start` hook creates `db_test` and grants access.
- **API documentation routes:** only registered in dev and test, because the API has no authentication yet.
- **Generated files:** `config/reference.php` and `config/schema.json` are ignored, since Symfony regenerates them. The generated `AGENTS.md` is removed, `CLAUDE.md` is the only source for working rules.

## Checklist
- [x] Configure DDEV (PHP, MariaDB, docroot and Composer root in `backend/`)
- [x] Create the Symfony skeleton in `backend/`
- [x] Remove a generated `backend/.editorconfig`, if present, in favour of the root file
- [x] Set up Doctrine, migrations and the test database
- [x] Set up PHPStan, PHP-CS-Fixer and Rector with the `lint` and `lint:fix` scripts
- [x] Set up PHPUnit with the `test` script
- [x] Return errors below `/api` as Problem Details, with tests
- [x] Add `GET /api/health` covering application and database, with a functional test
- [x] Add the OpenAPI documentation
- [x] Add the quick start to `README.md` and remove the "not set up yet" note from `CLAUDE.md`
- [x] Verify the setup from a fresh clone
