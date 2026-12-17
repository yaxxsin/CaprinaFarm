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
$routes->get('account/farms', 'Account\Farms::index');
$routes->get('sync-queue', 'Sync\Queue::index');

// REST API (prd.md → Rancangan API). Endpoint per fase: plan-backend.md.
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1'], static function ($routes) {
    $routes->get('health', 'Health::index');
    $routes->post('auth/login', 'AuthController::login');
    $routes->get('photos/(:num)/file', 'PhotosController::file/$1'); // tanpa token: dicek lewat tanda tangan HMAC
    $routes->get('reports/(:num)/file', 'DashboardController::reportFile/$1');

    $routes->group('', ['filter' => 'apiauth'], static function ($routes) {
        $routes->post('auth/logout', 'AuthController::logout');
        $routes->get('auth/me', 'AuthController::me');
        $routes->post('auth/change-password', 'AuthController::changePassword');
        $routes->get('users', 'UsersController::index');
        $routes->post('users', 'UsersController::create');
        $routes->patch('users/(:num)', 'UsersController::update/$1');
        $routes->get('farms', 'FarmsController::index');
        $routes->post('farms', 'FarmsController::create');
        $routes->patch('farms/(:num)', 'FarmsController::update/$1');
        $routes->delete('farms/(:num)', 'FarmsController::delete/$1');
        $routes->post('barns', 'FarmsController::createBarn');
        $routes->patch('barns/(:num)', 'FarmsController::updateBarn/$1');
        $routes->get('master/(farms|barns|breeds|vaccine-types|feed-types)', 'AnimalsController::master/$1');
        $routes->get('animals', 'AnimalsController::index');
        $routes->get('animals/(:num)', 'AnimalsController::show/$1');
        $routes->patch('animals/(:num)', 'AnimalsController::update/$1');
        $routes->get('animals/(:num)/timeline', 'AnimalsController::timeline/$1');
        $routes->get('animals/(:num)/scans', 'AnimalsController::scans/$1');
        $routes->post('animals/(:num)/photos', 'PhotosController::create/$1');
        $routes->get('scan/(:segment)', 'AnimalsController::scan/$1');
        $routes->get('photos/(:num)/url', 'PhotosController::url/$1');
        $routes->post('sync', 'SyncController::index');
        $routes->get('dashboard/summary', 'DashboardController::summary');
        $routes->get('alerts', 'DashboardController::alerts');
        $routes->get('feedings', 'DashboardController::feedings');
        $routes->post('reports', 'DashboardController::createReport');
        $routes->get('reports', 'DashboardController::reports');
        $routes->get('reports/(:num)/download', 'DashboardController::download/$1');
    });
    if (ENVIRONMENT === 'testing') {
        $routes->post('_test/reset', 'TestReset::index'); // hanya untuk tes kontrak (tests/js)
    }
});
