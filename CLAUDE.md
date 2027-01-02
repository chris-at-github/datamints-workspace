# Project Guidelines

## Projektziel
- datamints-workspace ist ein produktiv genutztes Werkzeug für das Team. Zugleich dient es dazu, Wissen als Full-Stack-Entwickler aufzubauen.
- Fachlicher Umfang: das Timesheet aus dem Coworker übernehmen, die Ticketerstellung und -bearbeitung überarbeiten und eigene neue Features auf neuer technologischer Basis aufbauen.
- Zuerst entsteht das Backend, das Frontend folgt später.
- Das Projekt soll in kleine, verständliche Arbeitspakete aufgeteilt werden.
- Führe keine weiteren Schritte aus, die nicht meinen Anforderungen entsprechen.
- Weise mich auf Fehler in meinen Anforderungen hin.
- Weise mich auf Verbesserungen hin.
- Erkläre bei neuen Konzepten, Bibliotheken oder Patterns kurz das Warum und die Alternative, die du verworfen hast.

## Arbeitsweise
- Fasse dich kurz: in Antworten, Dokumentation, Kommentaren und Commit-Messages.
- Subagents: `haiku` für Suche, Erkundung und das Abrufen von Seiten; `sonnet` für routinemäßige, klar spezifizierte Änderungen; das Standardmodell für Planung, Reviews, Debugging und echte Implementierung.
- Bearbeite nie Code von Drittanbietern (z. B. in `vendor/` oder `node_modules/`). Erweitere ihn aus unserem eigenen Code heraus. Ist das nicht möglich, frage vorher.
- Dokumentation übernimmt nie Werte, die in der Konfiguration stehen (Zahlen, URLs, Flags, Versionen). Nenne stattdessen Datei und Schlüssel.
- Führe nach der Implementierung `code-review --fix` aus, bevor du die Aufgabe als erledigt meldest, und fasse zusammen, was dabei behoben wurde.
    - Effort `low` für kleine Änderungen, `medium` für mittlere, `high` für große oder riskante (Authentifizierung, Löschungen, komplexe Datenmigrationen).
    - Überspringe das, wenn sich keine Logik geändert hat (Tippfehler, Kommentare, Formatierung, Umbenennungen, Dokumentation, ein einzelner Konfigurationswert, eine einfache Schema-Ergänzung wie eine neue Spalte) oder ich es sage.

## Referenzprojekt
- `../datamints-coworker` (Next.js, Prisma) ist die fachliche und konzeptionelle Referenz. Lies dort nach, wie ein Bereich heute funktioniert, bevor du ihn hier planst.
- Übernimm nichts 1:1: Der Stack ist ein anderer, und Abläufe dürfen besser werden. Benenne im Plan, was übernommen, geändert oder weggelassen wird.
- Ändere im Referenzprojekt nichts.

## Guides
- Halte wiederkehrende Befehle und Erkenntnisse als Kurzanleitung in `docs/guides/` fest.
- Frage mich vorab, ob du Punkte in Guides aufnehmen sollst.
- Die Sprache für Guides ist Deutsch.

## ADRs
- Architekturentscheidungen (Architecture Decision Records) liegen in `docs/adr/`. Lege sie nur sehr begrenzt an: Einzelne Entscheidungen bleiben im Plandokument unter „Open Decisions“.
- Schlage ein ADR nur vor, wenn eine für das Projekt relevante Entscheidung sich bewährt hat:
    - Nach der Umsetzung eines Features zeigt sich, dass die Entscheidung sinnvoll war und auch für künftige Arbeit gelten soll, oder
    - dieselbe Entscheidung wurde schon mehrfach getroffen.
- Prüfe das einmal am Ende eines Features, nicht nach jedem Arbeitsschritt. Kein Vorschlag ist der Normalfall.
- Begründe den Vorschlag in einem Satz und lege das ADR erst nach meiner Freigabe an.
- Format: `docs/adr/NNNN-<titel>.md`, auf Deutsch, höchstens eine Seite, mit Status, Kontext, Entscheidung, verworfenen Alternativen und Folgen.
- Lies vor der Planung die bestehenden ADRs, die den Bereich betreffen. Widerspricht eine Anforderung einem ADR, weise mich darauf hin.
- Wird eine Entscheidung abgelöst, lege ein neues ADR an und setze das alte auf den Status „Ersetzt durch NNNN“.

