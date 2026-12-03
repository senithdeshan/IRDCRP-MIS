<?php

namespace App\Http\Controllers;

use App\Models\CercInfrastructureAsset;
use App\Support\SimpleXlsxWorkbook;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CercInfrastructureExcelController extends Controller
{
    private const FIELDS = [
        'institution' => 'Institution',
        'programme_type' => 'Programme Type',
        'contract_status' => 'Contract Status',
        'province' => 'Province',
        'district' => 'District',
        'ds_division' => 'DSD',
        'asc' => 'ASC',
        'tank_name' => 'Scheme Name',
        'progress' => 'Progress (%)',
        'civil_cost' => 'Civil Cost (LKR)',
        'preliminaries_cost' => 'Preliminaries (LKR)',
        'direct_cost' => 'Direct Cost (LKR)',
        'vat_18' => 'VAT 18% (LKR)',
        'contingencies_cost' => 'Contingencies (LKR)',
        'total_cost_estimate' => 'Total Cost Estimate (LKR)',
        'awarded_civil_cost' => 'Awarded Amount - Civil Cost (LKR)',
        'awarded_preliminaries_cost' => 'Awarded Amount - Preliminaries (LKR)',
        'awarded_amount_without_vat_contingencies' => 'Awarded Amount without VAT & Contingencies (LKR)',
        'advance_imprest' => 'Advance / Imprest (LKR)',
        'provisional_sum' => 'Provisional Sum (LKR)',
        'category' => 'Category',
        'year' => 'Year',
        'size' => 'Size',
        'beneficiary_families' => 'Beneficiary Families',
        'command_area_ac' => 'Command Area (Ac)',
        'lot' => 'Lot',
        'cluster' => 'Cluster',
        'date_of_award' => 'Date of Award',
        'agreement_sign_date' => 'Agreement Sign Date',
        'contract_period_days' => 'Contract Period (Days)',
        'completion_date' => 'Completion Date',
        'contract_number' => 'Contract Number',
        'contractor_name' => 'Contractor Name',
        'contractor_address' => 'Contractor Address',
        'contractor_contact_number' => 'Contractor Contact Number',
        'emp_clearance_received_date' => 'EMP Clearance Received Date',
        'smp_clearance_received_date' => 'SMP Clearance Received Date',
        'esmp_submitted_to_procurement_date' => 'Date of ESMP Submitted to Procurement Division',
    ];

    public function template(Request $request, SimpleXlsxWorkbook $workbook): StreamedResponse
    {
        $type = $this->tankType($request);
        $content = $workbook->write([ucfirst($type).'_Tank' => [array_values(self::FIELDS)]]);

        return response()->streamDownload(fn () => print $content, "cerc-{$type}-tank-template.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function export(Request $request, SimpleXlsxWorkbook $workbook): StreamedResponse
    {
        $type = $this->tankType($request);
        $rows = [array_values(self::FIELDS)];
        foreach (CercInfrastructureAsset::query()->where('tank_type', $type)->orderBy('tank_name')->get() as $asset) {
            $row = [];
            foreach (array_keys(self::FIELDS) as $field) {
                $value = $asset->{$field};
                $row[] = $value instanceof Carbon ? $value->toDateString() : ($value ?? '');
            }
            $rows[] = $row;
        }

        $content = $workbook->write([ucfirst($type).'_Tank' => $rows]);

        return response()->streamDownload(fn () => print $content, "cerc-{$type}-tank-records.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $request, SimpleXlsxWorkbook $workbook): RedirectResponse
    {
        $request->validate(['excel_file' => ['required', 'file', 'max:20480', 'mimes:xlsx']]);
        $type = $this->tankType($request);
        $sheets = $workbook->read($request->file('excel_file')->getRealPath());
        if (isset($sheets['A_Scheme'])) {
            return $this->importStructured($sheets, $type, $request);
        }
        $rows = $sheets[ucfirst($type).'_Tank'] ?? $sheets['Minor_Tank'] ?? null;
        if (! is_array($rows) || $rows === []) {
            throw ValidationException::withMessages(['excel_file' => 'The workbook must contain a Minor_Tank sheet with the downloaded template headers.']);
        }

        $headerRowNumber = array_key_first($rows);
        $headers = $rows[$headerRowNumber];
        $indexes = [];
        foreach (self::FIELDS as $field => $label) {
            $expected = $this->normalizeHeader($label);
            foreach ($headers as $index => $header) {
                if ($this->normalizeHeader((string) $header) === $expected) {
                    $indexes[$field] = $index;
                    break;
                }
            }
        }
        if (! isset($indexes['tank_name'])) {
            $this->rowError((int) $headerRowNumber, 'Missing required column: Scheme Name. Download a fresh template and keep its headers.');
        }

        $records = [];
        foreach ($rows as $rowNumber => $row) {
            if ($rowNumber === $headerRowNumber || collect($row)->every(fn ($value) => trim((string) $value) === '')) {
                continue;
            }
            $record = [];
            foreach ($indexes as $field => $index) {
                $value = trim((string) ($row[$index] ?? ''));
                $record[$field] = $value === '' ? null : $value;
            }
            if (! filled($record['tank_name'] ?? null)) {
                $this->rowError((int) $rowNumber, 'Scheme Name is required.');
            }
            foreach (['date_of_award', 'agreement_sign_date', 'completion_date', 'emp_clearance_received_date', 'smp_clearance_received_date', 'esmp_submitted_to_procurement_date'] as $dateField) {
                if (filled($record[$dateField] ?? null)) {
                    $record[$dateField] = $this->excelDate($record[$dateField], (int) $rowNumber);
                }
            }
            $record = $this->validateRecord($record, (int) $rowNumber);
            $records[] = ['row' => (int) $rowNumber, 'data' => $record];
        }

        if ($records === []) {
            throw ValidationException::withMessages(['excel_file' => 'Add at least one scheme row to the workbook.']);
        }

        $counts = DB::transaction(function () use ($records, $request): array {
            $counts = ['added' => 0, 'updated' => 0];
            $seen = [];
            foreach ($records as $entry) {
                $data = $entry['data'];
                $key = mb_strtolower(trim($data['tank_name']));
                if (isset($seen[$key])) {
                    $this->rowError($entry['row'], 'Scheme Name appears more than once in this workbook.');
                }
                $seen[$key] = true;
                $asset = CercInfrastructureAsset::query()->where('tank_type', $type)->whereRaw('LOWER(tank_name) = ?', [$key])->first();
                $isNew = ! $asset;
                $data['tank_type'] = $type;
                if ($isNew) {
                    $data['created_by'] = $request->user()->id;
                    $asset = new CercInfrastructureAsset;
                }
                $asset->fill($data)->save();
                $counts[$isNew ? 'added' : 'updated']++;
            }

            return $counts;
        });

        return redirect()->route('cerc-assets.index', ['tank_type' => $type])
            ->with('status', "Excel import complete: {$counts['added']} schemes added, {$counts['updated']} updated.")
            ->with('import_summary', ['column_count' => count($indexes)]);
    }

    private function importStructured(array $sheets, string $type, Request $request): RedirectResponse
    {
        $definitions = [
            'A_Scheme' => ['tank_registration_number' => 'Tank Registration Number', 'tank_name' => 'Tank Name'],
            'B_CAC' => ['tank_registration_number' => 'Tank Registration Number', 'cmc_name' => 'CMC Name', 'cac_name' => 'CAC Name', 'member_name' => 'CAC Member Name', 'position' => 'Member Position', 'nic_number' => 'Member NIC Number', 'gender' => 'Member Gender', 'contact_number' => 'Member Contact Number'],
            'C_Organization' => ['tank_registration_number' => 'Tank Registration Number', 'name' => 'Name of Farmer Organization', 'legal_registration_status' => 'Legal / Registration Status', 'registration_number' => 'Registration Number', 'registration_date' => 'Registration Date', 'address' => 'Address', 'contact_number' => 'Organization Contact Number', 'email' => 'Email Address', 'total_members' => 'Total Number of Members above available'],
            'D_Members' => ['tank_registration_number' => 'Tank Registration Number', 'name_with_initials' => 'Name with Initials', 'gender' => 'Gender', 'nic_number' => 'NIC', 'phone_number' => 'Phone Number', 'address' => 'Address', 'land_extent_acres' => 'Land Extent (acres)', 'role_in_organization' => 'Role in Farmer Organization'],
        ];
        $parsed = [];
        foreach ($definitions as $sheet => $fields) {
            $rows = $sheets[$sheet] ?? [];
            if ($rows === []) {
                continue;
            }
            $headerNo = array_key_first($rows);
            $headers = $rows[$headerNo];
            $map = [];
            foreach ($fields as $field => $label) {
                foreach ($headers as $i => $header) {
                    if ($this->normalizeHeader((string) $header) === $this->normalizeHeader($label)) {
                        $map[$field] = $i;
                        break;
                    }
                }
            }
            if (! isset($map['tank_registration_number'])) {
                $this->rowError((int) $headerNo, "Missing Tank Registration Number column in {$sheet}.");
            }
            foreach ($rows as $number => $row) {
                if ($number === $headerNo || collect($row)->every(fn ($v) => trim((string) $v) === '')) {
                    continue;
                }
                $record = [];
                foreach ($map as $field => $i) {
                    $record[$field] = trim((string) ($row[$i] ?? '')) ?: null;
                }
                $reg = mb_strtolower((string) $record['tank_registration_number']);
                if ($sheet === 'A_Scheme') {
                    if (! $record['tank_registration_number'] || ! $record['tank_name']) {
                        $this->rowError((int) $number, 'Tank Registration Number and Tank Name are required.');
                    }
                    $parsed[$reg]['scheme'] = $record;
                } elseif ($sheet === 'B_CAC') {
                    $parsed[$reg]['cac'][] = $record;
                } elseif ($sheet === 'C_Organization') {
                    $parsed[$reg]['organization'] = $record;
                } else {
                    $parsed[$reg]['members'][] = $record;
                }
            }
        }
        if ($parsed === []) {
            throw ValidationException::withMessages(['excel_file' => 'The workbook has no scheme rows.']);
        }

        DB::transaction(function () use ($parsed, $type, $request): void {
            foreach ($parsed as $item) {
                if (! isset($item['scheme'])) {
                    continue;
                }
                $scheme = $item['scheme'];
                $asset = CercInfrastructureAsset::query()->where('tank_type', $type)->where('tank_registration_number', $scheme['tank_registration_number'])->first();
                if (! $asset) {
                    $asset = new CercInfrastructureAsset(['tank_type' => $type, 'created_by' => $request->user()->id]);
                }
                $asset->fill($scheme)->save();
                if (array_key_exists('cac', $item)) {
                    $asset->cacMembers()->delete();
                    foreach ($item['cac'] as $member) {
                        $asset->cacMembers()->create(collect($member)->except('tank_registration_number')->all());
                    }
                }
                if (isset($item['organization'])) {
                    $org = $item['organization'];
                    $members = $item['members'] ?? [];
                    $organization = $asset->farmerOrganization()->updateOrCreate([], [
                        'name' => $org['name'] ?? 'Farmer Organization', 'legal_registration_status' => $org['legal_registration_status'] ?? 'Not stated',
                        'registration_number' => $org['registration_number'], 'registration_date' => $org['registration_date'], 'address' => $org['address'],
                        'contact_number' => $org['contact_number'], 'email' => $org['email'], 'total_members' => $org['total_members'] ?? count($members), 'created_by' => $request->user()->id,
                    ]);
                    $organization->members()->delete();
                    foreach ($members as $member) {
                        $organization->members()->create(collect($member)->except('tank_registration_number')->all());
                    }
                }
            }
        });

        return redirect()->route('cerc-assets.index', ['tank_type' => $type])->with('status', 'CERC workbook imported successfully.');
    }

    private function tankType(Request $request): string
    {
        return in_array($request->input('tank_type', $request->query('tank_type', 'minor')), ['minor', 'major'], true)
            ? $request->input('tank_type', $request->query('tank_type', 'minor')) : 'minor';
    }

    private function validateRecord(array $data, int $row): array
    {
        $rules = [
            'institution' => ['nullable', 'string', 'max:255'], 'programme_type' => ['nullable', 'string', 'max:255'],
            'contract_status' => ['nullable', 'string', 'max:255'], 'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'], 'ds_division' => ['nullable', 'string', 'max:255'],
            'asc' => ['nullable', 'string', 'max:255'], 'tank_name' => ['required', 'string', 'max:255'],
            'progress' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'civil_cost' => ['nullable', 'numeric', 'min:0'], 'preliminaries_cost' => ['nullable', 'numeric', 'min:0'],
            'direct_cost' => ['nullable', 'numeric', 'min:0'], 'vat_18' => ['nullable', 'numeric', 'min:0'],
            'contingencies_cost' => ['nullable', 'numeric', 'min:0'], 'total_cost_estimate' => ['nullable', 'numeric', 'min:0'],
            'awarded_civil_cost' => ['nullable', 'numeric', 'min:0'], 'awarded_preliminaries_cost' => ['nullable', 'numeric', 'min:0'],
            'awarded_amount_without_vat_contingencies' => ['nullable', 'numeric', 'min:0'], 'advance_imprest' => ['nullable', 'numeric', 'min:0'],
            'provisional_sum' => ['nullable', 'numeric', 'min:0'], 'category' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2200'], 'size' => ['nullable', 'string', 'max:255'],
            'beneficiary_families' => ['nullable', 'integer', 'min:0'], 'command_area_ac' => ['nullable', 'numeric', 'min:0'],
            'lot' => ['nullable', 'string', 'max:255'], 'cluster' => ['nullable', 'string', 'max:255'],
            'date_of_award' => ['nullable', 'date'], 'agreement_sign_date' => ['nullable', 'date'],
            'contract_period_days' => ['nullable', 'integer', 'min:0'], 'completion_date' => ['nullable', 'date'],
            'contract_number' => ['nullable', 'string', 'max:255'], 'contractor_name' => ['nullable', 'string', 'max:255'],
            'contractor_address' => ['nullable', 'string', 'max:2000'], 'contractor_contact_number' => ['nullable', 'string', 'max:50'],
            'emp_clearance_received_date' => ['nullable', 'date'], 'smp_clearance_received_date' => ['nullable', 'date'],
            'esmp_submitted_to_procurement_date' => ['nullable', 'date'],
        ];
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            $this->rowError($row, implode(' ', $validator->errors()->all()));
        }

        return $validator->validated();
    }

    private function excelDate(string $value, int $row): ?string
    {
        try {
            if (is_numeric($value) && (float) $value > 0 && (float) $value < 100000) {
                return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
            }

            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            $this->rowError($row, 'Date fields must be valid Excel dates or YYYY-MM-DD.');
        }
    }

    private function normalizeHeader(string $header): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower(trim($header)));
    }

    private function rowError(int $row, string $message): never
    {
        throw ValidationException::withMessages(['excel_file' => "Minor_Tank, row {$row}: {$message}"]);
    }
}
