<?php

declare(strict_types=1);

// Router script of the server for the browser check, see docs/guides/browser-check.md.

use App\Exception\Ai\AiUnavailableException;
use App\Kernel;
use App\Service\Ai\AiClient;
use App\Tests\Support\FakeAi;
use App\Tests\Support\FakeOdoo;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

$root = dirname(__DIR__, 3);
$temporary = $root.'/.tmp';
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
$odoo->reachable = !is_file($temporary.'/odoo-down');
// More sample data: $odoo->records->models['project.task'][] = [...];

// Keeps changes between requests. Delete the file to start again with the sample data.
$store = $temporary.'/odoo-state';
if (is_file($store)) {
    $odoo->records->models = unserialize((string) file_get_contents($store));
}

// A colleague changes the description of ticket 100 in Odoo, once per file.
$change = $temporary.'/odoo-change';
if (is_file($change)) {
    foreach ($odoo->records->models['helpdesk.ticket'] as $index => $record) {
        if (100 === $record['id']) {
            $odoo->records->models['helpdesk.ticket'][$index]['description'] = trim((string) file_get_contents($change));
        }
    }

    unlink($change);
    file_put_contents($store, serialize($odoo->records->models));
}

// Gives access to the container of the tests, which can replace private services.
$test = new class('browser-check') extends KernelTestCase {
    public function start(): KernelInterface
    {
        return self::bootKernel(['environment' => 'test', 'debug' => false]);
    }

    public function getServices(): Container
    {
        return self::getContainer();
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }
};
$kernel = $test->start();
$services = $test->getServices();
$services->set(HttpClientInterface::class, $odoo->createHttpClient());

$ai = new FakeAi();
// Long enough to see the progress.
$ai->meanwhile = static function (): void {
    sleep(3);
};
// Create the file to see an error of the AI. Other answers: $ai->answer = [...].
$ai->exception = is_file($temporary.'/ai-down') ? new AiUnavailableException('Down.') : null;
// Write a text into the file to see a contradiction.
$contradiction = $temporary.'/ai-contradiction';
$ai->answer['contradiction'] = is_file($contradiction) ? (string) file_get_contents($contradiction) : '';
// Write e.g. "waiting" into the file to see a proposed stage.
$stage = $temporary.'/ai-stage';
$ai->answer['stage'] = is_file($stage) ? trim((string) file_get_contents($stage)) : 'unchanged';
$services->set(AiClient::class, $ai);

$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();

if ($kernel instanceof TerminableInterface) {
    $kernel->terminate($request, $response);
}

if ('GET' !== $request->getMethod()) {
    file_put_contents($store, serialize($odoo->records->models));
}
