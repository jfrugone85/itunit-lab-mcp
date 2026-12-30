<?php

use Http\Discovery\Psr17Factory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Mcp\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Mcp\Server\Session\FileSessionStore;

require __DIR__.'/vendor/autoload.php';

$server = Server::builder()
    ->setServerInfo('IT Unit Lab', '1.0.0', 'Utilidades y cálculos de IT Unit Lab')
    ->setInstructions(
        'Herramientas deterministas de cálculo para Chile y usos cotidianos. '
        .'Los resultados son referenciales: no reemplazan asesoría contable, legal, médica ni financiera. '
        .'Las herramientas de imágenes y códigos QR están disponibles en https://lab.it-unit.cl/utilidades/.'
    )
    ->setDiscovery(__DIR__, ['src'])
    ->setSession(new FileSessionStore(__DIR__.'/sessions'))
    ->build();

$configuredHosts = getenv('MCP_ALLOWED_HOSTS') ?: ($_SERVER['MCP_ALLOWED_HOSTS'] ?? '');
$allowedHosts = $configuredHosts !== ''
    ? array_values(array_filter(array_map('trim', explode(',', $configuredHosts))))
    : ['lab.it-unit.cl', 'www.lab.it-unit.cl', 'it-unit.cl', 'www.it-unit.cl'];

$configuredOrigins = getenv('MCP_ALLOWED_ORIGINS') ?: ($_SERVER['MCP_ALLOWED_ORIGINS'] ?? '');
$allowedOrigins = $configuredOrigins !== ''
    ? array_values(array_filter(array_map('trim', explode(',', $configuredOrigins))))
    : ['*'];

$transport = new StreamableHttpTransport(
    (new Psr17Factory())->createServerRequestFromGlobals(),
    middleware: [
        new CorsMiddleware(allowedOrigins: $allowedOrigins),
        new DnsRebindingProtectionMiddleware(
            allowedHosts: $allowedHosts,
            allowedOrigins: $allowedOrigins,
        ),
    ],
);

(new SapiEmitter())->emit($server->run($transport));
