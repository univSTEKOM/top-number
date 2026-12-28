<?php

namespace App\Http\Controllers\Auth;

use App\Filament\Assistant\Pages\AssistantDashboard;
use App\Filament\Leader\Pages\LeaderDashboard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        if ($user && Schema::hasColumn('users', 'last_activity_at')) {
            DB::table('users')->where('id', $user->id)->update(['last_activity_at' => now()]);
        }

        if ($user?->isOwner()) {
            return redirect()->intended('/owner');
        }

        if ($user?->isSuperAdmin()) {
            return redirect()->intended('/admin');
        }

        if ($user?->isLeader()) {
            return redirect()->intended(LeaderDashboard::getUrl(panel: 'leader'));
        }

        if ($user?->isSubLeader() && $user->hasValidMarketingAssignment()) {
            return redirect()->intended(AssistantDashboard::getUrl(panel: 'asisten-marketing'));
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
