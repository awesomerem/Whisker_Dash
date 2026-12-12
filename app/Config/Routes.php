<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ---- public ----
$routes->get('/', 'Home::index');
$routes->get('leaderboard', 'Home::leaderboard');
$routes->get('terms', 'Home::terms');
$routes->get('privacy', 'Home::privacy');
$routes->get('health', 'Health::index');

$routes->group('', ['filter' => 'guest'], static function ($r) {
    $r->get('login', 'AuthController::login');
    $r->post('login', 'AuthController::attempt');
    $r->get('register', 'AuthController::register');
    $r->post('register', 'AuthController::store');
});
$routes->get('verify/(:segment)', 'AuthController::verify/$1');
$routes->post('logout', 'AuthController::logout');

// ---- logged-in players ----
$routes->group('', ['filter' => 'auth'], static function ($r) {
    $r->get('dashboard', 'Player::dashboard');
    $r->get('rankings', 'Player::rankings');

    $r->get('play', 'Game::play');
    $r->post('api/runs/start', 'Game::start');
    $r->post('api/runs/(:num)/finish', 'Game::finish/$1');
    $r->get('api/runs/(:num)', 'Game::show/$1');
    $r->get('api/ghost', 'Game::ghost');

    $r->get('profile', 'Profile::index');
    $r->post('profile', 'Profile::update');
    $r->post('profile/redeem', 'Profile::redeem');
    $r->get('profile/export', 'Profile::export');
    $r->post('profile/delete', 'Profile::delete');
    $r->get('api/invoices/(:num)', 'Profile::invoice/$1');
    $r->get('api/ledger/(:num)', 'Profile::ledgerEntry/$1');

    $r->get('shop', 'Shop::index');
    $r->post('shop/buy/(:num)', 'Shop::buy/$1');
    $r->post('shop/equip/(:num)', 'Shop::equip/$1');
    $r->post('shop/powerup/buy/(:num)', 'Shop::buyPowerup/$1');
    $r->post('shop/powerup/toggle/(:num)', 'Shop::togglePowerup/$1');

    $r->get('api/chat', 'Chat::poll');
    $r->post('api/chat', 'Chat::send');
    $r->post('api/chat/(:num)/report', 'Chat::report/$1');
});

// ---- platform admin console ----
$routes->group('admin', ['filter' => ['auth', 'admin'], 'namespace' => 'App\Controllers\Admin'], static function ($r) {
    $r->get('', 'Overview::index');

    $r->get('players', 'Players::index');
    $r->get('players/(:num)', 'Players::show/$1');
    $r->post('players/(:num)/status', 'Players::status/$1');

    $r->get('runs', 'Runs::index');
    $r->post('runs/(:num)/decide', 'Runs::decide/$1');

    $r->get('chat', 'ChatMod::index');
    $r->post('chat/(:num)/hide', 'ChatMod::hide/$1');
    $r->post('chat/user/(:num)/(:segment)', 'ChatMod::userAction/$1/$2');
    $r->post('chat/reports/(:num)/dismiss', 'ChatMod::dismiss/$1');

    $r->get('cards', 'Cards::index');
    $r->post('cards/generate', 'Cards::generate');
    $r->post('cards/batch/(:num)/void', 'Cards::voidBatch/$1');
    $r->post('cards/void-code', 'Cards::voidCode');

    $r->get('skins', 'Skins::index');
    $r->post('skins/save', 'Skins::save');

    $r->get('seasons', 'Seasons::index');
    $r->post('seasons/end', 'Seasons::end');

    $r->get('system', 'System::index');
});
