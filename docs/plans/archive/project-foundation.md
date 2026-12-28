# Project Foundation

## Context & Goal
The repository only contains `CLAUDE.md`. Before the Symfony backend is scaffolded, the shared basics need to be in place: code style, ignore rules, a place for temporary files, the documentation layout and a README.

## Non-Goals
- DDEV, Symfony or any application code (see `docs/plans/backend-scaffold.md`).
- Frontend setup.
- Guides and ADRs. Their folders are created with the first file.

## Acceptance Criteria
Derived from the answers given during requirements analysis:
- One `.editorconfig` in the project root: the coworker rules for TS/CSS plus 4 spaces for PHP.
- `.tmp/` is the only place for temporary files inside the project and is ignored by Git.
- Claude removes its own temporary files at the end of a feature.
- `README.md` is lean: purpose, stack, quick start and links. It does not repeat `CLAUDE.md`.
- Environment files with secrets, dependencies and database dumps are ignored. Symfony's `.env` and `.env.test` are not.

## Open Decisions
- **Index files in docs:** only `docs/guides/` gets an index, created with the first guide. More index files would need upkeep without adding information.
- **PHP style:** `.editorconfig` only covers indentation. PHP-CS-Fixer owns everything else, so the two cannot contradict each other.
- **YAML and Composer files in `backend/`:** 4 spaces, matching the files Symfony and Composer generate.
- **Quick start:** the README names it as pending until the backend scaffold provides working commands.

## Checklist
- [x] Add `.editorconfig`
- [x] Add `.gitignore`
- [x] Add `README.md`
- [x] Add rules for `.editorconfig` and `.tmp/` to `CLAUDE.md`
- [x] Verify the ignore rules