## Stack
- Umgebung: DDEV mit MariaDB-Container. PHP, Composer und Node.js laufen ausschließlich im Container, nicht auf dem Host.
- Backend: Symfony 8.x auf PHP 8.4 oder neuer, in `backend/`.
- Datenbank: MariaDB über Doctrine ORM, in DDEV dieselbe Version wie produktiv, Schema-Änderungen nur über Doctrine Migrations.
- Frontend: TypeScript, React und React Router (Framework Mode, `ssr: false`) in `frontend/`, gebaut mit Vite. Eigene Anwendung, die nur über die REST API mit dem Backend spricht. Der Build besteht aus statischen Dateien.
- Styling: globale Styles mit Cascade Layers plus CSS Modules, kein Tailwind, kein Präprozessor. UI-Bausteine auf Basis von Base UI.
- Testing: PHPUnit im Backend, Vitest mit Testing Library im Frontend.
- Codequalität: PHPStan (statische Analyse), PHP-CS-Fixer (Formatierung nach Symfony-Standard), Rector (Refactorings und Updates). Im Frontend ESLint (TypeScript, React Hooks, Barrierefreiheit), Stylelint und die Typprüfung mit `tsc`, kein Formatter.
- Code-Stil: Neue und geänderte Dateien müssen `.editorconfig` entsprechen (inkl. `ij_*`-Angaben für PhpStorm). Den PHP-Stil regelt darüber hinaus PHP-CS-Fixer.
- Code-Sprache (Bezeichner, Kommentare): Englisch.

## Backend
- REST API mit eigenen Controllern, kein API Platform.
- Controller bleiben schlank: Request entgegennehmen, Service aufrufen, Response zurückgeben. Fachlogik liegt in Services.
- Ein- und Ausgaben laufen über DTOs mit Serializer und Validator. Entities werden nie direkt als JSON ausgegeben.
- Die Anmeldung prüft Odoo-Benutzername und Passwort bei Odoo, danach gilt eine Session. Jeder Endpunkt braucht eine Anmeldung, Ausnahmen stehen in `backend/config/packages/security.yaml`.
- Erwartete Fehler liefern Problem Details mit einem stabilen `code` (`ApiProblemException`).

## Frontend
- Prüfe vor einer neuen Komponente, ob es in `frontend/src/components/` schon eine passende gibt. Gibt es keine, schlage passende Base-UI-Komponenten vor.
- Base UI nie direkt in Modulen oder Routen verwenden, sondern immer über eine eigene Wrapper-Komponente, siehe `docs/guides/base-ui.md`.
- Jede Komponente steht mit ihren Varianten auf der Komponentenseite `/components`. Die Seite gibt es nur in der Entwicklung.
- Komponenten liegen in `src/components/<Name>/` mit CSS-Modul in `@layer components`, Module in `src/modules/` ohne Layer, siehe `docs/guides/css.md`.
- CSS-Klassennamen: kebab-case in BEM-Schreibweise (`styles["button--primary"]`).
- Design-Tokens aus `src/styles/variables.css` verwenden, wenn der Name zum Zweck passt. Neue Werte als Token nach Rückfrage, keine Inline-Styles.
- Modul-CSS wiederholt oder überschreibt keine Styles, die eine Komponente regelt. Anpassungen über Komponentengrenzen: `className` aus dem Eltern-Modul, Variante als Prop oder Custom Property.
- Lies vor UI-Änderungen `docs/design/components.md`. Gerenderte Struktur und ARIA wie dort beschrieben, Zustände von Base UI über `data-*`-Attribute stylen.
- Links im Button-Look über `Button.Link`, nie über `render`.
- API-Aufrufe nur über den Client in `src/lib/api.ts`. Fehler anhand des stabilen `code` unterscheiden, nicht anhand des Textes.
- UI-Texte englisch, kurz und ohne Erklärsätze.

