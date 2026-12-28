<?php

namespace App\Http\Controllers;

use App\Filament\Assistant\Pages\AssistantDashboard;
use App\Filament\Leader\Pages\LeaderDashboard;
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

        if ($user->isLeader()) {
            return redirect(LeaderDashboard::getUrl(panel: 'leader'));
        }

        if ($user->isSubLeader()) {
            return redirect(AssistantDashboard::getUrl(panel: 'asisten-marketing'));
        }

        return $this->legacy($request);
    }

    public function legacy(Request $request): View
    {
        $user = $request->user();
        $dashboardData = $this->dashboardRecapService->getDashboardData($user, $request);

        return view('dashboard', array_merge(['user' => $user], $dashboardData));
    }
}
