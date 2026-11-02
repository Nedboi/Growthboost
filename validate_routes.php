<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$router = $app->make('router');
$routes = $router->getRoutes();

$missingMethods = [];
$missingControllers = [];
$checked = 0;

foreach ($routes as $route) {
    $name = $route->getName();
    if (!$name) {
        continue;
    }
    $action = $route->getAction();
    $controller = $action['controller'] ?? null;
    if (!$controller) {
        // Closure-based route - can't verify method, skip
        continue;
    }
    $checked++;
    // controller string like "App\Http\Controllers\X@method" or "Class@method"
    if (strpos($controller, '@') === false) {
        continue;
    }
    [$class, $method] = explode('@', $controller, 2);
    if (!class_exists($class)) {
        $missingControllers[] = "$name => $class";
        continue;
    }
    if (!method_exists($class, $method)) {
        $missingMethods[] = "$name => $class@$method";
    }
}

echo "Routes with controllers checked: $checked\n";
echo "\n=== MISSING CONTROLLER CLASSES ===\n";
echo $missingControllers ? implode("\n", $missingControllers) : "(none)\n";
echo "\n=== MISSING CONTROLLER METHODS ===\n";
echo $missingMethods ? implode("\n", $missingMethods) : "(none)\n";
echo "\n=== TOTAL BROKEN: " . (count($missingControllers) + count($missingMethods)) . " ===\n";