## Tests
- Neue und geänderte Endpunkte bekommen einen Functional Test, Fachlogik einen Unit-Test.
- Im Frontend bekommen Hilfsfunktionen, der API-Client und Komponenten mit Verhalten einen Test. Keine Snapshot-Tests und keine Tests für reine Darstellung.
- Tests rufen keine externen Systeme (z. B. Odoo) auf, sondern ersetzen sie durch Test-Doubles.

## Befehle
Alle Befehle laufen im Container. `ddev composer` arbeitet in `backend/` (`composer_root` in der DDEV-Konfiguration).

- Umgebung starten: `ddev start`
- Install: `ddev composer install`
- Lint: `ddev composer lint` (Rector und PHP-CS-Fixer ohne Änderungen, dann PHPStan)
- Lint-Fix: `ddev composer lint:fix` (Rector, dann PHP-CS-Fixer)
- Test: `ddev composer test` (migriert zuerst die Testdatenbank `db_test`)
- Symfony-Konsole: `ddev exec -d /var/www/html/backend bin/console <befehl>`
- Migration ausführen: `ddev exec -d /var/www/html/backend bin/console doctrine:migrations:migrate`
- Odoo-Verbindung prüfen: `ddev exec -d /var/www/html/backend bin/console app:odoo:check` (ein lesender Aufruf gegen das Live-Odoo, siehe `docs/guides/odoo.md`)
- Frontend, Schema: `ddev exec -d /var/www/html/frontend npm run <script>`
    - Install: `ddev exec -d /var/www/html/frontend npm install`
    - Dev-Server: startet mit `ddev start`, <https://datamints-workspace.ddev.site:5173>
    - Lint: `lint` (ESLint, Stylelint, Typprüfung), Lint-Fix: `lint:fix`
    - Test: `test`
    - Build: `build` (Ausgabe in `frontend/build/client/`)

## Struktur
- `backend/` — Symfony-Anwendung mit REST API.
- `frontend/` — React-Router-Anwendung.
    - `src/routes/` — Seiten, eingetragen in `src/routes.ts`.
    - `src/components/` — kleine UI-Bausteine, je Ordner mit `.tsx` und `.module.css`.
    - `src/modules/` — eigene Inhaltsbereiche aus Komponenten, gleiches Ordner-Muster.
    - `src/lib/` — gemeinsame Hilfsfunktionen und der API-Client.
    - `src/styles/` — globale Styles, Einstieg `application.css`.
- `docs/design/` — Gestaltungsregeln und Komponenten.
- `docs/guides/` — Kurzanleitungen auf Deutsch.
- `docs/adr/` — Architekturentscheidungen auf Deutsch.
- `docs/plans/` — Spezifikationsdokumente auf Englisch, abgeschlossene unter `docs/plans/archive/`.
- `.ddev/` — Container-Konfiguration der Entwicklungsumgebung.
- `.tmp/` — temporäre Dateien, nicht in Git.
- Lege Ordner erst mit der ersten Datei an, keine leeren Ordner auf Vorrat.

## Temporäre Dateien
- Lege Hilfsskripte, Screenshots und Zwischenergebnisse im Projekt ausschließlich in `.tmp/` ab.
- Lösche deine eigenen Dateien dort am Ende eines Features. Dateien, die nicht von dir stammen, bleiben liegen.

## Anforderungsanalyse

1. **Detailfragen erzwingen (Phase 1)**
    - Starte bei neuen Anforderungen NIEMALS direkt mit der Code-Implementierung.
    - Stelle zuerst gezielte Fragen zu Details, Edge Cases, Schnittstellen und Akzeptanzkriterien.
    - Stelle alle Fragen gebündelt in einer Runde. Die Anzahl richtet sich nach der Anforderung — keine feste Obergrenze, aber auch keine Fragen, die die Anforderung schon beantwortet.
    - Die Akzeptanzkriterien (Definition of Done) gebe ich in dieser Phase vor.
    - Ausnahme: Bei trivialen Änderungen (Tippfehler, Rename, Formatierung, offensichtliche Ein-Zeilen-Korrekturen) darf ohne Fragerunde und ohne Plandokument direkt umgesetzt werden.
    - Die Fragen werden auf Deutsch gestellt.
    - Beantworte ich die Fragen nur teilweise (z. B. weil ich zwischendurch mit Enter abschicke), frage zu den noch offenen Fragen nach. Gehe nicht von deinen vorgeschlagenen Empfehlungen aus.

