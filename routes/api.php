<?php

use App\Http\Controllers\Api\DealEventController;
use App\Http\Controllers\Api\PushDeviceController;
use App\Http\Controllers\Api\PushEventController;
use App\Http\Controllers\Api\RevenueCatWebhookController;
use App\Http\Middleware\VerifyDealsApiKey;
use App\Http\Middleware\VerifyFirebaseIdToken;
use App\Http\Middleware\VerifyRevenueCatWebhook;
use Illuminate\Support\Facades\Route;

Route::post('/revenuecat/webhook', [RevenueCatWebhookController::class, 'store'])
    ->middleware(VerifyRevenueCatWebhook::class)
    ->name('api.revenuecat.webhook');

Route::middleware(['throttle:push-api', VerifyFirebaseIdToken::class])->prefix('push')->group(function () {
    Route::post('/devices', [PushDeviceController::class, 'store'])->name('api.push.devices.store');
    Route::delete('/devices', [PushDeviceController::class, 'destroy'])->name('api.push.devices.destroy');
    Route::post('/events', [PushEventController::class, 'store'])->name('api.push.events.store');
});

Route::middleware(VerifyDealsApiKey::class)->prefix('deals')->group(function () {
    Route::get('/events', [DealEventController::class, 'index'])->name('api.deals.events');
    Route::get('/events/summary', [DealEventController::class, 'summary'])->name('api.deals.events.summary');
    Route::get('/events/{dealEvent}', [DealEventController::class, 'show'])->name('api.deals.events.show');
});
