# Installation

Voraussetzungen: Git, Docker und DDEV. PHP, Composer und Node.js laufen im Container.

## Projekt einrichten

**Problem:** Das Projekt soll auf einem neuen Rechner laufen.

**Vorgehen:**

1. Projekt holen und starten:

```bash
git clone git@github.com:chris-at-github/datamints-workspace.git
cd datamints-workspace
ddev start
ddev composer install
ddev exec -d /var/www/html/frontend npm install
```

2. In `backend/.env.local` ergänzen. DDEV legt die Datei beim Start mit eigenen Einträgen an, diese stehen lassen:

```bash
ODOO_URL="https://odoo.datamints.com"
ODOO_DATABASE="…"             # siehe odoo.md, „Anmeldung einrichten“
ODOO_KEY_ENCRYPTION_KEY="…"   # erzeugen mit: openssl rand -base64 32
ODOO_API_KEY="…"              # nur für app:odoo:check, siehe odoo.md, „API-Key einrichten“
AI_API_KEY="…"                # optional, siehe ai.md
```

3. Datenbank anlegen:

```bash
ddev exec -d /var/www/html/backend bin/console doctrine:migrations:migrate
```

4. Installation prüfen:

```bash
ddev exec -d /var/www/html/backend bin/console app:odoo:check
ddev composer test
ddev exec -d /var/www/html/frontend npm run test
```

   Das Frontend läuft unter <https://datamints-workspace.ddev.site:5173>, siehe [Frontend](frontend.md).

5. Anmelden und den eigenen Odoo-Key hinterlegen, siehe [Odoo](odoo.md), „Anmeldung ausprobieren“.

**Hinweise:**

- `.env.local` ist nicht in Git und muss auf jedem Rechner angelegt werden. Jeder Eintrag braucht eine eigene Zeile, auch nach der letzten von DDEV.
- `ODOO_KEY_ENCRYPTION_KEY` auf jedem Rechner neu erzeugen. Er muss nur zur lokalen Datenbank passen.
- `app:odoo:check` sendet einen lesenden Aufruf an das Live-Odoo. Die Tests rufen Odoo nicht auf.

## Projekt aktualisieren

**Problem:** Auf einem anderen Rechner wurde weitergearbeitet.

**Vorgehen:**

```bash
git pull
ddev start
ddev composer install
ddev exec -d /var/www/html/frontend npm install
ddev exec -d /var/www/html/backend bin/console doctrine:migrations:migrate
```

**Hinweise:**

- Neue Variablen stehen mit Erklärung in `backend/.env`. Leere Werte bei Bedarf in `.env.local` setzen.
