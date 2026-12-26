<?php

namespace App\Filament\Admin\Pages;

use App\Models\Team;
use App\Models\User;
use App\Services\ContactImportService;
use App\Services\SystemAuditService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

class AdminImportContacts extends Page
{
    use WithFileUploads;

    protected static ?string $slug = 'import';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional & Stok';

    protected static ?string $navigationLabel = 'Import Kontak';

    protected static ?string $title = 'Import Kontak ke Tim';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.admin.pages.admin-import-contacts';

    public ?string $teamId = null;

    public ?string $leaderId = null;

    public ?string $subLeaderId = null;

    public TemporaryUploadedFile|UploadedFile|null $file = null;

    /** @var array{created:int,skipped_duplicate:int,skipped_invalid:int,distribution?:array<int,int>}|null */
    public ?array $summary = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedTeamId(): void
    {
        $this->leaderId = null;
        $this->subLeaderId = null;
    }

    public function submitImport(ContactImportService $contactImportService): void
    {
        abort_unless(static::canAccess(), 403);

        $validated = $this->validate([
            'teamId' => ['required', Rule::exists('teams', 'id')],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480'],
            'leaderId' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_LEADER))],
            'subLeaderId' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_SUB_LEADER))],
        ], [
            'teamId.required' => 'Pilih tim tujuan terlebih dahulu.',
            'file.required' => 'Pilih file CSV/TXT/XLSX/XLS untuk diimport.',
            'file.mimes' => 'Format file harus .csv, .txt, .xlsx, atau .xls.',
        ]);

        $teamId = (int) $validated['teamId'];

        if (! empty($validated['leaderId'])) {
            $leader = User::findOrFail($validated['leaderId']);
            if ((int) $leader->team_id !== $teamId) {
                $this->addError('leaderId', 'Marketing Utama bukan anggota tim tujuan.');

                return;
            }
        }

        if (! empty($validated['subLeaderId']) && ! in_array($teamId, User::findOrFail($validated['subLeaderId'])->inputTeamIds(), true)) {
            $this->addError('subLeaderId', 'Asisten tidak ditugaskan ke tim tujuan.');

            return;
        }

        try {
            $rows = $contactImportService->extractRows($this->file);
        } catch (\RuntimeException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }

        if (empty($rows)) {
            $this->addError('file', 'File tidak memiliki data. Pastikan file berisi setidaknya satu baris data selain header.');

            return;
        }

        $actor = auth()->user();

        $summary = $contactImportService->importRows($rows, [
            'marketing_channel' => User::MARKETING_CHANNEL_TOPLOKER,
            'require_company_name' => true,
            'require_city' => true,
            'team_id' => $teamId,
            'input_by' => (int) $actor->id,
            'sub_leader_id' => ! empty($validated['subLeaderId']) ? (int) $validated['subLeaderId'] : null,
            'leader_id' => ! empty($validated['leaderId']) ? (int) $validated['leaderId'] : null,
            'imported_by_name' => $actor->name,
        ]);

        app(SystemAuditService::class)->record(
            $actor,
            'contacts_imported',
            null,
            'Team #'.$teamId,
            null,
            [
                'team_id' => $teamId,
                'created' => $summary['created'],
                'skipped_duplicate' => $summary['skipped_duplicate'],
                'skipped_invalid' => $summary['skipped_invalid'],
            ]
        );

        $this->summary = $summary;
        $this->reset('file');

        Notification::make()
            ->title('Import selesai')
            ->body("Berhasil: {$summary['created']}, Duplikat: {$summary['skipped_duplicate']}, Tidak valid / data tidak lengkap: {$summary['skipped_invalid']}.")
            ->success()
            ->send();
    }

    public function getTeamsProperty(): Collection
    {
        return Team::query()->orderBy('name')->pluck('name', 'id');
    }

    public function getTeamLeadersProperty(): Collection
    {
        if (! $this->teamId) {
            return collect();
        }

        return User::query()
            ->where('role', User::ROLE_LEADER)
            ->where('team_id', (int) $this->teamId)
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    public function getTeamAssistantsProperty(): Collection
    {
        if (! $this->teamId) {
            return collect();
        }

        $teamId = (int) $this->teamId;

        return User::query()
            ->where('role', User::ROLE_SUB_LEADER)
            ->where(fn (Builder $q) => $q
                ->whereHas('teams', fn (Builder $t) => $t->where('teams.id', $teamId))
                ->orWhere(fn (Builder $fb) => $fb->whereDoesntHave('teams')->where('team_id', $teamId)))
            ->orderBy('name')
            ->pluck('name', 'id');
    }
}
