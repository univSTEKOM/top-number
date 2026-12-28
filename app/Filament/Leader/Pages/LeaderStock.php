<?php

namespace App\Filament\Leader\Pages;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Services\ActivitySummaryService;
use App\Services\ContactFilter;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class LeaderStock extends LeaderPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'stok';

    protected static ?string $title = 'Stok Nomor';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.leader.pages.stock';

    #[Locked]
    public array $dateFilters = [];

    #[Locked]
    public array $listFilters = [];

    #[Locked]
    public ?int $assistantId = null;

    public function mount(): void
    {
        [, $this->dateFilters, $this->listFilters, $this->assistantId] = ContactFilter::leaderStock(request());
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $leader = $this->leader();

                return ContactFilter::leaderStockQuery($leader, $this->dateFilters, $this->listFilters, $this->assistantId)
                    ->with(['subLeader:id,name', 'inputBy:id,name', 'contactChannelHistories'])
                    ->addSelect(['leader_clipboard_copy' => MarketingActivity::clipboardByLeader($leader)
                        ->whereColumn('original_contact_id', 'contacts.id')->selectRaw('1')->limit(1)]);
            })
            ->defaultSort('contacts.created_at', 'desc')
            ->paginationPageOptions([10, 20, 50, 100])
            ->defaultPaginationPageOption($this->listFilters['per_page'] ?? 20)
            ->selectCurrentPageOnly()
            ->selectableRecordsQuery(fn (Builder $query): Builder => $query->availableForCopy())
            ->heading('Daftar nomor')
            ->description('Pilih nomor siap copy pada halaman ini. Ekspor CSV mengikuti filter dan menyamarkan nomor.')
            ->emptyStateHeading('Tidak ada stok untuk filter ini')
            ->columns([
                TextColumn::make('contact_name')->label('Perusahaan')->placeholder('—')->wrap(),
                TextColumn::make('masked_phone')->label('Nomor')->state(fn (Contact $record) => '****'.substr($record->phone, -4)),
                TextColumn::make('city')->label('Kota')->placeholder('—'),
                TextColumn::make('input_source')->label('Input oleh')->state(fn (Contact $record) => $record->inputBy?->name ?? $record->subLeader?->name)->placeholder('—'),
                TextColumn::make('shared_status')->label('Status stok')->state(fn (Contact $record) => $record->stockStatusLabel())
                    ->badge()->color(fn (string $state): string => match ($state) {
                        'Belum Dihubungi' => 'gray',
                        'Sudah Dihubungi' => 'success',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')->label('Tanggal input')->dateTime('d M Y H:i'),
            ])
            ->recordActions([
                Action::make('copyNumber')->label('Copy nomor')->icon(Heroicon::OutlinedClipboard)
                    ->visible(fn (Contact $record): bool => $this->getTable()->isRecordSelectable($record))
                    ->alpineClickHandler(fn (Contact $record): string => "\$dispatch('contact-copy-request', { ids: [".(int) $record->id.'] })'),
                Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('gray')->visible(fn (Contact $record): bool => (bool) $record->leader_clipboard_copy)
                    ->url(fn (Contact $record): string => route('leader.contacts.whatsapp', $record))->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkAction::make('copySelected')->label('Copy nomor terpilih')->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->alpineClickHandler("\$dispatch('contact-copy-request', { ids: getRecordsOnPage().filter(key => isRecordSelected(key)) })"),
            ]);
    }

    protected function getViewData(): array
    {
        $leader = $this->leader();

        return [
            'leader' => $leader,
            'filters' => $this->dateFilters + $this->listFilters + ['sub_leader_id' => $this->assistantId],
            'assistants' => ContactFilter::stockAssistantOptions($leader, $this->dateFilters, $this->listFilters),
            'cities' => Contact::activeTeamStock($leader)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            'months' => app(ActivitySummaryService::class)->teamByMonth($leader->stockTeamId()),
            'pendingBatches' => ContactCopyBatch::pendingForLeader($leader)->get(),
        ];
    }
}
