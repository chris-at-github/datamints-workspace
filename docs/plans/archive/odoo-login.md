# Odoo Login

## Context & Goal
The API becomes a tool for a team, so it has to know who is using it. Users sign in with their Odoo user name and password; Odoo decides whether they are valid. Afterwards the web app is identified by a session. For calls to Odoo each user stores their own Odoo API key once, because the Odoo JSON-2 API does not accept passwords.

The reference project `datamints-coworker` has no login and one shared key, so nothing is taken over from it.

## Non-Goals
- Login page and settings page, they follow with the frontend.
- Workspace API keys for programs such as an MCP server. They will be needed later; users are meant to create them on their settings page. The Odoo key in the database already prepares this.
- Roles and permissions, tickets, timesheet lines.
- Two-factor authentication and single sign-on, nobody in the team uses them for Odoo at the moment.

## Acceptance Criteria
- Valid Odoo credentials sign in. `GET /api/me` returns id, name, email, language, time zone and whether a valid key is stored.
- Wrong credentials, portal users and an unreachable Odoo each result in their own message.
- An invalid key and the key of another user are rejected.
- Without a login every endpoint answers 401, except login, `/api/health` and the API documentation in development.
- The session is invalid after the logout.
- The password is neither stored nor logged. The key is only stored encrypted and appears in no response and no log.
- Two users only see their own data.
- Tests run without a real Odoo, `lint` and `test` pass.

## Endpoints
| Endpoint | Purpose |
| --- | --- |
| `POST /api/login` | Sign in with `username` and `password`, returns the profile |
| `POST /api/logout` | End the session |
| `GET /api/me` | Profile of the signed-in user |
| `PUT /api/me/odoo-key` | Check and store the Odoo API key, returns the profile |
| `GET /api/odoo/status` | Check the stored key against Odoo |

## Open Decisions
- **Password check:** `/web/session/authenticate`, the login of the Odoo web client. The Odoo session it opens is ended right away. It needs the database name, so `ODOO_DATABASE` is added after all. The public database list of the server is disabled.
- **Two-factor authentication:** Odoo is expected to answer without a user id. This is reported as its own error.
- **Session instead of JWT:** scripts cannot read the cookie and a logout takes effect immediately. The cookie is `HttpOnly`, `Secure` and `SameSite=Strict`, which also covers CSRF as long as frontend and API share a domain.
- **Session length:** 7 days without activity, enforced by the application, because PHP only cleans up old sessions at random. A rejected Odoo key does not end the session, it only asks for a new key.
- **Key encryption:** libsodium (XChaCha20-Poly1305) with its own `ODOO_KEY_ENCRYPTION_KEY`. The Odoo user id is authenticated with it, so an encrypted key copied to another user cannot be decrypted. `APP_SECRET` was rejected, because it has other purposes and its development value is in Git.
- **Email:** the password login does not return it. It is read when the key is stored and is `null` until then.
- **Error codes:** errors carry a stable `code` besides the English `detail`, so the frontend can show its own texts.
- **Brute force:** 5 attempts per minute for a user name and address, checked before Odoo is called.
- **Live system:** approved calls are `/web/session/authenticate`, `/web/session/destroy`, `res.users/context_get` and `res.users/read` for the own user.

## Checklist
- [x] Add the user entity, its migration and the key encryption
- [x] Add the password check against Odoo
- [x] Add session login, logout and access protection
- [x] Add the endpoints for profile, key and connection status
- [x] Extend the guide `docs/guides/odoo.md` and `CLAUDE.md`
- [x] Run the live check with the user
