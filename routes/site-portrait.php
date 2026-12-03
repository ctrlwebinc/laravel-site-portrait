<?php

use Ctrlweb\SitePortrait\Http\Controllers\AdminController;
use Ctrlweb\SitePortrait\Http\Controllers\PairingCallbackController;
use Ctrlweb\SitePortrait\Http\Controllers\PortraitController;
use Ctrlweb\SitePortrait\Http\Controllers\RevokeController;
use Ctrlweb\SitePortrait\Http\Controllers\StatusController;
use Ctrlweb\SitePortrait\Http\Middleware\HandleSitePortraitRequest;
use Illuminate\Support\Facades\Route;

// Signed API: no session, no CSRF, no framework throttle; our middleware only.
Route::group([
    'prefix' => trim((string) config('site-portrait.route_prefix'), '/'),
    'domain' => config('site-portrait.route_domain'),
    'middleware' => [HandleSitePortraitRequest::class],
], function () {
    Route::get('status', StatusController::class)->name('site-portrait.status');
    Route::get('portrait', PortraitController::class)->name('site-portrait.portrait');
    Route::post('revoke', RevokeController::class)->name('site-portrait.revoke');
});

Route::get(trim((string) config('site-portrait.callback_path'), '/'), PairingCallbackController::class)
    ->middleware((array) config('site-portrait.callback_middleware', []))
    ->name('site-portrait.callback');

// Administration page (session, CSRF; access checked by AdminAccess).
if (config('site-portrait.admin.enabled', true)) {
    Route::group([
        'prefix' => trim((string) config('site-portrait.admin.path', 'site-portrait'), '/'),
        'middleware' => (array) config('site-portrait.admin.middleware', ['web']),
    ], function () {
        Route::get('/', [AdminController::class, 'show'])->name('site-portrait.admin.show');
        Route::post('connect', [AdminController::class, 'connect'])->name('site-portrait.admin.connect');
        Route::post('cancel', [AdminController::class, 'cancel'])->name('site-portrait.admin.cancel');
        Route::post('scopes', [AdminController::class, 'scopes'])->name('site-portrait.admin.scopes');
        Route::post('errors', [AdminController::class, 'errors'])->name('site-portrait.admin.errors');
        Route::post('disconnect', [AdminController::class, 'disconnect'])->name('site-portrait.admin.disconnect');
    });
}
