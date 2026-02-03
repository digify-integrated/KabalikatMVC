<?php
declare(strict_types=1);

use App\Http\Request;
use App\Routing\Router;

/** @var Router $router */
$router = $router ?? null;

if (!$router instanceof Router) {
    // Kernel binds router into the container; but routes file expects a $router variable.
    // Kernel also includes this file after creating $router in its scope, so this is just a safeguard.
    $router = app()->make('router');
}

$router->get('/', function (): string {
    return view('home', [
        'title' => 'Home',
        'name' => '<script>alert(1)</script>'
    ]);
})->name('home');


$router->get('/health', function (): array {
    return [
        'ok' => true,
        'app' => (string) config('app.name', 'App'),
        'env' => (string) config('app.env', 'local'),
    ];
})->name('health');

$router->get('/users/{id}', function (Request $request): string {
    $id = e($request->route('id', 'unknown'));

    return "<h1>User</h1><p>ID: {$id}</p>";
})->name('users.show');

$router->get('/users/search', function (Request $request): string {
    $q = e((string) $request->query('q', ''));

    return "<h1>User Search</h1><p>Query: {$q}</p>";
})->name('users.search');

$router->group(['prefix' => 'admin', 'middleware' => ['auth'], 'as' => 'admin.'], function (Router $router): void {
    $router->get('/dashboard', function (): string {
        // Middleware is stored now; enforcement comes in Phase 5.
        return '<h1>Admin Dashboard</h1><p>Middleware: auth (enforced in Phase 5)</p>';
    })->name('dashboard');

    $router->get('/users/{id}', function (Request $request): string {
        return '<h1>Admin User</h1><p>ID: ' . e($request->route('id')) . '</p>';
    })->name('users.show');
});

// Phase 3 testing route (keep it to validate exception flow)
$router->get('/boom', function (): string {
    throw new RuntimeException('Intentional failure for testing.');
});

$router->group(['prefix' => 'admin', 'middleware' => ['auth'], 'as' => 'admin.'], function (Router $router): void {
    $router->get('/dashboard', function (): string {
        return '<h1>Admin Dashboard</h1><p>Protected by auth middleware.</p>';
    })->name('dashboard');
});

$router->get('/echo', function (Request $request): array {
    return ['q' => $request->query('q')];
});

$router->get('/csrf-test', function (): string {
    return view('csrf.test', ['title' => 'CSRF Test']);
})->name('csrf.test');

$router->post('/csrf-test', function (Request $request): string {
    $name = e((string) $request->input('name', ''));
    return "<h1>POST OK</h1><p>Name: {$name}</p><p><a href=\"/csrf-test\">Back</a></p>";
});


$router->get('/db-ping', function (): array {
    $row = db()->selectOne('SELECT 1 AS ok');
    return $row ?? ['ok' => 0];
});

$router->get('/db-demo', function (): array {
    db()->statement('CREATE TABLE IF NOT EXISTS demo_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL
    )');

    $id = db()->insert('INSERT INTO demo_items (name) VALUES (?)', ['Test Item']);

    $row = db()->selectOne('SELECT * FROM demo_items WHERE id = ?', [(int) $id]);

    return [
        'inserted_id' => $id,
        'row' => $row,
    ];
});

$router->get('/db-qb', function (): array {
    $id = db()->table('demo_items')->insert(['name' => 'QB Item']);

    $row = db()->table('demo_items')->where('id', (int) $id)->first();

    $updated = db()->table('demo_items')->where('id', (int) $id)->update(['name' => 'QB Updated']);

    $deleted = db()->table('demo_items')->where('id', (int) $id)->delete();

    return compact('id', 'row', 'updated', 'deleted');
});

