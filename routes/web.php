<?php
use App\Http\Controllers\{AppController as A, FleetController as F, UserController as U};
use App\Http\Middleware\FleetLogin;
use Illuminate\Support\Facades\Route;

Route::view('/login', 'login')->name('login');
Route::get('/wait', [\App\Http\Controllers\SecurityController::class, 'wait']);
Route::post('/login', [\App\Http\Controllers\SecurityController::class, 'login'])->middleware('throttle:5,1');
Route::post('/logout', [U::class, 'logout']);

Route::middleware(FleetLogin::class)->group(function () {
    $x = \App\Http\Controllers\SecurityController::class;
    Route::get('/', [$x, 'dashboard']);
    Route::get('/security', [$x, 'index']);
    Route::post('/security', [$x, 'update']);
    Route::get('/servers/new', [F::class, 'index']);
    Route::post('/servers', [F::class, 'store']);
    Route::get('/servers/{id}', [A::class, 'index']);
    Route::delete('/servers/{id}', [F::class, 'destroy']);
    Route::post('/servers/{id}/items', [F::class, 'addItem']);
    Route::delete('/servers/{id}/items/{item}', [F::class, 'removeItem']);
    Route::post('/servers/{id}/action', [F::class, 'action']);
    Route::get('/servers/{id}/apps', [A::class, 'index']);
    Route::post('/servers/{id}/apps', [A::class, 'add']);
    Route::post('/servers/{id}/apps/power', [A::class, 'power']);
    Route::get('/servers/{id}/apps/config', [A::class, 'edit']);
    Route::post('/servers/{id}/apps/config', [A::class, 'save']);
    Route::post('/servers/{id}/settings', [F::class, 'settings']);
    $t = \App\Http\Controllers\ToolsController::class;
    Route::get('/servers/{id}/{tool}', [$t, 'show'])->whereIn('tool', ['deploy', 'terminal', 'database']);
    Route::post('/servers/{id}/deploy', [$t, 'deploy']);
    Route::post('/servers/{id}/terminal', [$t, 'terminal']);
    Route::post('/servers/{id}/power', [$t, 'power']);
    Route::post('/servers/{id}/database', [$t, 'database']);
    $c = \App\Http\Controllers\HostingController::class;
    Route::get('/hosting', [$c, 'index']);
    Route::post('/hosting', [$c, 'store']);
    Route::get('/hosting/{id}', [$c, 'show']);
    Route::delete('/hosting/{id}', [$c, 'destroy']);
    Route::post('/hosting/{id}/database', [$c, 'database']);
    Route::get('/hosting/{id}/file', [$c, 'edit']);
    Route::post('/hosting/{id}/file', [$c, 'save']);
    Route::get('/users', [U::class, 'index']);
    Route::post('/users', [U::class, 'store']);
    Route::post('/users/{id}', [U::class, 'update']);
    Route::post('/users/{id}/access', [U::class, 'grant']);
    Route::delete('/access/{id}', [U::class, 'revoke']);
});
