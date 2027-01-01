# Browser-Check mit Fake-Odoo und Fake-KI

Vor dem Abschluss eines Features werden die Seiten im Browser geprüft. Es gibt keine Odoo-Testinstanz, deshalb läuft der Check gegen das Fake-Odoo der Tests (`backend/tests/Support/FakeOdoo.php`): echter Frontend-Build, echte API, keine Verbindung zum Live-Odoo. Die KI ersetzt `backend/tests/Support/FakeAi.php`, damit kein Lauf Geld kostet.

## Umgebung starten

**Problem:** Der Dev-Server spricht über die API mit dem Live-Odoo. Für den Check braucht die API das Fake-Odoo und die Fake-KI.

**Vorgehen:**

1. Testdatenbank vorbereiten und Frontend bauen:

```bash
ddev composer test
```

```bash
ddev exec -d /var/www/html/frontend npm run build
```

2. Server im Container starten, das Terminal bleibt offen. Das Skript liefert den Frontend-Build aus und startet die API in der Testumgebung:

```bash
ddev exec "PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8099 backend/tests/Support/browser-check.php"
```

3. In einem zweiten Terminal den Port auf `localhost` weiterleiten:

```bash
node -e 'const net = require("net"); net.createServer((c) => { const s = net.connect(8099, process.argv[1]); c.pipe(s).pipe(c); c.on("error", () => s.destroy()); s.on("error", () => c.destroy()); }).listen(8098, "127.0.0.1")' "$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' ddev-datamints-workspace-web | cut -d' ' -f1)"
```

4. <http://localhost:8098> öffnen, mit `anna` und `correct-password` anmelden und unter **Settings** den API-Key `key-of-anna` speichern. Zweiter Benutzer: `ben` mit `key-of-ben`.

**Hinweise:**

- Die Adresse muss `localhost` sein. Das Session-Cookie ist nur für HTTPS freigegeben, über die IP des Containers klappt die Anmeldung nicht.
- Die Weiterleitung ist die einzige Stelle, an der Node.js auf dem Host läuft. Sie braucht keine Pakete.
- Währenddessen kein `ddev composer test` starten: Beide nutzen `db_test`, und jeder Testlauf leert die Tabellen.
- Schlägt `ddev composer test` fehl, ohne den Fehler zu zeigen, PHPUnit direkt aufrufen: `ddev exec -d /var/www/html/backend vendor/bin/phpunit --no-progress`.
- Lint und Tests von Backend und Frontend nacheinander laufen lassen, nicht gleichzeitig: Unter voller Last können Frontend-Tests in einen Timeout laufen, obwohl der Code stimmt.
- Nach Änderungen am Frontend neu bauen. PHP-Änderungen brauchen `ddev exec -d /var/www/html/backend bin/console cache:clear --env=test --no-debug`.
- Offene Tabs nach Codeänderungen mit F5 neu laden, auch die des Dev-Servers. Sonst kann die Seite einen alten Stand zeigen oder Aktualisierungen verpassen.
- Änderungen an den Beispieldaten im Fake-Odoo selbst betreffen auch die Tests. Zusätzliche Daten deshalb nur für den Check in `backend/tests/Support/browser-check.php` ergänzen und nicht committen.
- Änderungen im Fake-Odoo bleiben in `.tmp/odoo-state` erhalten. Die Datei löschen, um wieder mit den Beispieldaten zu beginnen. Einträge in `db_test`, z. B. „Recent changes“, leert erst der nächste Lauf von `ddev composer test`.

## Was geprüft wird

**Problem:** Was gehört zu einem vollständigen Check?

**Vorgehen:** Jede neue oder geänderte Seite durchgehen:

- Bei 375 px und 1200 px, ohne seitliches Scrollen und mit langen Titeln.
- Mit der Tastatur: Fokus sichtbar, Esc schließt, Fokus kehrt zum Auslöser zurück und geht nach einer Aktion nicht verloren. Besonders prüfen, wenn ein Button während der Aktion gesperrt wird: Der Browser nimmt ihm dann den Fokus, die Testumgebung von Vitest nicht. Ein Test dafür wäre auch mit dem Fehler grün.
- Lade-, Leer- und Fehlerzustand. Odoo nicht erreichbar: `touch .tmp/odoo-down`, danach die Datei wieder löschen. Bei der KI genauso mit `.tmp/ai-down`. Fehlender Key: vor dem Speichern des Keys prüfen.
- Phasenvorschlag der KI: `echo waiting > .tmp/ai-stage` legt fest, was die Fake-KI vorschlägt. Möglich sind `in_progress`, `acceptance`, `waiting`, `done` und `unchanged`, ohne die Datei gilt `unchanged`.
- Änderung durch einen Kollegen: `echo '<p>Changed by Ben.</p>' > .tmp/odoo-change` ändert bei der nächsten Anfrage einmalig die Beschreibung von Ticket 100 (Nummer 7001). Vor dem Speichern ausführen, um den Konflikt-Dialog zu sehen.
- Browser-Konsole ohne unerwartete Fehler. Fehlerantworten der API (401, 404, 422) stehen dort immer.
- Neue Komponenten zusätzlich auf <https://datamints-workspace.ddev.site:5173/components>. Die Seite gibt es nur im Dev-Server.

## Aufräumen

**Vorgehen:** Beide Terminals mit Strg+C beenden, dann die eigenen Dateien löschen:

```bash
rm -f .tmp/odoo-state .tmp/odoo-change .tmp/odoo-down .tmp/ai-down .tmp/ai-stage
```

**Hinweis:** Der PHP-Server kann im Container weiterlaufen, obwohl der Befehl auf dem Host beendet ist. Prüfen, ob er noch läuft:

```bash
ddev exec "pgrep -af '^php -S 0.0.0.0:8099' || echo beendet"
```

Falls ja, beenden:

```bash
ddev exec "pkill -f '^php -S 0.0.0.0:8099'"
```
