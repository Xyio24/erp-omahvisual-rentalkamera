<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\MarketingService;

class MarketingController extends Controller
{
    public function __invoke(MarketingService $service)
    {
        return view('marketing.dashboard', ['title' => 'Dashboard Marketing'] + $service->dashboard());
    }
}
