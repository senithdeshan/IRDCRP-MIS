<?php

namespace App\Http\Controllers;

use App\Models\IrrigationFarmerOrganization;
use App\Rules\SriLankanNic;
use App\Support\SimpleXlsxWorkbook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IrrigationFarmerOrganizationMemberController extends Controller
{
    private const FIELDS = [
        'name_with_initials' => 'Name with Initials',
        'gender' => 'Gender',
        'nic_number' => 'NIC',
        'phone_number' => 'Phone Number',
        'address' => 'Address',
        'land_extent_acres' => 'Land Extent (acres)',
        'role_in_organization' => 'Role in Farmer Organization',
    ];

    private const ROLES = ['Member', 'President', 'Secretary', 'Treasurer', 'Other'];

    public function store(Request $request, IrrigationFarmerOrganization $irrigationFarmerOrganization): RedirectResponse
    {
        $data = $request->validate([
            'members' => ['required', 'array', 'min:1'],
            'members.*.name_with_initials' => ['required', 'string', 'max:255'],
            'members.*.gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'members.*.nic_number' => ['nullable', 'string', 'max:12'],
            'members.*.phone_number' => ['nullable', 'regex:/^\d{10}$/'],
            'members.*.address' => ['nullable', 'string', 'max:5000'],
            'members.*.land_extent_acres' => ['nullable', 'numeric', 'min:0'],
            'members.*.role_in_organization' => ['nullable', Rule::in(self::ROLES)],
        ], [
            'members.*.phone_number.regex' => 'Phone Number must contain exactly 10 digits.',
            'members.*.name_with_initials.required' => 'Name with Initials is required for each member.',
        ]);

        $count = $this->saveMembers($irrigationFarmerOrganization, $data['members']);

        return redirect()->route('irrigation-farmer-organizations.index')
            ->with('status', "{$count} Farmer Organization member(s) saved for {$irrigationFarmerOrganization->name}.");
    }

    public function template(IrrigationFarmerOrganization $irrigationFarmerOrganization, SimpleXlsxWorkbook $workbook): StreamedResponse
    {
        $content = $workbook->write(['Members' => [array_values(self::FIELDS)]]);
        $filename = 'farmer-members-scheme-'.$irrigationFarmerOrganization->asset?->id.'-template.xlsx';

        return response()->streamDownload(fn () => print $content, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $request, IrrigationFarmerOrganization $irrigationFarmerOrganization, SimpleXlsxWorkbook $workbook): RedirectResponse
    {
        $request->validate([
            'members_file' => ['required', 'file', 'max:20480', 'mimes:xlsx'],
        ], [
            'members_file.mimes' => 'Upload an Excel workbook in .xlsx format.',
            'members_file.max' => 'The workbook must not exceed 20 MB.',
        ]);

        $sheets = $workbook->read($request->file('members_file')->getRealPath());
        if (! isset($sheets['Members']) || $sheets['Members'] === []) {
            throw ValidationException::withMessages(['members_file' => 'The workbook must contain a Members sheet. Download the template and keep the sheet name and column headers.']);
        }

        $rows = $sheets['Members'];
        $headerRow = array_key_first($rows);
        $indexes = [];
        foreach (self::FIELDS as $field => $label) {
            $expected = $this->normalizeHeader($label);
            foreach ($rows[$headerRow] as $index => $header) {
                if ($this->normalizeHeader((string) $header) === $expected) {
                    $indexes[$field] = $index;
                    break;
                }
            }
        }
        if (! isset($indexes['name_with_initials'])) {
            throw ValidationException::withMessages(['members_file' => "Members, row {$headerRow}: missing required column Name with Initials."]);
        }

        $members = [];
        foreach ($rows as $rowNumber => $row) {
            if ($rowNumber === $headerRow || collect($row)->every(fn ($value) => trim((string) $value) === '')) {
                continue;
            }
            $member = [];
            foreach ($indexes as $field => $index) {
                $value = trim((string) ($row[$index] ?? ''));
                $member[$field] = $value === '' ? null : $value;
            }
            if (filled($member['phone_number'] ?? null)) {
                $member['phone_number'] = $this->normalizePhoneNumber($member['phone_number']);
            }
            $validator = Validator::make($member, [
                'name_with_initials' => ['required', 'string', 'max:255'],
                'gender' => ['nullable', Rule::in(['Male', 'Female'])],
                'nic_number' => ['nullable', 'string', 'max:12'],
                'phone_number' => ['nullable', 'regex:/^\d{10}$/'],
                'address' => ['nullable', 'string', 'max:5000'],
                'land_extent_acres' => ['nullable', 'numeric', 'min:0'],
                'role_in_organization' => ['nullable', Rule::in(self::ROLES)],
            ]);
            if ($validator->fails()) {
                throw ValidationException::withMessages(['members_file' => "Members, row {$rowNumber}: ".implode(' ', $validator->errors()->all())]);
            }
            $members[] = $validator->validated();
        }

        if ($members === []) {
            throw ValidationException::withMessages(['members_file' => 'Add at least one member row to the Members sheet.']);
        }

        $count = $this->saveMembers($irrigationFarmerOrganization, $members);

        return redirect()->route('irrigation-farmer-organizations.index')
            ->with('status', "{$count} Farmer Organization member(s) uploaded for {$irrigationFarmerOrganization->name}. Member IDs were generated by scheme.");
    }

    private function saveMembers(IrrigationFarmerOrganization $organization, array $members): int
    {
        return DB::transaction(function () use ($organization, $members): int {
            $organization = IrrigationFarmerOrganization::query()->lockForUpdate()->findOrFail($organization->id);
            $asset = $organization->asset;
            $prefix = 'SCHEME'.($asset?->id ?? 'UNKNOWN');
            $next = $organization->members()->count() + 1;
            $saved = 0;

            foreach ($members as $data) {
                $member = null;
                if (filled($data['nic_number'] ?? null)) {
                    $member = $organization->members()->where('nic_number', $data['nic_number'])->first();
                }
                if (! $member || ! filled($member->membership_number)) {
                    do {
                        $membershipNumber = $prefix.'-M-'.str_pad((string) $next++, 4, '0', STR_PAD_LEFT);
                    } while ($organization->members()->where('membership_number', $membershipNumber)->exists());
                    $data['membership_number'] = $membershipNumber;
                }
                if ($member) {
                    $member->update($data);
                } else {
                    $organization->members()->create($data);
                }
                $saved++;
            }

            return $saved;
        });
    }

    private function normalizeHeader(string $header): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower(trim($header)));
    }

    private function normalizePhoneNumber(string $phoneNumber): string
    {
        $phoneNumber = preg_replace('/[\s().-]+/', '', trim($phoneNumber));
        if (str_starts_with($phoneNumber, '+94')) {
            $phoneNumber = '0'.substr($phoneNumber, 3);
        } elseif (str_starts_with($phoneNumber, '94') && strlen($phoneNumber) === 11) {
            $phoneNumber = '0'.substr($phoneNumber, 2);
        } elseif (preg_match('/^7\d{8}$/', $phoneNumber)) {
            $phoneNumber = '0'.$phoneNumber;
        }

        return $phoneNumber;
    }
}
