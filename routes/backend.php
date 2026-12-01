<?php

use App\Http\Controllers\Backend\PlatformNginxWikiInfoController;
use Illuminate\Routing\Router;

/**
 * This route file is loaded in the RouteServiceProvider optionally when an env var is set.
 * You'll find that service in the Providers directory.
 *
 * @var Router $router
 */

// GET
$router->get('healthz', fn () => "It's Alive");
// widar, quickstatements and cradle still use this endpoint for OAuth. Keep it until they migrate
// DO NOT add new dependencies on this legacy endpoint.
$router->get('getWikiHostsForDomain', ['uses' => 'MediaWikiHostsController@getWikiHostsForDomain']);
// PUT
$router->put('setWikiReadOnly', ['uses' => 'WikiReadOnlyController@setWikiReadOnly']);

// PUT
$router->put('setWikiDbVersion', ['uses' => 'WikiDbVersionController@updateWikiDbVersion']);

$router->group(['prefix' => 'ingress'], function () use ($router): void {
    // GET
    $router->get('getWikiVersionForDomain', ['uses' => 'IngressController@getWikiVersionForDomain']);
});

$router->group(['prefix' => 'wiki'], function () use ($router): void {
    // GET
    $router->get('getWikiForDomain', ['uses' => 'WikiController@getWikiForDomain']);
    $router->get('platformNginxInfo', PlatformNginxWikiInfoController::class . '@getInfoForDomain');
    // PATCH
    $router->patch('updateEntityImport', ['uses' => '\App\Http\Controllers\WikiEntityImportController@update']);
});

$router->group(['prefix' => 'event'], function () use ($router): void {
    // POST
    $router->post('pageUpdate', ['uses' => 'EventController@pageUpdate']);
    $router->post('pageUpdateBatch', ['uses' => 'EventController@pageUpdateBatch']);
});

$router->group(['prefix' => 'qs'], function () use ($router): void {
    // GET
    $router->get('getBatches', ['uses' => 'QsController@getBatches']);
    // POST
    $router->post('markDone', ['uses' => 'QsController@markBatchesDone']);
    $router->post('markNotDone', ['uses' => 'QsController@markBatchesNotDone']);
});
