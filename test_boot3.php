<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$router = $app->make('router');

echo "Routes loaded: " . count($router->getRoutes()) . PHP_EOL;
echo "App booted successfully" . PHP_EOL;

// Show a few routes
foreach ($router->getRoutes() as $route) {
    echo "Route: " . $route->uri() . PHP_EOL;
    if (count($router->getRoutes()) > 5) break;
}