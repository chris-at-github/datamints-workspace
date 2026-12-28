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
- Bis es den Login gibt, liest nur der Befehl zur Verbindungsprüfung den Key aus `ODOO_API_KEY`.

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
