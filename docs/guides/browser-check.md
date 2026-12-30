# Browser-Check mit Fake-Odoo und Fake-KI

Vor dem Abschluss eines Features werden die Seiten im Browser geprüft. Es gibt keine Odoo-Testinstanz, deshalb läuft der Check gegen das Fake-Odoo der Tests (`backend/tests/Support/FakeOdoo.php`): echter Frontend-Build, echte API, keine Verbindung zum Live-Odoo. Die KI ersetzt `backend/tests/Support/FakeAi.php`, damit kein Lauf Geld kostet.

## Umgebung starten

**Problem:** Der Dev-Server spricht über die API mit dem Live-Odoo. Für den Check braucht die API das Fake-Odoo und die Fake-KI.

**Vorgehen:**

1. Diese Datei als `.tmp/server.php` anlegen. Sie liefert den Frontend-Build aus und startet die API in der Testumgebung:

```php
<?php

declare(strict_types=1);

use App\Exception\Ai\AiUnavailableException;
use App\Kernel;
use App\Service\Ai\AiClient;
use App\Tests\Support\FakeAi;
use App\Tests\Support\FakeOdoo;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;

$root = dirname(__DIR__);
$path = (string) parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

if (!str_starts_with($path, '/api')) {
    $client = $root.'/frontend/build/client';
    $file = realpath($client.$path);

    if (false === $file || !is_file($file) || !str_starts_with($file, $client.'/')) {
        $file = $client.'/index.html';
    }

    $types = ['css' => 'text/css', 'html' => 'text/html', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2'];
    header('Content-Type: '.($types[pathinfo($file, \PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);

    return;
}

require $root.'/backend/vendor/autoload.php';
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
new Dotenv()->bootEnv($root.'/backend/.env');
// The session cookie is only sent over HTTPS, browsers make an exception for localhost.
$_SERVER['HTTPS'] = 'on';

$odoo = new FakeOdoo();
// Create the file to see the pages without Odoo.
$odoo->reachable = !is_file(__DIR__.'/odoo-down');
// More sample data: $odoo->records->models['project.task'][] = [...];

$kernel = new Kernel('test', false);
$kernel->boot();
$kernel->getContainer()->get('test.service_container')->set(HttpClientInterface::class, $odoo->createHttpClient());

$ai = new FakeAi();
// Long enough to see the progress.
$ai->meanwhile = static fn () => sleep(3);
// Create the file to see an error of the AI. Other answers: $ai->answer = [...].
$ai->exception = is_file(__DIR__.'/ai-down') ? new AiUnavailableException('Down.') : null;
$kernel->getContainer()->get('test.service_container')->set(AiClient::class, $ai);

$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
```

2. Testdatenbank vorbereiten und Frontend bauen:

```bash
ddev composer test
```

```bash
ddev exec -d /var/www/html/frontend npm run build
```

3. Server im Container starten, das Terminal bleibt offen:

```bash
ddev exec "PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8099 .tmp/server.php"
```

4. In einem zweiten Terminal den Port auf `localhost` weiterleiten:

```bash
node -e 'const net = require("net"); net.createServer((c) => { const s = net.connect(8099, process.argv[1]); c.pipe(s).pipe(c); c.on("error", () => s.destroy()); s.on("error", () => c.destroy()); }).listen(8098, "127.0.0.1")' "$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' ddev-datamints-workspace-web | cut -d' ' -f1)"
```

5. <http://localhost:8098> öffnen, mit `anna` und `correct-password` anmelden und unter **Settings** den API-Key `key-of-anna` speichern. Zweiter Benutzer: `ben` mit `key-of-ben`.

**Hinweise:**

- Die Adresse muss `localhost` sein. Das Session-Cookie ist nur für HTTPS freigegeben, über die IP des Containers klappt die Anmeldung nicht.
- Die Weiterleitung ist die einzige Stelle, an der Node.js auf dem Host läuft. Sie braucht keine Pakete.
- Währenddessen kein `ddev composer test` starten: Beide nutzen `db_test`, und jeder Testlauf leert die Tabellen.
- Nach Änderungen am Frontend neu bauen. PHP-Änderungen brauchen `ddev exec -d /var/www/html/backend bin/console cache:clear --env=test --no-debug`.
- Änderungen an den Beispieldaten im Fake-Odoo selbst betreffen auch die Tests. Zusätzliche Daten deshalb in `.tmp/server.php` ergänzen.

## Was geprüft wird

**Problem:** Was gehört zu einem vollständigen Check?

**Vorgehen:** Jede neue oder geänderte Seite durchgehen:

- Bei 375 px und 1200 px, ohne seitliches Scrollen und mit langen Titeln.
- Mit der Tastatur: Fokus sichtbar, Esc schließt, Fokus kehrt zum Auslöser zurück und geht nach einer Aktion nicht verloren.
- Lade-, Leer- und Fehlerzustand. Odoo nicht erreichbar: `touch .tmp/odoo-down`, danach die Datei wieder löschen. Bei der KI genauso mit `.tmp/ai-down`. Fehlender Key: vor dem Speichern des Keys prüfen.
- Browser-Konsole ohne unerwartete Fehler. Fehlerantworten der API (401, 404, 422) stehen dort immer.
- Neue Komponenten zusätzlich auf <https://datamints-workspace.ddev.site:5173/components>. Die Seite gibt es nur im Dev-Server.

## Aufräumen

**Vorgehen:** Beide Terminals mit Strg+C beenden, dann die eigenen Dateien löschen:

```bash
rm -f .tmp/server.php .tmp/odoo-down .tmp/ai-down
```
