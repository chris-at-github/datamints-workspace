# Frontend Login

## Context & Goal
The API can sign users in, but the frontend cannot. Without a login it only reaches `/api/health`, so every later feature is blocked. This feature adds the login page, protects all pages, shows the signed-in user with a sign-out, and lets users store their Odoo API key.

The reference project `datamints-coworker` has no login, so nothing is taken over from it.

## Non-Goals
- Timesheet and tickets. The timesheet is postponed, because the version in the coworker works well.
- Deleting a stored Odoo key, there is no endpoint for it. A key can be replaced.
- Signing in again in a dialog above the page. Unsaved input is lost when the session expires; this is worth another look with larger forms.
- Workspace API keys, roles, two-factor authentication and single sign-on.
- Changing profile data, it comes from Odoo.

## Acceptance Criteria
- Valid Odoo credentials lead into the app, and the user stays signed in after a reload.
- Wrong credentials, portal users, two-factor accounts, too many attempts and an unreachable Odoo each show their own message.
- Without a login every protected page leads to the login.
- After signing out, the back button shows no protected content either.
- The Odoo key can be stored, replaced and checked. Invalid keys and keys of other users are rejected with their own message.
- The login can be used with the keyboard and at 375 px.
- Lint, tests and build pass without errors.

## Pages
| Path | Access | Content |
| --- | --- | --- |
| `/login` | public | Narrow panel without sidebar |
| `/` | signed in | Existing start page |
| `/settings` | signed in | Profile and Odoo API key |
| `/components` | public | Development only, as before |

## Open Decisions
All points are decided, nothing is open.

- **One feature, one commit per section:** login, sign-out and settings belong together, because a user without a key cannot do anything with Odoo.
- **Missing login in the API:** the 401 of protected endpoints gets the stable code `not_authenticated`. So far it had none, and the frontend must not tell errors apart by text.
- **Protection by a layout route:** all protected pages are children of one route that loads the profile. Its error boundary turns `not_authenticated` from any loader or action into a redirect, so a new page cannot forget it. A check in every loader was rejected for that reason, client middleware because every page would have to wait for the profile first. The profile is loaded with every change of the page, at the same time as the page data, so pages without protected data notice an expired session too.
- **Page after the login:** the requested path is kept in the history state instead of the URL. A crafted link cannot set it, so it cannot lead to a foreign site.
- **Expired session:** redirect to the login with "Your session has expired." The hint only appears if the user was signed in since the page was loaded; after a reload the browser cannot tell an expired session from a missing one.
- **Forms:** React Router actions with `useFetcher`. They cover the pending state and reload the profile after a change. A form library was rejected as unnecessary for three fields.
- **Missing or rejected key:** a notice with a link on every page except the settings, which show the state themselves. Nobody is forced to store a key.
- **Connection check:** only on request, so opening the settings does not call Odoo.
- **User menu:** at the bottom of the sidebar with "Settings" and "Sign out". `Navigation` gets a button variant for it.
- **Live system:** there is no Odoo test instance. Browser tests run against a fake API; the first real login is done by the user.
- **Odoo ticket:** Claude has no access to the ticket from here. The user gets a finished text to paste with the completion.

## Checklist

### 1. API
- [x] Answer a missing login with the code `not_authenticated`, with a functional test

### 2. Login
- [x] Add the profile, session and error message helpers with unit tests
- [x] Add the login page with its own message per error
- [x] Protect all pages through the layout route, including return path and expired session
- [x] Test redirect, return path, expired session and error messages

### 3. User menu
- [x] Add the button variant of `Navigation` and show it on the component page
- [x] Add the user menu with settings and sign-out, with tests

### 4. Settings
- [x] Add the settings page with profile, key form and connection check, with tests
- [x] Add the notice for a missing or rejected key

### 5. Completion
- [x] Check all pages in the browser at 375 px and 1200 px and with the keyboard
- [x] Update guides and design documentation
- [x] Run lint, tests and build
- [x] Write the ticket text for the user to paste
