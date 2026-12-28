<?php

namespace App\Http\Controllers;

use App\Filament\Assistant\Pages\AssistantProfile;
use App\Filament\Leader\Pages\LeaderProfile;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\ContactCopyBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        $url = match (true) {
            $request->routeIs('subleader.profile.update') => AssistantProfile::getUrl(panel: 'asisten-marketing'),
            $request->query('panel') === 'leader' && LeaderProfile::canAccess() => LeaderProfile::getUrl(panel: 'leader'),
            default => route('profile.edit'),
        };

        return Redirect::to($url)->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                throw ValidationException::withMessages(['user' => 'Selesaikan reservasi copy sebelum menghapus akun.']);
            }
            $locked->delete();
        });
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
