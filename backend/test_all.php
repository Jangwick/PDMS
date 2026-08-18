<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

try {
    $controllers = [
        'GoalController' => App\Http\Controllers\GoalController::class,
        'EmployeeController' => App\Http\Controllers\EmployeeController::class,
    ];
    foreach ($controllers as $name => $class) {
        try {
            $controller = app()->make($class);
            $response = $controller->index(new Illuminate\Http\Request());
            echo "$name: OK " . substr($response->getContent(), 0, 50) . "\n";
        } catch (Exception $e) {
            echo "$name: ERROR " . $e->getMessage() . "\n";
        }
    }
} catch (Exception $e) {
    echo "Bootstrap ERROR: " . $e->getMessage() . "\n";
}
