<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AudiencePreviewController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ComposerAssistantController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DynamicValueController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\EmailTestController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ErrorLogController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\JourneyController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\MessagePreviewController;
use App\Http\Controllers\PointsCreditEventController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SegmentController;
use App\Http\Controllers\TagCatalogController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/assistant', [ComposerAssistantController::class, 'store'])->name('assistant.store');
    Route::post('/assistant/open', [ComposerAssistantController::class, 'open'])->name('assistant.open');
    Route::post('/assistant/segment', [ComposerAssistantController::class, 'openSegment'])->name('assistant.segment');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/search', UserSearchController::class)->name('users.search');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');

    Route::get('/segments', [SegmentController::class, 'index'])->name('segments.index');
    Route::get('/segments/background-status', [SegmentController::class, 'backgroundStatus'])->name('segments.background');
    Route::get('/segments/members', [SegmentController::class, 'members'])->name('segments.members');
    Route::post('/segments', [SegmentController::class, 'store'])->name('segments.store');
    Route::post('/segments/refresh', [SegmentController::class, 'refresh'])->name('segments.refresh');
    Route::post('/segments/local/{audience}/refresh', [SegmentController::class, 'refreshMembers'])->name('segments.local.refresh');
    Route::get('/segments/local/{audience}/refresh-status', [SegmentController::class, 'refreshStatus'])->name('segments.local.refresh-status');
    Route::delete('/segments/local/{audience}', [SegmentController::class, 'destroyLocal'])->name('segments.local.destroy');
    Route::delete('/segments/{segmentId}', [SegmentController::class, 'destroy'])->name('segments.destroy');
    Route::post('/audience/preview', AudiencePreviewController::class)->name('audience.preview');
    Route::post('/message/preview', MessagePreviewController::class)->name('message.preview');
    Route::get('/tags/keys', [TagCatalogController::class, 'keys'])->name('tags.keys');
    Route::get('/tags/samples', [TagCatalogController::class, 'samples'])->name('tags.samples');
    Route::get('/tags/property-tokens', [TagCatalogController::class, 'propertyTokens'])->name('tags.property-tokens');

    Route::get('/dynamic-values', [DynamicValueController::class, 'index'])->name('dynamic-values.index');
    Route::post('/dynamic-values', [DynamicValueController::class, 'store'])->name('dynamic-values.store');
    Route::put('/dynamic-values/{dynamicValue}', [DynamicValueController::class, 'update'])->name('dynamic-values.update');
    Route::delete('/dynamic-values/{dynamicValue}', [DynamicValueController::class, 'destroy'])->name('dynamic-values.destroy');

    Route::get('/push/create', [PushController::class, 'create'])->name('push.create');
    Route::post('/push/confirm', [PushController::class, 'confirm'])->name('push.confirm');
    Route::post('/push/revise', [PushController::class, 'revise'])->name('push.revise');
    Route::post('/push', [PushController::class, 'store'])->name('push.store');

    Route::get('/email/create', [EmailController::class, 'create'])->name('email.create');
    Route::post('/email/confirm', [EmailController::class, 'confirm'])->name('email.confirm');
    Route::post('/email/revise', [EmailController::class, 'revise'])->name('email.revise');
    Route::post('/email/test', EmailTestController::class)->middleware('throttle:20,1')->name('email.test');
    Route::post('/email', [EmailController::class, 'store'])->name('email.store');

    Route::get('/journeys', [JourneyController::class, 'index'])->name('journeys.index');
    Route::post('/journeys/refresh', [JourneyController::class, 'refresh'])->name('journeys.refresh');

    Route::get('/points-events', [PointsCreditEventController::class, 'index'])->name('points-events.index');
    Route::post('/points-events/dispatch', [PointsCreditEventController::class, 'dispatch'])->name('points-events.dispatch');

    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
    Route::get('/history/{campaign}', [HistoryController::class, 'show'])->name('history.show');
    Route::post('/history/{campaign}/cancel', [HistoryController::class, 'cancel'])->name('history.cancel');

    Route::get('/error-logs', [ErrorLogController::class, 'index'])->name('error-logs.index');

    Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('/templates/{template}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
    Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
    Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::get('/media/list', [MediaController::class, 'list'])->name('media.list');
    Route::post('/media', [MediaController::class, 'store'])->name('media.store');
    Route::put('/media/{asset}', [MediaController::class, 'update'])->name('media.update');
    Route::delete('/media/{asset}', [MediaController::class, 'destroy'])->name('media.destroy');

    Route::get('/management', [ManagementController::class, 'index'])->name('management.index');

    Route::get('/deals', [DealController::class, 'index'])->name('deals.index');
    Route::get('/deals/events', [DealController::class, 'events'])->name('deals.events');
    Route::get('/deals/events/{dealEvent}/email', [DealController::class, 'composeEmail'])->name('deals.events.email');

    Route::get('/admins', [AdminController::class, 'index'])->name('admins.index');
    Route::post('/admins', [AdminController::class, 'store'])->name('admins.store');
    Route::put('/admins/password', [AdminController::class, 'updatePassword'])->name('admins.password');
    Route::delete('/admins/{admin}', [AdminController::class, 'destroy'])->name('admins.destroy');
});
