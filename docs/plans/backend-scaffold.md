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

## Checklist
- [ ] Configure DDEV (PHP, MariaDB, docroot and Composer root in `backend/`)
- [ ] Create the Symfony skeleton in `backend/`
- [ ] Remove a generated `backend/.editorconfig`, if present, in favour of the root file
- [ ] Set up Doctrine, migrations and the test database
- [ ] Set up PHPStan, PHP-CS-Fixer and Rector with the `lint` and `lint:fix` scripts
- [ ] Set up PHPUnit with the `test` script
- [ ] Return errors below `/api` as Problem Details, with tests
- [ ] Add `GET /api/health` covering application and database, with a functional test
- [ ] Add the OpenAPI documentation
- [ ] Add the quick start to `README.md` and remove the "not set up yet" note from `CLAUDE.md`
- [ ] Verify the setup from a fresh clone
