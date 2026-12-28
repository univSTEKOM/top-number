<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use App\Support\City;
use App\Support\PhoneNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AssistantContactInput
{
    public function __construct(private ContactImportService $importer, private SystemAuditService $audit) {}

    public function store(User $assistant, array $input): string
    {
        $input = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $input);
        $topmatch = $assistant->isTopmatch();
        $batch = filled($input['entries'] ?? null);
        $invalid = 0;

        if ($batch) {
            $data = Validator::make($input, ['entries' => ['required', 'string', 'max:1000000']])->validate();
            [$rows, $invalid] = $this->parseEntries($data['entries'], $topmatch);
            if (! $topmatch && $rows === []) {
                throw ValidationException::withMessages([
                    'entries' => 'Format baris tidak valid. Pastikan setiap baris berisi: Nama Perusahaan, Nomor HP, Kota (bukan provinsi).',
                ]);
            }
        } else {
            $rules = [
                'company_name' => ['required', 'string', 'min:2', 'max:255'],
                'phone' => ['required', 'string', 'max:255'],
            ];
            if (! $topmatch) {
                $rules['city'] = ['required', 'string', 'min:2', 'max:100'];
            }

            $data = Validator::make($input, $rules, [
                'company_name.required' => 'Nama perusahaan wajib diisi.',
                'company_name.min' => 'Nama perusahaan minimal 2 karakter.',
                'phone.required' => 'Nomor telepon wajib diisi.',
                'city.required' => 'Kota/Wilayah wajib diisi.',
                'city.min' => 'Kota/Wilayah minimal 2 karakter.',
            ])->validate();

            if (! PhoneNumber::isValid($data['phone'])) {
                throw ValidationException::withMessages(['phone' => PhoneNumber::validationMessage()]);
            }
            if (! $topmatch && ! City::isValid($data['city'])) {
                throw ValidationException::withMessages(['city' => City::validationMessage()]);
            }

            $rows = [['contact_name' => $data['company_name'], 'phone' => $data['phone'], 'city' => $data['city'] ?? null]];
        }

        $summary = $this->persist($assistant, $rows, 'assistant_contacts_input', $invalid);
        ['created' => $created, 'skipped_duplicate' => $duplicates, 'skipped_invalid' => $invalid] = $summary;

        if (! $batch && $duplicates > 0) {
            throw ValidationException::withMessages(['phone' => 'Nomor telepon ini sudah diinput dalam 7 hari terakhir.']);
        }
        if ($topmatch) {
            return "Input Topmatch selesai. Berhasil: {$created}, Duplikat: {$duplicates}, Tidak valid: {$invalid}.";
        }

        $total = $created + $duplicates + $invalid;
        $message = $batch
            ? "Input selesai. Total: {$total}, Berhasil: {$created}, Duplikat: {$duplicates}, Tidak valid: {$invalid}."
            : 'Kontak berhasil disimpan.';

        return $message.$this->formatDistribution($summary['distribution']);
    }

    public function import(User $assistant, ?UploadedFile $file): string
    {
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480']])->validate();

        try {
            $rows = $this->importer->extractRows($file);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File tidak memiliki data. Pastikan file berisi setidaknya satu baris data selain header.']);
        }

        $summary = $this->persist($assistant, $rows, 'assistant_contacts_imported');
        ['created' => $created, 'skipped_duplicate' => $duplicates, 'skipped_invalid' => $invalid] = $summary;
        $total = count($rows);

        return $assistant->isTopmatch()
            ? "Import Topmatch selesai. Total: {$total}, Berhasil: {$created}, Duplikat: {$duplicates}, Tidak valid / tanpa nama perusahaan: {$invalid}."
            : "Import selesai. Total: {$total}, Berhasil: {$created}, Duplikat: {$duplicates}, Tidak valid / data tidak lengkap: {$invalid}.".$this->formatDistribution($summary['distribution']);
    }

    private function persist(User $assistant, array $rows, string $action, int $invalid = 0): array
    {
        return DB::transaction(function () use ($assistant, $rows, $action, $invalid): array {
            $actor = User::query()->lockForUpdate()->findOrFail($assistant->id);
            abort_unless($actor->isActive() && $actor->isSubLeader() && $actor->hasValidMarketingAssignment()
                && $actor->effectiveMarketingChannel() === $assistant->effectiveMarketingChannel(), 403);

            $summary = $this->importer->importRows($rows, [
                'marketing_channel' => $actor->effectiveMarketingChannel(),
                'require_company_name' => true,
                'require_city' => ! $actor->isTopmatch(),
                'team_ids' => $actor->inputTeamIds(),
                'input_by' => $actor->id,
                'sub_leader_id' => $actor->id,
                'leader_id' => null,
            ]);
            $summary['skipped_invalid'] += $invalid;

            if ($summary['created'] > 0) {
                $this->audit->record($actor, $action, null, $actor->marketingChannelLabel().' ('.$summary['created'].' kontak)', null, [
                    'channel' => $actor->effectiveMarketingChannel(),
                    'created' => $summary['created'],
                    'skipped_duplicate' => $summary['skipped_duplicate'],
                    'skipped_invalid' => $summary['skipped_invalid'],
                ]);
            }

            return $summary;
        }, attempts: 3);
    }

    private function formatDistribution(array $distribution): string
    {
        $distribution = array_filter($distribution);
        if ($distribution === []) {
            return '';
        }

        $names = Team::whereKey(array_keys($distribution))->pluck('name', 'id');
        $parts = [];
        foreach ($distribution as $id => $count) {
            $parts[] = ($names[$id] ?? "Tim {$id}").": {$count}";
        }

        return ' | Distribusi: '.implode(', ', $parts);
    }

    private function parseEntries(string $entries, bool $topmatch): array
    {
        $rows = [];
        $invalid = 0;

        foreach (preg_split('/\r\n|\r|\n/', $entries) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if ($topmatch) {
                $parts = preg_split('/[,;|]/', $line, 2);
                $rows[] = ['contact_name' => trim($parts[0] ?? ''), 'phone' => trim($parts[1] ?? '')];

                continue;
            }

            $parts = array_map('trim', preg_split('/[,;|]/', $line) ?: []);
            if (count($parts) < 3) {
                $invalid++;

                continue;
            }

            // The last two fields are the phone and city. Company names may contain commas.
            $city = array_pop($parts);
            $phone = array_pop($parts);
            $name = trim(implode(', ', $parts));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 255 || ! PhoneNumber::isValid($phone) || ! City::isValid($city)) {
                $invalid++;

                continue;
            }

            $rows[] = ['contact_name' => $name, 'phone' => $phone, 'city' => $city];
        }

        return [$rows, $invalid];
    }
}
