# Odoo

Symfony spricht Odoo 19 über die External JSON-2 API an (`POST <ODOO_URL>/json/2/<modell>/<methode>`). Der Client steht in `backend/src/Service/Odoo/`.

Der Odoo-API-Key dient nur der Verbindung zwischen Symfony und Odoo. Er wird nie an das Frontend oder andere Clients ausgeliefert.

## API-Key einrichten

**Problem:** Odoo verlangt einen API-Key. Er gehört zum eigenen Benutzer und hat dessen Rechte.

**Vorgehen:**

1. In Odoo oben rechts Avatar → **Mein Profil** → Reiter **Kontosicherheit** → **Neuer API-Schlüssel**.
2. Beschreibung eingeben (z. B. „datamints-workspace lokal“) und Laufzeit wählen, höchstens drei Monate.
3. Der Key wird nur einmal angezeigt. In `backend/.env.local` ergänzen, vorhandene Einträge stehen lassen:

```bash
ODOO_URL="https://odoo.datamints.com"
ODOO_API_KEY="…"
```

**Hinweise:**

- `.env.local` ist nicht in Git. Den Key nie in `.env`, Code oder Dokumentation eintragen.
- `ODOO_API_KEY` liest nur der Befehl zur Verbindungsprüfung. Die Anwendung nutzt den Key, den jeder Benutzer nach der Anmeldung selbst hinterlegt.

## Verbindung prüfen

**Problem:** Stimmen URL und Key?

**Vorgehen:**

```bash
ddev exec -d /var/www/html/backend bin/console app:odoo:check
```

Der Befehl sendet genau einen lesenden Aufruf (`res.users/context_get`) und zeigt Benutzer-ID, Sprache und Zeitzone.

| Meldung | Ursache |
| --- | --- |
| `ODOO_URL is not set.` / `The Odoo API key is not set.` | Eintrag in `.env.local` fehlt |
| `Odoo rejected the API key, it is wrong or expired.` | Key falsch oder abgelaufen |
| `Odoo is not reachable or did not answer in time.` | Netzwerk, URL oder Odoo-Server |

**Hinweise:**

- Es gibt keine Testinstanz, der Aufruf geht gegen das Live-System.

## API-Key erneuern

**Problem:** Der Key läuft nach höchstens drei Monaten ab.

**Vorgehen:** Neuen Key anlegen, in `backend/.env.local` ersetzen, Verbindung prüfen und den alten Key in Odoo unter **Kontosicherheit** löschen.

## Anmeldung einrichten

**Problem:** Der Login prüft Benutzername und Passwort bei Odoo und braucht dafür zwei weitere Einträge.

**Vorgehen:** In `backend/.env.local` ergänzen:

```bash
ODOO_DATABASE="…"
ODOO_KEY_ENCRYPTION_KEY="…"   # erzeugen mit: openssl rand -base64 32
```

Den Datenbanknamen zeigt die Browser-Konsole (F12), wenn man in Odoo angemeldet ist:

```js
fetch("/web/session/get_session_info", { method: "POST", headers: { "Content-Type": "application/json" }, body: '{"jsonrpc":"2.0","method":"call","params":{}}' }).then((r) => r.json()).then((r) => console.log(r.result.db));
```

**Hinweise:**

- Mit `ODOO_KEY_ENCRYPTION_KEY` sind die Odoo-Keys der Benutzer in der Datenbank verschlüsselt. Geht der Wert verloren oder ändert er sich, müssen alle ihren Key neu hinterlegen.
- Das Passwort wird nicht gespeichert. Die Odoo-Session, die bei der Prüfung entsteht, beendet Symfony sofort wieder.
- Zwei-Faktor-Anmeldung und Portal-Benutzer werden nicht unterstützt.

## Anmeldung ausprobieren

**Problem:** Es gibt noch keine Login-Seite.

**Vorgehen:** Unter <https://datamints-workspace.ddev.site/api/doc> jeweils **Try it out**:

1. `POST /api/login` mit Benutzername und Passwort. Das Session-Cookie behält der Browser.
2. `PUT /api/me/odoo-key` mit dem eigenen API-Key.
3. `GET /api/odoo/status` zeigt `connected`.

**Hinweise:**

- Nach fünf Fehlversuchen in einer Minute antwortet der Login mit `too_many_attempts`.
- Eine Session endet nach 7 Tagen ohne Aktivität.
