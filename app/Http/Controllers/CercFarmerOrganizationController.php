<?php

namespace App\Http\Controllers;

use App\Models\CercFarmerOrganization;
use App\Models\CercInfrastructureAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CercFarmerOrganizationController extends Controller
{
    public function index(Request $request): View
    {
        $tankType = $this->tankType($request);

        return view('cerc-farmer-organizations.index', [
            'tankType' => $tankType,
            'organizations' => CercFarmerOrganization::query()
                ->with(['asset', 'members'])
                ->whereHas('asset', fn ($query) => $query->where('tank_type', $tankType))
                ->latest()->paginate(15)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $tankType = $this->tankType($request);

        return view('cerc-farmer-organizations.form', [
            'tankType' => $tankType,
            'organization' => new CercFarmerOrganization,
            'editing' => false,
            'availableAssets' => CercInfrastructureAsset::query()->where('tank_type', $tankType)
                ->whereDoesntHave('farmerOrganization')->orderBy('tank_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tankType = $this->tankType($request);
        $data = $this->validated($request, $tankType);
        $members = $data['members'] ?? [];
        unset($data['members']);
        $data['created_by'] = $request->user()->id;
        $data['total_members'] = $data['total_members'] ?? count($members);

        DB::transaction(function () use ($data, $members): void {
            $organization = CercFarmerOrganization::create($data);
            $organization->members()->createMany($members);
        });

        return redirect()->route('cerc-farmer-organizations.index', ['tank_type' => $tankType])
            ->with('status', 'Farmer organization and members saved.');
    }

    public function show(CercFarmerOrganization $cercFarmerOrganization): View
    {
        $cercFarmerOrganization->load(['asset', 'members']);
        $tankType = $cercFarmerOrganization->asset->tank_type;

        return view('cerc-farmer-organizations.show', compact('cercFarmerOrganization', 'tankType'));
    }

    public function edit(CercFarmerOrganization $cercFarmerOrganization): View
    {
        $cercFarmerOrganization->load(['asset', 'members']);
        $tankType = $cercFarmerOrganization->asset->tank_type;

        return view('cerc-farmer-organizations.form', [
            'organization' => $cercFarmerOrganization,
            'tankType' => $tankType,
            'editing' => true,
            'availableAssets' => CercInfrastructureAsset::query()->where('tank_type', $tankType)
                ->where(fn ($query) => $query->whereDoesntHave('farmerOrganization')
                    ->orWhere('id', $cercFarmerOrganization->cerc_infrastructure_asset_id))
                ->orderBy('tank_name')->get(),
        ]);
    }

    public function update(Request $request, CercFarmerOrganization $cercFarmerOrganization): RedirectResponse
    {
        $tankType = $this->tankType($request, $cercFarmerOrganization->asset?->tank_type ?? 'minor');
        $data = $this->validated($request, $tankType, $cercFarmerOrganization);
        $members = $data['members'] ?? [];
        unset($data['members']);
        $data['total_members'] = $data['total_members'] ?? count($members);

        DB::transaction(function () use ($cercFarmerOrganization, $data, $members): void {
            $cercFarmerOrganization->update($data);
            $cercFarmerOrganization->members()->delete();
            $cercFarmerOrganization->members()->createMany($members);
        });

        return redirect()->route('cerc-farmer-organizations.index', ['tank_type' => $tankType])
            ->with('status', 'Farmer organization and members updated.');
    }

    public function destroy(CercFarmerOrganization $cercFarmerOrganization): RedirectResponse
    {
        $tankType = $cercFarmerOrganization->asset?->tank_type ?? 'minor';
        $cercFarmerOrganization->delete();

        return redirect()->route('cerc-farmer-organizations.index', ['tank_type' => $tankType])
            ->with('status', 'Farmer organization deleted.');
    }

    private function validated(Request $request, string $tankType, ?CercFarmerOrganization $organization = null): array
    {
        return $request->validate([
            'tank_type' => ['nullable', Rule::in(['minor', 'major'])],
            'cerc_infrastructure_asset_id' => [
                'required', 'integer',
                Rule::exists('cerc_infrastructure_assets', 'id')->where(fn ($query) => $query->where('tank_type', $tankType)),
                Rule::unique('cerc_farmer_organizations', 'cerc_infrastructure_asset_id')->ignore($organization),
            ],
            'name' => ['required', 'string', 'max:255'],
            'legal_registration_status' => ['required', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:255'],
            'registration_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:2000'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'total_members' => ['nullable', 'integer', 'min:0'],
            'members' => ['sometimes', 'array', 'max:500'],
            'members.*.membership_number' => ['nullable', 'string', 'max:255'],
            'members.*.name_with_initials' => ['required', 'string', 'max:255'],
            'members.*.gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'members.*.nic_number' => ['nullable', 'string', 'max:12'],
            'members.*.phone_number' => ['nullable', 'string', 'max:10'],
            'members.*.address' => ['nullable', 'string', 'max:2000'],
            'members.*.province' => ['nullable', 'string', 'max:255'],
            'members.*.district' => ['nullable', 'string', 'max:255'],
            'members.*.ds_division' => ['nullable', 'string', 'max:255'],
            'members.*.gn_division' => ['nullable', 'string', 'max:255'],
            'members.*.land_extent_acres' => ['nullable', 'numeric', 'min:0'],
            'members.*.role_in_organization' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function tankType(Request $request, string $fallback = 'minor'): string
    {
        $type = $request->input('tank_type', $request->query('tank_type', $fallback));

        return in_array($type, ['minor', 'major'], true) ? $type : $fallback;
    }
}
