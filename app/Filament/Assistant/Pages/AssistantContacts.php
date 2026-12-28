<?php

namespace App\Filament\Assistant\Pages;

use App\Services\AssistantContactInput;
use App\Services\AssistantContactQueries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class AssistantContacts extends AssistantPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'input-nomor';

    protected static ?string $title = 'Input Nomor';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.assistant.pages.contacts';

    public function getSubheading(): string
    {
        return static::assistant()->marketingChannelLabel();
    }

    protected function getHeaderActions(): array
    {
        $topmatch = static::assistant()->isTopmatch();
        $format = $topmatch ? 'Nama Perusahaan, Nomor HP' : 'Nama Perusahaan, Nomor HP, Kota';

        return [
            Action::make('inputSatuan')->label('Input satuan')->icon(Heroicon::OutlinedPlus)
                ->schema([
                    TextInput::make('company_name')->label('Nama perusahaan')->required()->minLength(2)->maxLength(255),
                    TextInput::make('phone')->label('Nomor HP')->inputMode('tel')->required()->maxLength(255),
                    TextInput::make('city')->label('Kota')->helperText('Isi nama kota seperti Bekasi, Solo, atau Semarang.')
                        ->hidden($topmatch)->required()->minLength(2)->maxLength(100),
                ])->modalSubmitActionLabel('Simpan kontak')
                ->action(fn (array $data, AssistantContactInput $input) => $this->saveInput($data, $input)),
            Action::make('inputMassal')->label('Input massal')->icon(Heroicon::OutlinedDocumentText)
                ->schema([
                    Textarea::make('entries')->label('Data kontak')->required()->rows(8)->maxLength(1000000)
                        ->helperText("Tempel satu kontak per baris dengan format {$format}. Pemisah dapat berupa koma, titik koma, atau pipa."),
                ])->modalSubmitActionLabel('Simpan semua kontak')
                ->action(fn (array $data, AssistantContactInput $input) => $this->saveInput($data, $input)),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(AssistantContactQueries::class)->active(static::assistant()))
            ->heading('Nomor yang diinput bulan ini')
            ->emptyStateHeading('Belum ada nomor diinput bulan ini')
            ->defaultSort('created_at', 'desc')
            ->paginationPageOptions([20])
            ->columns([
                TextColumn::make('contact_name')->label('Nama perusahaan')->placeholder('—')->wrap(),
                TextColumn::make('phone')->label('Nomor HP'),
                TextColumn::make('city')->label('Kota')->placeholder('—')->hidden(fn (): bool => static::assistant()->isTopmatch()),
                TextColumn::make('created_at')->label('Waktu input')->dateTime('d M Y H:i'),
            ]);
    }

    protected function getViewData(): array
    {
        return ['topmatch' => static::assistant()->isTopmatch()];
    }

    private function saveInput(array $data, AssistantContactInput $input): void
    {
        try {
            $message = $input->store(static::assistant(), $data);
        } catch (ValidationException $exception) {
            $prefix = $this->getMountedActionSchema()->getStatePath().'.';

            throw ValidationException::withMessages(Arr::prependKeysWith($exception->errors(), $prefix));
        }

        $this->resetPage($this->getTablePaginationPageName());
        Notification::make()->title('Hasil input nomor')->body($message)->success()->send();
    }
}
