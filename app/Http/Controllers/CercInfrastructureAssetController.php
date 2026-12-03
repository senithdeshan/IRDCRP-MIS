<?php

namespace App\Http\Controllers;

use App\Models\CercInfrastructureAsset;
use App\Models\TankRegistration;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CercInfrastructureAssetController extends Controller
{
    private const IMAGE_FIELDS = [
        'before_work_photo' => 'before_work_photo_path',
        'current_photo_1' => 'current_photo_1_path',
        'current_photo_2' => 'current_photo_2_path',
        'contractor_board_photo' => 'contractor_board_photo_path',
    ];

    private function divisions(): array
    {
        return config('admin_divisions.provinces', []);
    }

    public function overview(): View
    {
        $minorCount = CercInfrastructureAsset::where('tank_type', 'minor')->count();
        $majorCount = CercInfrastructureAsset::where('tank_type', 'major')->count();

        return view('cerc-assets.overview', [
            'schemeCount' => $minorCount + $majorCount,
            'minorSchemeCount' => $minorCount,
            'majorSchemeCount' => $majorCount,
        ]);
    }

    public function index(Request $request): View
    {
        $perPage = in_array((int) $request->query('per_page', 25), [25, 50, 100], true)
            ? (int) $request->query('per_page', 25)
            : 25;
        $tankType = $this->tankType($request);
        $baseQuery = CercInfrastructureAsset::query()->where('tank_type', $tankType);
        $query = clone $baseQuery;

        foreach (['province', 'district', 'contract_status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->string($filter)->toString());
            }
        }
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($builder) use ($term) {
                $builder->where('tank_name', 'like', $term)
                    ->orWhere('contract_number', 'like', $term)
                    ->orWhere('contractor_name', 'like', $term);
            });
        }

        return view('cerc-assets.index', [
            'tankType' => $tankType,
            'tankLabel' => $this->tankLabel($tankType),
            'assets' => $query->latest()->paginate($perPage)->appends($request->query()),
            'perPage' => $perPage,
            'summary' => [
                'total' => (clone $baseQuery)->count(),
                'in_progress' => (clone $baseQuery)->where('progress', '>', 0)->where('progress', '<', 100)->count(),
                'completed' => (clone $baseQuery)->where('progress', '>=', 100)->count(),
            ],
            'provinces' => (clone $baseQuery)->whereNotNull('province')->where('province', '<>', '')->distinct()->orderBy('province')->pluck('province'),
            'districts' => (clone $baseQuery)->when($request->filled('province'), fn ($builder) => $builder->where('province', $request->string('province')->toString()))->whereNotNull('district')->where('district', '<>', '')->distinct()->orderBy('district')->pluck('district'),
            'contractStatuses' => (clone $baseQuery)->whereNotNull('contract_status')->where('contract_status', '<>', '')->distinct()->orderBy('contract_status')->pluck('contract_status'),
        ]);
    }

    public function create(Request $request): View
    {
        $tankType = $this->tankType($request);
        $asset = new CercInfrastructureAsset(['tank_type' => $tankType]);

        return view('cerc-assets.form', [
            'asset' => $asset,
            'editing' => false,
            'administrativeDivisions' => $this->divisions(),
            'locationPoint' => $this->locationPoint($asset),
        ]);
    }

    public function show(CercInfrastructureAsset $cercInfrastructureAsset): View
    {
        $cercInfrastructureAsset->load('cacMembers');

        $mapRecord = new TankRegistration([
            'tank_name' => $cercInfrastructureAsset->tank_name,
            'province' => $cercInfrastructureAsset->province,
            'district' => $cercInfrastructureAsset->district,
            'latitude' => $cercInfrastructureAsset->latitude,
            'longitude' => $cercInfrastructureAsset->longitude,
        ]);

        return view('cerc-assets.show', [
            'asset' => $cercInfrastructureAsset,
            'locationPoint' => $mapRecord->sriLankaMapPoint(),
        ]);
    }

    public function pdf(CercInfrastructureAsset $cercInfrastructureAsset)
    {
        $cercInfrastructureAsset->load('cacMembers');

        $photos = [];
        foreach (self::IMAGE_FIELDS as $label => $column) {
            $path = $cercInfrastructureAsset->{$column};
            $absolutePath = $path ? Storage::disk('public')->path($path) : null;
            $photos[$label] = $absolutePath && is_file($absolutePath)
                ? 'data:'.(mime_content_type($absolutePath) ?: 'image/jpeg').';base64,'.base64_encode(file_get_contents($absolutePath))
                : null;
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('cerc-assets.pdf', ['asset' => $cercInfrastructureAsset, 'photos' => $photos])->render(), 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($cercInfrastructureAsset->tank_name ?: 'minor-tank-scheme').'-details.pdf"',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $cacMembers = $data['cac_members'] ?? [];
        $cacMembers = array_values(array_filter($cacMembers, fn ($member) => filled($member['member_name'] ?? null)));
        unset($data['cac_members']);
        $this->storePhotos($request, $data);
        $data['tank_type'] = $this->tankType($request);
        $data['created_by'] = $request->user()->id;
        $asset = CercInfrastructureAsset::create($data);
        $asset->cacMembers()->createMany($cacMembers);

        return redirect()->route('cerc-assets.index', ['tank_type' => $asset->tank_type])->with('status', $this->tankLabel($asset->tank_type).' scheme registered successfully.');
    }

    public function edit(CercInfrastructureAsset $cercInfrastructureAsset): View
    {
        $cercInfrastructureAsset->load('cacMembers');

        return view('cerc-assets.form', [
            'asset' => $cercInfrastructureAsset,
            'editing' => true,
            'administrativeDivisions' => $this->divisions(),
            'locationPoint' => $this->locationPoint($cercInfrastructureAsset),
        ]);
    }

    public function update(Request $request, CercInfrastructureAsset $cercInfrastructureAsset): RedirectResponse
    {
        $data = $this->validated($request);
        $cacMembers = $data['cac_members'] ?? [];
        $cacMembers = array_values(array_filter($cacMembers, fn ($member) => filled($member['member_name'] ?? null)));
        unset($data['cac_members'], $data['tank_type']);
        $oldPhotos = [];
        foreach (self::IMAGE_FIELDS as $input => $column) {
            unset($data[$input]);
            if ($request->hasFile($input)) {
                $oldPhotos[] = $cercInfrastructureAsset->{$column};
                $data[$column] = $request->file($input)->store('cerc/minor-tank', 'public');
            }
        }
        $cercInfrastructureAsset->update($data);
        $cercInfrastructureAsset->cacMembers()->delete();
        $cercInfrastructureAsset->cacMembers()->createMany($cacMembers);
        foreach (array_filter($oldPhotos) as $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('cerc-assets.index', ['tank_type' => $cercInfrastructureAsset->tank_type])->with('status', $this->tankLabel($cercInfrastructureAsset->tank_type).' scheme updated successfully.');
    }

    public function destroy(CercInfrastructureAsset $cercInfrastructureAsset): RedirectResponse
    {
        $tankType = $cercInfrastructureAsset->tank_type;
        foreach (self::IMAGE_FIELDS as $column) {
            if ($cercInfrastructureAsset->{$column}) {
                Storage::disk('public')->delete($cercInfrastructureAsset->{$column});
            }
        }
        $cercInfrastructureAsset->delete();

        return redirect()->route('cerc-assets.index', ['tank_type' => $tankType])->with('status', $this->tankLabel($tankType).' scheme deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'tank_type' => ['nullable', 'in:minor,major'],
            'cac_members' => ['sometimes', 'array', 'max:100'],
            'cac_members.*.cmc_name' => ['nullable', 'string', 'max:255'],
            'cac_members.*.cac_name' => ['nullable', 'string', 'max:255'],
            'cac_members.*.member_name' => ['nullable', 'string', 'max:255'],
            'cac_members.*.position' => ['required_with:cac_members.*.member_name', 'nullable', 'string', 'max:255'],
            'cac_members.*.nic_number' => ['nullable', 'string', 'max:12'],
            'cac_members.*.gender' => ['nullable', 'in:Male,Female'],
            'cac_members.*.contact_number' => ['nullable', 'string', 'max:20'],
            'progress' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:5.85,9.95'],
            'longitude' => ['nullable', 'numeric', 'between:79.45,82.05'],
            'before_work_photo' => ['nullable', 'image', 'max:10240'],
            'current_photo_1' => ['nullable', 'image', 'max:10240'],
            'current_photo_2' => ['nullable', 'image', 'max:10240'],
            'contractor_board_photo' => ['nullable', 'image', 'max:10240'],
            'institution' => ['nullable', 'string', 'max:255'],
            'programme_type' => ['nullable', 'string', 'max:255'],
            'contract_status' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'ds_division' => ['nullable', 'string', 'max:255'],
            'asc' => ['nullable', 'string', 'max:255'],
            'tank_name' => ['required', 'string', 'max:255'],
            'civil_cost' => ['nullable', 'numeric', 'min:0'],
            'preliminaries_cost' => ['nullable', 'numeric', 'min:0'],
            'direct_cost' => ['nullable', 'numeric', 'min:0'],
            'vat_18' => ['nullable', 'numeric', 'min:0'],
            'contingencies_cost' => ['nullable', 'numeric', 'min:0'],
            'total_cost_estimate' => ['nullable', 'numeric', 'min:0'],
            'awarded_civil_cost' => ['nullable', 'numeric', 'min:0'],
            'awarded_preliminaries_cost' => ['nullable', 'numeric', 'min:0'],
            'awarded_amount_without_vat_contingencies' => ['nullable', 'numeric', 'min:0'],
            'advance_imprest' => ['nullable', 'numeric', 'min:0'],
            'provisional_sum' => ['nullable', 'numeric', 'min:0'],
            'category' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2200'],
            'size' => ['nullable', 'string', 'max:255'],
            'beneficiary_families' => ['nullable', 'integer', 'min:0'],
            'command_area_ac' => ['nullable', 'numeric', 'min:0'],
            'lot' => ['nullable', 'string', 'max:255'],
            'cluster' => ['nullable', 'string', 'max:255'],
            'date_of_award' => ['nullable', 'date'],
            'agreement_sign_date' => ['nullable', 'date'],
            'contract_period_days' => ['nullable', 'integer', 'min:0'],
            'completion_date' => ['nullable', 'date'],
            'contract_number' => ['nullable', 'string', 'max:255'],
            'contractor_name' => ['nullable', 'string', 'max:255'],
            'contractor_address' => ['nullable', 'string', 'max:2000'],
            'contractor_contact_number' => ['nullable', 'string', 'max:50'],
            'emp_clearance_received_date' => ['nullable', 'date'],
            'smp_clearance_received_date' => ['nullable', 'date'],
            'esmp_submitted_to_procurement_date' => ['nullable', 'date'],
        ]);
    }

    private function tankType(Request $request): string
    {
        return in_array($request->input('tank_type', $request->query('tank_type', 'minor')), ['minor', 'major'], true)
            ? $request->input('tank_type', $request->query('tank_type', 'minor')) : 'minor';
    }

    private function tankLabel(string $type): string
    {
        return $type === 'major' ? 'Major Tank' : 'Minor Tank';
    }

    private function storePhotos(Request $request, array &$data): void
    {
        foreach (self::IMAGE_FIELDS as $input => $column) {
            unset($data[$input]);
            if ($request->hasFile($input)) {
                $data[$column] = $request->file($input)->store('cerc/minor-tank', 'public');
            }
        }
    }

    private function locationPoint(CercInfrastructureAsset $asset): ?array
    {
        $mapRecord = new TankRegistration([
            'tank_name' => $asset->tank_name,
            'province' => $asset->province,
            'district' => $asset->district,
            'latitude' => $asset->latitude,
            'longitude' => $asset->longitude,
        ]);

        return $mapRecord->sriLankaMapPoint();
    }
}
