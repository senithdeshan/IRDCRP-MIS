<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div><p class="text-xs font-semibold uppercase tracking-[0.18em] text-emerald-700">CERC · {{ ucfirst($tankType) }} Tank</p><h1 class="mt-1 text-2xl font-semibold text-slate-950">{{ $editing ? 'Edit Farmer Organization' : 'Register Farmer Organization' }}</h1><p class="mt-1 text-sm text-slate-500">Sections C and D · Organization information and members</p></div>
            <a href="{{ route('cerc-farmer-organizations.index', ['tank_type' => $tankType]) }}" class="tank-rehab-secondary">Back to organizations</a>
        </div>
    </x-slot>

    @php
        $memberRows = old('members', $editing ? $organization->members->map(fn ($member) => $member->only(['membership_number','name_with_initials','gender','nic_number','phone_number','address','province','district','ds_division','gn_division','land_extent_acres','role_in_organization']))->all() : [[]]);
        if ($memberRows === []) $memberRows = [[]];
    @endphp
    <section class="irrigation-module px-4 py-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ $editing ? route('cerc-farmer-organizations.update', $organization) : route('cerc-farmer-organizations.store') }}" class="mx-auto max-w-5xl space-y-5" x-data="{ members: @js($memberRows) }">
            @csrf @if ($editing) @method('PUT') @endif
            <input type="hidden" name="tank_type" value="{{ $tankType }}">
            @if ($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><strong>Please review the highlighted fields.</strong><ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-slate-950">Section C · Farmer Organization</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Associated {{ $tankType }} Tank
                        <select name="cerc_infrastructure_asset_id" required class="mt-1.5 block w-full rounded-lg border-slate-300">
                            <option value="">Select tank</option>
                            @foreach ($availableAssets as $asset)<option value="{{ $asset->id }}" @selected((string) old('cerc_infrastructure_asset_id', $organization->cerc_infrastructure_asset_id) === (string) $asset->id)>{{ $asset->tank_name }}{{ $asset->tank_registration_number ? ' · '.$asset->tank_registration_number : '' }}</option>@endforeach
                        </select>
                    </label>
                    @foreach ([['name','Name of Farmer Organization'],['legal_registration_status','Legal / Registration Status'],['registration_number','Registration Number'],['registration_date','Registration Date'],['contact_number','Organization Contact Number'],['email','Email Address'],['total_members','Total Number of Members']] as [$field,$label])
                        <label class="text-sm font-medium text-slate-700">{{ $label }}
                            <input name="{{ $field }}" type="{{ $field === 'registration_date' ? 'date' : ($field === 'email' ? 'email' : ($field === 'total_members' ? 'number' : 'text')) }}" value="{{ old($field, $organization->{$field}) }}" class="mt-1.5 block w-full rounded-lg border-slate-300">
                        </label>
                    @endforeach
                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Address<textarea name="address" rows="2" class="mt-1.5 block w-full rounded-lg border-slate-300">{{ old('address', $organization->address) }}</textarea></label>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-semibold text-slate-950">Section D · Organization Members</h2><p class="mt-1 text-sm text-slate-500">Add each organization member and their contact details.</p></div><button type="button" @click="members.push({})" class="tank-rehab-secondary">Add member</button></div>
                <div class="mt-4 space-y-4">
                    <template x-for="(member, index) in members" :key="index">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <div class="mb-3 flex items-center justify-between"><h3 class="text-sm font-semibold text-slate-800" x-text="`Member ${index + 1}`"></h3><button type="button" x-show="members.length > 1" @click="members.splice(index, 1)" class="text-sm font-semibold text-rose-700">Remove</button></div>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ([['name_with_initials','Name with Initials'],['membership_number','Membership Number'],['gender','Gender'],['nic_number','NIC'],['phone_number','Phone Number'],['role_in_organization','Role in Farmer Organization'],['province','Province'],['district','District'],['ds_division','DS Division'],['gn_division','GN Division'],['land_extent_acres','Land Extent (acres)']] as [$field,$label])
                                    <label class="text-xs font-semibold text-slate-600">{{ $label }}
                                        <input :name="`members[${index}][{{ $field }}]`" x-model="member.{{ $field }}" type="{{ $field === 'land_extent_acres' ? 'number' : 'text' }}" @if ($field === 'land_extent_acres') min="0" step="0.001" @endif class="mt-1 block w-full rounded-md border-slate-300 bg-white text-sm">
                                    </label>
                                @endforeach
                                <label class="text-xs font-semibold text-slate-600 sm:col-span-2 lg:col-span-3">Address<textarea :name="`members[${index}][address]`" x-model="member.address" rows="2" class="mt-1 block w-full rounded-md border-slate-300 bg-white text-sm"></textarea></label>
                            </div>
                        </div>
                    </template>
                </div>
            </section>
            <div class="flex justify-end gap-3"><a href="{{ route('cerc-farmer-organizations.index', ['tank_type' => $tankType]) }}" class="tank-rehab-secondary">Cancel</a><button class="tank-rehab-action">{{ $editing ? 'Save Changes' : 'Save Farmer Organization' }}</button></div>
        </form>
    </section>
</x-app-layout>
