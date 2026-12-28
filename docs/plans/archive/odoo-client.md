# Odoo Client

## Context & Goal
Timesheet, tickets and login will all talk to Odoo. This package adds the shared base: a small Symfony client for the Odoo 19 External JSON-2 API that acts for one given user, and a console command that checks the connection.

Compared with the reference project `datamints-coworker` (`src/lib/odoo-client.ts`):

- **Kept:** the JSON-2 protocol, sending the user's language and time zone with every call, hiding the server traceback of Odoo errors.
- **Changed:** the API key is passed in per client instead of being read from the environment, and the user context is remembered per client instead of per server process. The co-worker has one user, the workspace has a team.
- **Left out:** `ODOO_DATABASE`, because the server finds its database without it.

## Non-Goals
- Login, sessions and storage of API keys per user.
- An API endpoint for the connection check.
- Tickets, timesheet lines, attendance and the employee of a user.

## Acceptance Criteria
- `app:odoo:check` shows user id, language and time zone with a valid key.
- Missing configuration, an invalid key and an unreachable Odoo each result in their own understandable message and a failure exit code.
- Two clients with different keys do not mix user data.
- The key appears neither in output nor in error messages or logs.
- Unit tests run without a real Odoo, `lint` and `test` pass.

## Open Decisions
- **Role of the Odoo key:** it only connects Symfony with Odoo and is never sent to a client. Clients authenticate against Symfony with a session or an API key of the workspace; the details belong to the login feature.
- **Connection check:** a console command, because an endpoint without login would let anyone use the configured key. An endpoint for the signed-in user makes sense with the login, so the frontend can report an expired key. It can reuse the client.
- **Key until the login exists:** `ODOO_API_KEY` in `backend/.env.local`, read by the check command only.
- **No default for `ODOO_URL`:** it is empty in `.env`, so nothing reaches the live system without deliberate local configuration. The test environment uses the reserved host `odoo.test`.
- **HTTP library:** `symfony/http-client`, it fits the framework and ships test doubles. Guzzle was rejected as an extra library without a benefit.
- **HTTPS only, no redirects:** the key must not leave over an unencrypted connection or to another host.
- **Time limit, no retry:** repeating a write could create duplicate timesheet lines later.
- **Live system:** there is no Odoo test instance. The user approves exactly what is sent before a live test.

## Checklist
- [x] Add `symfony/http-client` and the environment variables
- [x] Add the client, its factory and the exceptions with unit tests
- [x] Add `app:odoo:check` with a functional test
- [x] Add the guide `docs/guides/odoo.md` and the command to `CLAUDE.md`
- [x] Run the live check after approval by the user
