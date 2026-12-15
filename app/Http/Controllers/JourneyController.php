<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\DealEvent;
use App\Models\Journey;
use App\Models\JourneyEnrollment;
use App\Models\PointsCreditEvent;
use App\Services\OneSignalService;
use App\Support\OneSignalJourneyCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class JourneyController extends Controller
{
    public function index(OneSignalService $oneSignal): View
    {
        $fetched = OneSignalJourneyCatalog::tryAll($oneSignal);

        $pointsPending = Schema::hasTable('points_credit_events')
            ? PointsCreditEvent::query()->pending()->count()
            : 0;
        $dealsOnSale = Schema::hasTable('deals')
            ? Deal::query()->where('discount', '>', 0)->count()
            : 0;
        $dealEvents24h = Schema::hasTable('deal_events')
            ? DealEvent::query()->where('detected_at', '>=', now()->subDay())->count()
            : 0;

        $deskJourneys = Schema::hasTable('journeys')
            ? Journey::query()->withCount('enrollments')->orderBy('name')->get()
            : collect();
        $deskEnrollments = Schema::hasTable('journey_enrollments')
            ? JourneyEnrollment::query()->with(['journey', 'appUser'])->latest('id')->limit(20)->get()
            : collect();

        return view('journeys.index', [
            'journeys' => $fetched['journeys'],
            'journeysError' => $fetched['error'],
            'oneSignalConfigured' => $oneSignal->isConfigured(),
            'pointsPending' => $pointsPending,
            'dealsOnSale' => $dealsOnSale,
            'dealEvents24h' => $dealEvents24h,
            'deskJourneys' => $deskJourneys,
            'deskEnrollments' => $deskEnrollments,
        ]);
    }

    public function refresh(OneSignalService $oneSignal): RedirectResponse
    {
        OneSignalJourneyCatalog::flushCache();

        if (! $oneSignal->isConfigured()) {
            return redirect()
                ->route('journeys.index')
                ->with('error', 'OneSignal is not configured.');
        }

        $fetched = OneSignalJourneyCatalog::tryAll($oneSignal);
        if ($fetched['error']) {
            return redirect()
                ->route('journeys.index')
                ->with('error', 'Could not import OneSignal journeys: '.$fetched['error']);
        }

        $count = count($fetched['journeys']);

        return redirect()
            ->route('journeys.index')
            ->with('success', 'Imported '.$count.' OneSignal journey'.($count === 1 ? '' : 's').'.');
    }
}
