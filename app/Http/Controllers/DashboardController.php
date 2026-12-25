<?php

namespace App\Http\Controllers;

use App\Services\DashboardRecapService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private DashboardRecapService $dashboardRecapService) {}

    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = auth()->user();

        if ($user->isOwner()) {
            return redirect('/owner');
        }

        $dashboardData = $this->dashboardRecapService->getDashboardData($user, $request);

        return view('dashboard', array_merge(['user' => $user], $dashboardData));
    }
}