2. **Planerstellung in `docs/plans/` (Phase 2)**
    - Erstelle nach Klärung aller Fragen ein Spezifikationsdokument unter `docs/plans/<feature-name>.md`.
    - Das Dokument wird **vollständig auf Englisch** geschrieben (inklusive Überschriften und Fließtext).
    - Die Datei muss wie folgt aufgebaut sein:
        - **Context & Goal**: Kurze Beschreibung der Anforderung.
        - **Non-Goals**: Was ausdrücklich nicht Teil der Anforderung ist.
        - **Acceptance Criteria**: Überprüfbare Kriterien, die ich in Phase 1 vorgegeben habe.
        - **Open Decisions**: Offene Punkte und getroffene Entscheidungen mit Begründung.
        - **Checklist**: Feingranulare Arbeitsschritte (`- [ ] Task`).

3. **Inkrementeller Abbau (Phase 3)**
    - Arbeite die Checkliste Schritt für Schritt ab.
    - Aktualisiere nach jedem Teilschritt die Datei in `docs/plans/` (Status auf `- [x]` setzen).
    - Verschiebe das Dokument nach Abschluss des Features nach `docs/plans/archive/`.

## GIT
- Füge Dateien eigenständig hinzu, die für das Projekt sinnvoll sind.
- Füge keine temporären Dateien hinzu.
- Niemals committen: `.idea/`, `vendor/`, `node_modules/`, lokale Env-Dateien (`.env.local`, `.env.*.local`), Datenbank-Dumps, Build-Artefakte und andere generierte Dateien. Diese gehören in die `.gitignore`.
- Symfonys `.env` wird committet und enthält nur unkritische Standardwerte. Zugangsdaten und Tokens stehen ausschließlich in `.env.local`.
- Erstelle für jedes Feature einen eigenen Branch nach dem Schema `feature/<feature-name>`.
- Ausnahme: Triviale Änderungen (siehe Anforderungsanalyse) dürfen direkt auf `main` committet werden.
- Commite eigenständig einzelne Abschnitte aus Plänen.
- Führe vor jedem Commit `ddev composer lint` und `ddev composer test` sowie `lint` und `test` im Frontend aus und behebe Befunde (Lint erst per `lint:fix`, dann manuell). Frage mich, bevor ein Befund per Disable-Kommentar oder Konfiguration ausgenommen wird. Das gilt auch für `@phpstan-ignore`, `ignoreErrors`, eine PHPStan-Baseline und `@var`-Angaben, die einen Befund nur verdecken.
- Commit-Messages auf **Englisch** im Conventional-Commits-Format (`feat:`, `fix:`, `docs:`, `refactor:`, `chore:`).
- Führe **kein** Push durch, auch nicht auf Anfrage. Nenne mir stattdessen den Befehl.
- Schreibe die Branch-History nicht um (kein Rebase, kein Squash auf dem Feature-Branch) — die Einzelcommits sind der Arbeitsnachweis.
- Merge **nicht** automatisch nach `main` — führe den Merge nur auf Anfrage, per Squash (`git merge --squash`) durch, sodass pro Feature ein Commit auf `main` landet.
- Lösche den Feature-Branch direkt nach dem Squash-Merge (`git branch -D`), nachdem geprüft ist, dass er inhaltlich `main` entspricht (`git diff --quiet main <branch>`).
- Schlage die Commit-Message für den Squash-Commit in `main` vor und frage mich dazu.
- Halte die Commit-Message knapp => erkläre nur den Sinn hinter dem Commit. Füge in der Beschreibung keine Zeilenumbrüche hinzu.
