# Frontend Foundation

## Context & Goal
The workspace has a backend with a REST API but no user interface. This feature sets up the frontend in `frontend/` as its own React application and brings over the design, the general components and the frontend rules of `datamints-coworker`. It is the base for the login and all later features.

| Area | Coworker | Here |
| --- | --- | --- |
| Design tokens, themes, global styles, cascade layers | `src/styles/` | taken over |
| CSS Modules, BEM names, Base UI wrappers | `src/components/` | taken over |
| Links, routing, page titles | Next.js | changed to React Router |
| Font DM Sans | `next/font/local` | changed to `@font-face` with the same files |
| Data access | Route handlers and Prisma in the same app | changed to an API client for the Symfony backend |
| ESLint | `eslint-config-next` | changed to single plugins with comparable rules |
| Component page | `/prototype/components`, also in production | changed, development only |
| Tests | none | added |

## Non-Goals
- Login and settings pages. The login should be the next feature, because the API only offers `/api/health` without one.
- Timesheet, Ticket Forge and Ticket Access, including their modules and navigation entries.
- Web app features (manifest, service worker, installation). An installable app without offline editing is planned for later.
- Dark mode. The `dark` theme is only used for single areas, as in the coworker.
- Production hosting and deployment.
- Changes to the backend or to the coworker.

## Acceptance Criteria
- The frontend starts in DDEV with its own URL, and the build produces static files.
- The start page shows the API status, also when the backend is not reachable.
- All adopted components are on the component page, which is missing from the production build.
- The components look like in the coworker at 375 px and 1200 px.
- Dialog, menu, popover and tabs can be used with the keyboard.
- Lint, type check, tests and build run without errors.

## Components
**Adopted now (37):** ActionBar, Alert, AlertDialog, BackLink, Button, Card, CardList, Checkbox, Choice, Collapsible, DataTable, DetailHeader, Dialog, EmptyState, Field, Icon, Indicator, InlineBar, ListRow, ListSection, Live, Loading, Menu, MetaList, Navigation, Notice, PageHeader, Panel, Popover, Section, Segmented, Status, Tabs, Tag, Time, Toast, Tooltip.

**Later, with their feature (9):** Composer, EmailPreview, FileList, OptionList, Picker, RecipientList, Ticket, TicketBadge, TicketSelect.

**Dropped (2):** Logo and ToggleGroup, the coworker does not use them.

None of the adopted components imports one of the others.

## Open Decisions
All points are decided, nothing is open.

- **React Router in framework mode with `ssr: false`:** the build is a set of static files, which fits a separate frontend and a later web app. Data mode was rejected, because route types, code splitting and the build setup would have to be built by hand. Server rendering was rejected, because it needs a Node.js server in production.
- **Same domain, separate applications:** the dev server has its own port and forwards `/api` to Symfony. In production both share a domain. The session cookie is `SameSite=Strict` and also covers CSRF, which only works this way. A subdomain with CORS was rejected as extra configuration without a benefit.
- **Static hosting:** the production server has to answer unknown paths with `index.html`, otherwise reloading a sub page fails. This belongs to the deployment and goes into the guide.
- **Folder `frontend/src/` and alias `@/`:** React Router uses `app/` by default. `src/` keeps the paths of the coworker, so components can be moved over with few changes.
- **Versions:** TypeScript 6, because `typescript-eslint` does not support 7 yet, and ESLint 9, because `eslint-plugin-jsx-a11y` does not support 10 yet. Everything else uses the current version.
- **ESLint rules:** `typescript-eslint`, React Hooks and `jsx-a11y`. Stylelint keeps the configuration of the coworker, including the BEM pattern. There is no formatter, `.editorconfig` applies.
- **API client:** a small wrapper around `fetch` that turns Problem Details into an error with the stable `code`, and network failures into an error of their own. A query library such as TanStack Query was rejected for now, because route loaders are enough for one request. `/api/health` answers 503 with its normal body, so the client must not lose it.
- **API types:** written by hand. Generating them from the OpenAPI documentation is worth another look once there are more endpoints; `openapi-typescript` currently requires TypeScript 5.
- **Component page:** an own page at `/components`, registered only in development. Storybook was rejected, because it adds a second build setup. The adopted components missing on the coworker page (Card, InlineBar, Time, Tooltip) are added.
- **Tests:** Vitest with Testing Library and jsdom for helpers, the API client and components with behavior. No snapshots and no tests for pure presentation. jsdom has no layout, so appearance and positioning are checked in the browser.
- **Interface:** English texts, the name "Workspace" and the symbol of the coworker in the sidebar.
- **Adjustments to the components:** the split into server and client parts is gone, links use `to` instead of `href`, and the navigation takes its active entry from the URL. Variants only the ticket picker needs (`Navigation`, vertical `Tabs`) follow with the picker. Unused tokens and typography classes were not taken over.
- **Documentation:** `components.md` and `styleguide.md` are adapted to this stack; markup examples are replaced by the components themselves. Prototypes and SCSS sources stay in the coworker.
- **Web app:** it will be an installable PWA without offline functionality (confirmed by the user). Nothing has to be prepared for it in this feature.
- **Ticket:** Odoo task 7474, released in Ticket Access. A short internal note follows after each section of the checklist.

## Checklist

### 1. Scaffold
- [x] Create the React Router application in `frontend/` with `ssr: false`, `src/` and the alias `@/`
- [x] Start the dev server through DDEV with its own port and forward `/api` to Symfony
- [x] Verify that the build only produces static files

### 2. Quality tools
- [x] Set up ESLint, Stylelint and the type check with the `lint` and `lint:fix` scripts
- [x] Set up Vitest and Testing Library with the `test` script
- [x] Add the frontend commands and rules to `CLAUDE.md`

### 3. Design base
- [x] Take over the global styles with their layers, tokens and themes
- [x] Include DM Sans with its license through `@font-face`
- [x] Take over the class name and date helpers, with unit tests
- [x] Add `docs/design/components.md` and `docs/design/styleguide.md`

### 4. Components
- [x] Add the component page for development and check that the build does not contain it
- [x] Basics: Icon, Indicator, Button, Tag, Status, Live, Loading, Time, Tooltip
- [x] Feedback: Alert, Notice, EmptyState, Toast
- [x] Layout: PageHeader, DetailHeader, BackLink, Section, Panel, Card, ActionBar, InlineBar, MetaList
- [x] Lists: CardList, ListSection, ListRow, DataTable, Collapsible
- [x] Forms: Field, Checkbox, Choice, Segmented
- [x] Overlays and navigation: Dialog, AlertDialog, Menu, Popover, Tabs, Navigation
- [x] Test the components with behavior, including keyboard use of dialog, menu, popover and tabs

### 5. Application
- [x] Add the API client with unit tests for success, Problem Details and network failure
- [x] Add the app shell with sidebar and navigation
- [x] Add the start page with the API status, with tests for available, degraded and unreachable
- [x] Add the error page for unknown paths and unexpected errors

### 6. Completion
- [x] Compare all components with the coworker at 375 px and 1200 px
- [x] Add the guides for frontend, CSS, Base UI and linting
- [x] Update `README.md` and `docs/guides/setup.md`
- [x] Run lint, type check, tests and build from a fresh clone
