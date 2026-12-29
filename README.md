# Datamints Workspace

Internes Werkzeug für das Team, unter anderem für Zeiterfassung und Tickets. Zugleich dient das Projekt dazu, Full-Stack-Wissen aufzubauen.

## Stack

- **Backend:** Symfony 8 mit REST API, Doctrine und MariaDB
- **Frontend:** React Router (folgt nach dem Backend)
- **Umgebung:** DDEV, PHP und Node.js werden auf dem Host nicht gebraucht

## Schnellstart

```bash
ddev start                                              # Container starten
ddev composer install                                   # Abhängigkeiten installieren
ddev exec -d /var/www/html/backend bin/console doctrine:migrations:migrate --allow-no-migration
```

Für die Anmeldung fehlen dann noch die Odoo-Einträge in `backend/.env.local`, siehe [Installation](docs/guides/setup.md).

Danach im Browser:

- <https://datamints-workspace.ddev.site/api/health>: Zustand von Anwendung und Datenbank
- <https://datamints-workspace.ddev.site/api/doc>: API-Dokumentation (nur in der Entwicklungsumgebung)

## Dokumentation

- [docs/guides/](docs/guides/): Kurzanleitungen, z. B. zu [Installation](docs/guides/setup.md) und [Odoo](docs/guides/odoo.md)
- [CLAUDE.md](CLAUDE.md): Arbeitsregeln, Projektstruktur und Befehle
- [docs/plans/](docs/plans/): Spezifikationen je Feature (englisch)
