<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Manually include routes file to test
$router = $app->make('router');
include base_path('routes/web.php');

echo "Routes loaded: " . count($router->getRoutes()) . PHP_EOL;
echo "App booted successfully" . PHP_EOL;