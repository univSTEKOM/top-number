<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\Team;
use App\Models\User;
use App\Services\ContactImportService;
use App\Services\SystemAuditService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserManagementController extends Controller
{
    public const DEFAULT_RESET_PASSWORD = 'toploker@01';

    public function index(): View
    {
        // Leaders grouped by marketing channel
        $leadersToploker = User::where('role', User::ROLE_LEADER)
            ->where(function ($q) {
                $q->where('marketing_channel', User::MARKETING_CHANNEL_TOPLOKER)
                    ->orWhereNull('marketing_channel');
            })
            ->withCount('subLeaders')
            ->orderBy('name')
            ->get();

        $leadersTopmatch = User::where('role', User::ROLE_LEADER)
            ->where('marketing_channel', User::MARKETING_CHANNEL_TOPMATCH)
            ->orderBy('name')
            ->get();

        $leadersKerjaMalam = User::where('role', User::ROLE_LEADER)
            ->where('marketing_channel', User::MARKETING_CHANNEL_KERJA_MALAM)
            ->orderBy('name')
            ->get();

        $subLeadersToploker = User::where('role', User::ROLE_SUB_LEADER)
            ->where(function ($q) {
                $q->where('marketing_channel', User::MARKETING_CHANNEL_TOPLOKER)
                    ->orWhereNull('marketing_channel');
            })
            ->with(['leader:id,name', 'teams'])
            ->orderBy('name')
            ->get();

        $subLeadersTopmatch = User::where('role', User::ROLE_SUB_LEADER)
            ->where('marketing_channel', User::MARKETING_CHANNEL_TOPMATCH)
            ->with(['leader:id,name', 'teams'])
            ->orderBy('name')
            ->get();

        return view('superadmin.users.index', [
            'invalidChannelLeaders' => User::where('role', User::ROLE_LEADER)->whereNotNull('marketing_channel')->whereNotIn('marketing_channel', User::allMarketingChannels())->orderBy('name')->get(),
            'leaders' => $leadersToploker,          // Toploker marketing utama
            'leadersTopmatch' => $leadersTopmatch,          // Topmatch marketing utama
            'leadersKerjaMalam' => $leadersKerjaMalam,        // Kerja Malam marketing utama
            'subLeaders' => $subLeadersToploker,       // Toploker asisten marketing
            'subLeadersToploker' => $subLeadersToploker,
            'subLeadersTopmatch' => $subLeadersTopmatch,       // Topmatch asisten marketing
            'teams' => Schema::hasTable('teams')
                ? Team::withCount(['members', 'leaders', 'subLeaders'])->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')],
        ]);

        $team = Team::create($validated);

        app(SystemAuditService::class)->record(
            $request->user(),
            'team_created',
            $team,
            $team->name,
            null,
            ['name' => $team->name]
        );

        return back()->with('success', 'Tim berhasil dibuat.');
    }

    public function storeLeader(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            ...$this->leaderAssignmentRules(),
        ]);

        $leader = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($validated['password']),
            'role' => User::ROLE_LEADER,
            'team_id' => $validated['team_id'] ?? null,
            'marketing_channel' => $validated['marketing_channel'],
        ]);

        app(SystemAuditService::class)->record(
            $request->user(),
            'user_created',
            $leader,
            $leader->name,
            null,
            [
                'role' => $leader->role,
                'team_id' => $leader->team_id,
                'marketing_channel' => $leader->marketing_channel,
            ]
        );

        $channelLabel = match ($validated['marketing_channel']) {
            User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
            User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
            default => 'Toploker',
        };

        return back()->with('success', "Marketing Utama {$channelLabel} berhasil dibuat.");
    }

    public function storeSubLeader(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'marketing_channel' => ['required', Rule::in([User::MARKETING_CHANNEL_TOPLOKER, User::MARKETING_CHANNEL_TOPMATCH])],
            'team_ids' => ['required', 'array', 'min:1'],
            'team_ids.*' => [Rule::exists('teams', 'id')],
            'leader_id' => [
                Rule::when(
                    $request->input('marketing_channel') === User::MARKETING_CHANNEL_TOPMATCH,
                    ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_LEADER)->where('marketing_channel', User::MARKETING_CHANNEL_TOPMATCH))],
                    ['nullable']
                ),
            ],
        ]);

        $channel = $validated['marketing_channel'];
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($validated['password']),
            'role' => User::ROLE_SUB_LEADER,
            'team_id' => $validated['team_ids'][0],
            'leader_id' => $channel === User::MARKETING_CHANNEL_TOPMATCH ? ($validated['leader_id'] ?? null) : null,
            'marketing_channel' => $channel,
        ]);

        if (! empty($validated['team_ids'])) {
            $user->teams()->sync($validated['team_ids']);
        }

        app(SystemAuditService::class)->record(
            $request->user(),
            'user_created',
            $user,
            $user->name,
            null,
            [
                'role' => $user->role,
                'team_ids' => $validated['team_ids'],
                'marketing_channel' => $user->marketing_channel,
                'leader_id' => $user->leader_id,
            ]
        );

        $channelLabel = $channel === User::MARKETING_CHANNEL_TOPMATCH ? 'Topmatch' : 'Toploker';

        return back()->with('success', "Asisten Marketing {$channelLabel} berhasil dibuat.");
    }

    public function assignTeam(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isLeader() || $user->isSubLeader(), 403);
        if ($user->isLeader()) {
            $validated = $request->validate(['team_id' => ['required', Rule::exists('teams', 'id')], 'marketing_channel' => ['sometimes', 'required', Rule::in(User::allMarketingChannels())]]);
            DB::transaction(function () use ($request, $user, $validated): void {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if (ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                    throw ValidationException::withMessages(['team_id' => 'Selesaikan reservasi copy sebelum mengubah tim atau channel.']);
                }
                $old = [
                    'team_id' => $locked->team_id,
                    'marketing_channel' => $locked->marketing_channel,
                ];
                $assignment = $validated + ['marketing_channel' => $locked->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER];
                $assignment = Validator::make($assignment, $this->leaderAssignmentRules())->validate();
                $locked->update($assignment);

                app(SystemAuditService::class)->record(
                    $request->user(),
                    'user_assignment_updated',
                    $locked,
                    $locked->name,
                    $old,
                    [
                        'team_id' => $locked->team_id,
                        'marketing_channel' => $locked->marketing_channel,
                    ]
                );
            });
        } else {
            $validated = $request->validate([
                'team_ids' => ['required', 'array', 'min:1'],
                'team_ids.*' => ['required', 'integer', 'distinct', Rule::exists('teams', 'id')],
                'leader_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_LEADER)->where('marketing_channel', $user->marketing_channel))],
            ]);
            DB::transaction(function () use ($request, $user, $validated): void {
                $old = [
                    'team_ids' => $user->inputTeamIds(),
                    'leader_id' => $user->leader_id,
                ];
                $user->teams()->sync($validated['team_ids']);
                $user->update(['team_id' => $validated['team_ids'][0], 'leader_id' => $validated['leader_id'] ?? null]);

                app(SystemAuditService::class)->record(
                    $request->user(),
                    'user_assignment_updated',
                    $user,
                    $user->name,
                    $old,
                    [
                        'team_ids' => $validated['team_ids'],
                        'leader_id' => $user->leader_id,
                    ]
                );
            });
        }

        return back()->with('success', 'Penugasan tim diperbarui. Kepemilikan kontak lama tidak diubah.');
    }

    private function leaderAssignmentRules(): array
    {
        return [
            'team_id' => ['required', Rule::exists('teams', 'id')],
            'marketing_channel' => ['required', Rule::in(User::allMarketingChannels())],
        ];
    }

    public function importForm(): View
    {
        return view('superadmin.import', [
            'teams' => Team::orderBy('name')->get(),
        ]);
    }

    public function import(Request $request, ContactImportService $contactImportService): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', Rule::exists('teams', 'id')],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
            'leader_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_LEADER))],
            'sub_leader_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_SUB_LEADER))],
        ]);

        if (! empty($validated['leader_id'])) {
            $leader = User::findOrFail($validated['leader_id']);
            if ((int) $leader->team_id !== (int) $validated['team_id']) {
                throw ValidationException::withMessages(['leader_id' => 'Marketing Utama bukan anggota tim tujuan.']);
            }
        }
        if (! empty($validated['sub_leader_id']) && ! in_array((int) $validated['team_id'], User::findOrFail($validated['sub_leader_id'])->inputTeamIds(), true)) {
            throw ValidationException::withMessages(['sub_leader_id' => 'Asisten tidak ditugaskan ke tim tujuan.']);
        }

        try {
            $rows = $contactImportService->extractRows($request->file('file'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if (empty($rows)) {
            return back()->withErrors(['file' => 'File tidak memiliki data. Pastikan file berisi setidaknya satu baris data selain header.']);
        }

        $summary = $contactImportService->importRows($rows, [
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'require_company_name' => true,
            'require_city' => true,
            'team_id' => $validated['team_id'],
            'input_by' => (int) Auth::id(),
            'sub_leader_id' => $validated['sub_leader_id'] ?? null,
            'leader_id' => $validated['leader_id'] ?? null,
            'imported_by_name' => Auth::user()->name,
        ]);

        app(SystemAuditService::class)->record(
            $request->user(),
            'contacts_imported',
            null,
            'Team #'.$validated['team_id'],
            null,
            [
                'team_id' => (int) $validated['team_id'],
                'created' => $summary['created'],
                'skipped_duplicate' => $summary['skipped_duplicate'],
                'skipped_invalid' => $summary['skipped_invalid'],
            ]
        );

        return back()->with(
            'success',
            "Import selesai. Berhasil: {$summary['created']}, Duplikat: {$summary['skipped_duplicate']}, Tidak valid / data tidak lengkap: {$summary['skipped_invalid']}."
        );
    }

    public function resetPassword(Request $request, User $user): RedirectResponse|JsonResponse
    {
        if (! in_array($user->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)) {
            $message = 'Hanya password user marketing yang dapat direset.';

            if ($request->wantsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 403);
            }

            return back()->withErrors(['user' => $message]);
        }

        $user->forceFill([
            'password' => Hash::make(self::DEFAULT_RESET_PASSWORD),
            'remember_token' => Str::random(60),
        ])->save();

        app(SystemAuditService::class)->record(
            $request->user(),
            'user_password_reset',
            $user,
            $user->name
        );

        $message = "Password {$user->name} berhasil direset ke password default.";

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse|JsonResponse
    {
        // Only allow deleting marketing users (leaders or assistants)
        if (! in_array($user->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)) {
            if ($request->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Hanya user marketing yang dapat dihapus.',
                ], 403);
            }

            return back()->withErrors(['user' => 'Hanya user marketing yang dapat dihapus.']);
        }

        DB::transaction(function () use ($request, $user): void {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (ContactCopyBatch::where('user_id', $user->id)->unresolved()->exists()) {
                throw ValidationException::withMessages(['user' => 'Selesaikan reservasi copy sebelum menghapus akun.']);
            }
            // If deleting a marketing utama (leader), detach it from its sub-leaders and contacts
            if ($user->role === User::ROLE_LEADER) {
                User::where('leader_id', $user->id)->update(['leader_id' => null]);
                Contact::where('leader_id', $user->id)->update(['leader_id' => null]);
            }

            // If deleting an asisten marketing, detach it from contacts
            if ($user->role === User::ROLE_SUB_LEADER) {
                Contact::where('sub_leader_id', $user->id)->update(['sub_leader_id' => null]);
            }

            $snapshot = [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'team_id' => $user->team_id,
                'marketing_channel' => $user->marketing_channel,
            ];

            $user->delete();

            app(SystemAuditService::class)->record(
                $request->user(),
                'user_deleted',
                $user,
                $snapshot['name'],
                $snapshot
            );

        });

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Data user berhasil dihapus.',
            ]);
        }

        return back()->with('success', 'User marketing berhasil dihapus.');
    }
}
