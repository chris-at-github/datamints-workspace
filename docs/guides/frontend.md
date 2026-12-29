# Frontend

React-Router-Anwendung in `frontend/`. Sie läuft getrennt vom Backend und spricht nur über `/api` mit
ihm. Pfade beziehen sich auf `frontend/`.

## Dev-Server

**Problem:** Das Frontend soll lokal laufen.

**Vorgehen:** `ddev start` startet ihn mit, danach <https://datamints-workspace.ddev.site:5173> öffnen.

**Hinweise:**

- Beim ersten Mal wartet er auf `ddev exec -d /var/www/html/frontend npm install` und startet dann von
  selbst.
- Ausgabe ansehen: `ddev logs -f`. Neu starten:
  `ddev exec supervisorctl restart webextradaemons:frontend`.
- Vite leitet `/api` an Symfony weiter (`vite.config.ts`). Für den Browser ist es dieselbe Domain,
  deshalb funktioniert das Session-Cookie ohne CORS.

## Seite anlegen

**Problem:** Eine neue Seite mit Daten aus der API.

**Vorgehen:**

1. Datei `src/routes/<name>/<name>.tsx` anlegen und in `src/routes.ts` innerhalb von
   `layout("routes/protected/protected.tsx", …)` eintragen. Nur dort ist sie durch den Login geschützt.
2. Daten im `clientLoader` laden, die Komponente bekommt sie als `loaderData`:

```tsx
import type { Route } from "./+types/tickets";

export async function clientLoader() {
  return { tickets: await apiRequest<Ticket[]>("/tickets") };
}

export default function Tickets({ loaderData }: Route.ComponentProps) {
  return (
    <>
      <title>Tickets | Workspace</title>
      …
    </>
  );
}
```

3. Navigationspunkt in `src/modules/AppShell/AppShell.tsx` ergänzen.

**Hinweise:**

- `./+types/<name>` erzeugt der Dev-Server oder `npm run typecheck`.
- Nur `clientLoader` und `clientAction` verwenden. `loader` und `action` brauchen einen Node-Server,
  den es hier nicht gibt (`ssr: false`).
- Neu laden: `useRevalidator()`, siehe `src/routes/home/home.tsx`.

## API aufrufen

**Problem:** Eine Anfrage senden und Fehler unterscheiden.

**Vorgehen:** Immer `apiRequest` aus `src/lib/api.ts` verwenden:

```ts
try {
  await apiRequest("/login", { method: "POST", body: { username, password } });
} catch (error) {
  if (error instanceof ApiError && error.code === "invalid_credentials") {
    …
  }
}
```

**Hinweise:**

- `ApiError`: Die API hat mit einem Fehler geantwortet. `code` ist stabil, der Text nicht.
- `ApiUnreachableError`: keine Antwort, Zeitüberschreitung oder Fehlerseite eines Servers davor.
- Nicht behandelte Fehler zeigt die Fehlerseite (`src/modules/ErrorPage/`).
- Der Typ der Antwort wird nicht zur Laufzeit geprüft. Er muss zum DTO im Backend passen.

## Komponentenseite

**Problem:** Vorhandene Komponenten und ihre Varianten ansehen.

**Vorgehen:** <https://datamints-workspace.ddev.site:5173/components> öffnen. Neue Komponenten in
`src/routes/components/components.tsx` als `Specimen` ergänzen.

**Hinweise:**

- Die Route steht nur in der Entwicklung in `src/routes.ts`, der Build enthält sie nicht.

## Build

**Problem:** Statische Dateien für einen Server erzeugen.

**Vorgehen:**

```bash
ddev exec -d /var/www/html/frontend npm run build
```

**Hinweise:**

- Ausgeliefert wird nur `build/client/`. `build/server/` ist ein Zwischenergebnis und wird nicht
  gebraucht.
- Der Server muss unbekannte Pfade mit `index.html` beantworten, sonst scheitert das Neuladen einer
  Unterseite. `/api` geht auf derselben Domain an Symfony.
