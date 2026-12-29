# Frontend prüfen

ESLint prüft TypeScript (`frontend/eslint.config.js`), Stylelint prüft CSS
(`frontend/stylelint.config.js`), `tsc` prüft die Typen, Vitest führt die Tests aus. Einen Formatter
gibt es nicht, der Code-Stil steht in `.editorconfig`.

## Prüfungen ausführen

**Problem:** Code vor dem Commit auf Fehler und Stilverstöße prüfen.

**Vorgehen:**

```bash
ddev exec -d /var/www/html/frontend npm run lint        # ESLint, Stylelint und Typprüfung
ddev exec -d /var/www/html/frontend npm run lint:fix    # automatisch behebbare Befunde korrigieren
ddev exec -d /var/www/html/frontend npm run test        # Tests
```

**Hinweise:**

- Einzeln: `lint:js`, `lint:css`, `typecheck`.
- `lint` bricht beim ersten Werkzeug mit Befunden ab. Nach dem Beheben erneut starten.
- `typecheck` erzeugt vorher die Typen der Routen (`.react-router/types/`, nicht in Git). Ohne sie
  meldet PhpStorm Fehler bei `./+types/…`.

## Mit Befunden umgehen

**Problem:** Ein Linter meldet einen Fehler.

**Vorgehen:**

1. `lint:fix` ausführen und das Ergebnis im Diff prüfen.
2. Verbleibende Befunde von Hand beheben. Die Regel steht am Ende der Zeile.
3. Eine Ausnahme nur nach Absprache, mit Begründung direkt an der Stelle:

```css
/* stylelint-disable-next-line <regel> -- <Begründung> */
```

```ts
// eslint-disable-next-line <regel> -- <Begründung>
```

## Versionen, die zusammenpassen müssen

**Problem:** Ein Update von TypeScript oder ESLint bricht die Prüfung.

**Vorgehen:** Vor dem Update prüfen, was die Plugins unterstützen (`peerDependencies`):

| Paket | Version | Grund |
| --- | --- | --- |
| `typescript` | 6 | `typescript-eslint` unterstützt 7 noch nicht |
| `eslint`, `@eslint/js` | 9 | `eslint-plugin-jsx-a11y` unterstützt 10 noch nicht |

**Hinweise:**

- Stand Dezember 2026. ESLint 9 wird nicht mehr gepflegt, das Update lohnt sich, sobald
  `eslint-plugin-jsx-a11y` nachzieht.

## Komponenten testen

**Problem:** Verhalten einer Komponente absichern, z. B. die Bedienung per Tastatur.

**Vorgehen:** Testdatei neben die Komponente legen (`Tabs.test.tsx`) und wie ein Nutzer bedienen:

```tsx
render(<CheckboxField onCheckedChange={onCheckedChange}>Attach the file</CheckboxField>);
await userEvent.click(screen.getByText("Attach the file"));
expect(onCheckedChange).toHaveBeenCalledWith(true);
```

**Hinweise:**

- Elemente über Rolle und Namen suchen (`getByRole("button", { name: "Send" })`), nicht über Klassen.
- Komponenten mit Links brauchen einen Router: `createRoutesStub` aus React Router.
- API-Aufrufe über ein ersetztes `fetch` nachstellen, siehe `src/routes/home/home.test.tsx`.
- jsdom berechnet kein Layout. Aussehen und Position im Browser prüfen.

## Typische Stylelint-Regeln im Projekt

**Problem:** Wiederkehrende Befunde aus `stylelint-config-standard`.

**Vorgehen:**

| Regel | Erwartet |
| --- | --- |
| `selector-class-pattern` | Klassennamen in kebab-case, auch in CSS-Modulen; BEM erlaubt (`block__element--modifier`), eigenes Muster in `stylelint.config.js` |
| `import-notation` | `@import url("./datei.css");` |
| `hue-degree-notation` | Farbton mit Einheit: `oklch(50% 0 0deg)` |
| `property-no-vendor-prefix` | keine Präfixe |
| `custom-property-empty-line-before` | keine Leerzeile zwischen Custom Properties, außer nach einem Kommentar |
| `no-descending-specificity` | Selektoren mit niedrigerer Spezifität vor denen mit höherer |

**Hinweise:**

- Klassen mit Bindestrich in TSX: `styles["primary-button"]`, einfache Namen
  weiter `styles.button`.

## ESLint und Stylelint in PhpStorm einrichten

**Problem:** Befunde sollen schon beim Tippen angezeigt werden — Node läuft aber
nur im Container.

**Vorgehen:**

1. Plugin **„DDEV Integration“** installieren (Settings → Plugins → Marketplace).
   Bei laufendem `ddev start` richtet es einen Node-Interpreter im Container ein.
2. Interpreter prüfen: Settings → Languages & Frameworks → Node.js →
   Node interpreter zeigt den DDEV-Interpreter.
3. ESLint: Settings → Languages & Frameworks → JavaScript → Code Quality Tools →
   ESLint → „Manual ESLint configuration“ mit `frontend/node_modules/eslint` und
   `frontend/eslint.config.js`. Optional „Run eslint --fix on save“.
4. Stylelint: Settings → Languages & Frameworks → Style Sheets → Stylelint →
   „Enable“, Stylelint package `frontend/node_modules/stylelint`, „Run for files“:
   `**/*.css`. Optional „Run stylelint --fix on save“.

**Hinweise:**

- Ohne laufenden Container findet PhpStorm keinen Interpreter — erst
  `ddev start`.
- Alternative ohne Plugin: Node.js-Interpreter manuell als Docker-Interpreter
  auf den Web-Container der DDEV-Umgebung anlegen.
- Diese Schritte sind nicht automatisiert geprüft; Menüpfade können je nach
  PhpStorm-Version leicht abweichen.
