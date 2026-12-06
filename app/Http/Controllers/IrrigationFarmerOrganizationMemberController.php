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

    private const HEADER_ALIASES = [
        'name_with_initials' => ['name', 'membername', 'memberfullname', 'fullname', 'nameofmember', 'namewithinitial'],
        'gender' => ['sex'],
        'nic_number' => ['nic', 'nicno', 'nicnumber', 'nicnumberoldnew'],
        'phone_number' => ['phone', 'telephone', 'mobile', 'mobileno', 'contactnumber', 'phonenumbermobile'],
        'address' => ['memberaddress', 'residentialaddress'],
        'land_extent_acres' => ['landextent', 'landextentacre', 'landextentinacres', 'extentofland'],
        'role_in_organization' => ['role', 'position', 'roleinfarmerorganization', 'roleintheorganization'],
    ];

    private const ROLES = ['Member', 'President', 'Secretary', 'Treasurer', 'Other'];

    public function destroySelected(Request $request, IrrigationFarmerOrganization $irrigationFarmerOrganization): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $data = $request->validate(['member_ids' => ['required', 'array', 'min:1'], 'member_ids.*' => ['required', 'integer']]);
        $deleted = $irrigationFarmerOrganization->members()->whereIn('id', $data['member_ids'])->delete();

        return redirect()->route('irrigation-farmer-organizations.show', $irrigationFarmerOrganization)
            ->with('status', "{$deleted} selected member record(s) deleted.");
    }

    public function destroyAll(Request $request, IrrigationFarmerOrganization $irrigationFarmerOrganization): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $deleted = $irrigationFarmerOrganization->members()->delete();

        return redirect()->route('irrigation-farmer-organizations.show', $irrigationFarmerOrganization)
            ->with('status', "All {$deleted} member record(s) deleted.");
    }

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
            $expectedHeaders = array_merge([$this->normalizeHeader($label)], self::HEADER_ALIASES[$field] ?? []);
            foreach ($rows[$headerRow] as $index => $header) {
                if (in_array($this->normalizeHeader((string) $header), $expectedHeaders, true)) {
                    $indexes[$field] = $index;
                    break;
                }
            }
        }
        $recognizedIndexes = array_flip(array_values($indexes));
        $rowErrors = [];
        foreach ($rows[$headerRow] as $index => $header) {
            if (trim((string) $header) !== '' && ! isset($recognizedIndexes[$index])) {
                $rowErrors[] = "Header row {$headerRow}: column \"{$header}\" was not recognized; values in that column were not imported. Use the downloaded template's column names.";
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
            // Only the member's name is required to create a member record.
            // Optional columns must not cause the whole Excel row to be discarded.
            $validator = Validator::make($member, [
                'name_with_initials' => ['required', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                $rowErrors[] = "Row {$rowNumber}: ".implode(' ', $validator->errors()->all());
                continue;
            }
            // validated() would return only name_with_initials because optional
            // fields intentionally have no validation rules. Keep all mapped data.
            $members[] = $member;
        }

        if ($members === []) {
            $details = $rowErrors === [] ? 'Add at least one member row to the Members sheet.' : implode(' ', $rowErrors);
            throw ValidationException::withMessages(['members_file' => $details]);
        }

        $count = $this->saveMembers($irrigationFarmerOrganization, $members);
        $status = "{$count} Farmer Organization member row(s) added for {$irrigationFarmerOrganization->name}. Rows without a NIC are included; matching NICs are kept as separate members. Upload only new rows to avoid duplicates.";
        if ($rowErrors !== []) {
            $status .= ' Check the import alert for any skipped row or unrecognized column details.';
        }

        return redirect()->route('irrigation-farmer-organizations.index')
            ->with('status', $status)
            ->with('import_row_errors', $rowErrors);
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
                do {
                    $membershipNumber = $prefix.'-M-'.str_pad((string) $next++, 4, '0', STR_PAD_LEFT);
                } while ($organization->members()->where('membership_number', $membershipNumber)->exists());
                $data['membership_number'] = $membershipNumber;

                // Each input row represents one member. A matching NIC should
                // not overwrite a different member or reduce the row count.
                $organization->members()->create($data);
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
