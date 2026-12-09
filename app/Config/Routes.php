<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 *
 * Halaman web (kerangka PWA). API backend nanti di grup 'api/v1' (lihat prd.md → Rancangan API).
 */
$routes->get('/', static fn () => redirect()->to('dashboard'));
$routes->get('login', 'Login\Login::index');
$routes->get('dashboard', 'Dashboard\Home::index');
$routes->get('livestock', 'Livestock\Animals::index');
$routes->get('livestock/detail', 'Livestock\Animals::detail');
$routes->get('livestock/register', 'Livestock\Animals::register');
$routes->get('feeding', 'Feeding\Feedings::index');
$routes->get('report', 'Report\Reports::index');
$routes->get('account', 'Account\Profile::index');
$routes->get('account/users', 'Account\Users::index');
$routes->get('sync-queue', 'Sync\Queue::index');

// REST API (prd.md → Rancangan API). Endpoint per fase: plan-backend.md.
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1'], static function ($routes) {
    $routes->get('health', 'Health::index');
    if (ENVIRONMENT === 'testing') {
        $routes->post('_test/reset', 'TestReset::index'); // hanya untuk tes kontrak (tests/js)
    }
});
