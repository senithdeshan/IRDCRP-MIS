<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700">Component 2.2 | Section D</p>
                <h1 class="text-2xl font-semibold text-slate-950">Farmer Organization Members</h1>
                <p class="mt-1 text-sm text-slate-500">Select a Farmer Organization to add members individually or upload its member list from Excel.</p>
            </div>
            <a href="{{ route('irrigation-assets.index') }}" class="tank-rehab-secondary">Back to Scheme Registrations</a>
        </div>
    </x-slot>

    <section class="irrigation-module px-4 py-6 sm:px-6 lg:px-8"
        x-data="{
            deleteOpen: false,
            deleteUrl: '',
            deleteName: '',
            openDelete(url, name) { this.deleteUrl = url; this.deleteName = name; this.deleteOpen = true; },
            closeDelete() { this.deleteOpen = false; this.deleteUrl = ''; this.deleteName = ''; },
            memberOpen: false,
            memberContext: {},
            memberRows: [],
            openMembers(context) { this.memberContext = context; this.memberRows = [this.blankMember()]; this.memberOpen = true; },
            closeMembers() { this.memberOpen = false; this.memberContext = {}; this.memberRows = []; },
            blankMember() { return {name_with_initials:'',gender:'',nic_number:'',phone_number:'',address:'',land_extent_acres:'',role_in_organization:''}; },
            addMemberRow() { this.memberRows.push(this.blankMember()); },
            removeMemberRow(index) { if (this.memberRows.length > 1) this.memberRows.splice(index, 1); }
        }"
        @keydown.escape.window="closeMembers(); closeDelete()">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))<div class="irrigation-notice">{{ session('status') }}</div>@endif
            @if (session('import_row_errors'))
                <div class="irrigation-validation-summary" role="alert" aria-live="assertive">
                    <strong>★ Member sheet import alert: some rows need attention.</strong>
                    <ul class="mt-2 list-disc pl-5">
                        @foreach (session('import_row_errors') as $rowError)<li>{{ $rowError }}</li>@endforeach
                    </ul>
                </div>
            @endif
            @if ($errors->any())
                <div class="irrigation-validation-summary" role="alert"><strong>Please review the member details.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <div class="irrigation-records-card">
                <div class="overflow-x-auto">
                    <table class="irrigation-records-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Tank / Tank ID</th>
                                <th class="px-5 py-3">Farmer Group / Group ID</th>
                                <th class="px-5 py-3">Organization Contact Number</th>
                                <th class="px-5 py-3">Legal / Registration Status</th>
                                <th class="px-5 py-3">Members</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($organizations as $organization)
                                <tr>
                                    <td class="px-5 py-4"><div class="font-semibold text-slate-900">{{ $organization->asset?->tank_name ?: 'Scheme unavailable' }}</div><div class="text-xs text-slate-500">Tank ID: {{ $organization->asset?->tank_registration_number ?: 'Not provided' }}</div></td>
                                    <td class="px-5 py-4"><div class="font-semibold text-slate-900">{{ $organization->name }}</div><div class="text-xs text-slate-500">Farmer Group ID: FO-{{ $organization->asset?->id }}-{{ str_pad((string) $organization->id, 4, '0', STR_PAD_LEFT) }}</div></td>
                                    <td class="px-5 py-4">{{ $organization->contact_number ?: '—' }}</td>
                                    <td class="px-5 py-4">{{ $organization->legal_registration_status }}</td>
                                    <td class="px-5 py-4">{{ $organization->members->count() }}</td>
                                    <td class="px-5 py-4 text-right">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <a class="font-semibold text-slate-700 hover:text-slate-950" href="{{ route('irrigation-farmer-organizations.show', $organization) }}">View Member Details</a>
                                            <a class="font-semibold text-emerald-700 hover:text-emerald-900" href="{{ route('irrigation-farmer-organizations.edit', $organization) }}">Edit</a>
                                            <button type="button" class="tank-rehab-action whitespace-nowrap"
                                                @click="openMembers(@js([
                                                'name' => $organization->name,
                                                'group_id' => 'FO-'.$organization->asset?->id.'-'.str_pad((string) $organization->id, 4, '0', STR_PAD_LEFT),
                                                'tank_name' => $organization->asset?->tank_name,
                                                'tank_id' => $organization->asset?->tank_registration_number,
                                                'contact' => $organization->contact_number,
                                                'status' => $organization->legal_registration_status,
                                                'store_url' => route('irrigation-farmer-organizations.members.store', $organization),
                                                'template_url' => route('irrigation-farmer-organizations.members.template', $organization),
                                                'import_url' => route('irrigation-farmer-organizations.members.import', $organization),
                                                ]))">Add Farmer Members</button>
                                            <button type="button" class="irrigation-delete-button" data-delete-url="{{ route('irrigation-farmer-organizations.destroy', $organization) }}" data-delete-name="{{ $organization->name }}" @click="openDelete($el.dataset.deleteUrl, $el.dataset.deleteName)">Delete</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-12 text-center text-slate-500">No Farmer Organizations have been recorded yet. Add organization details from Scheme Registration first.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-4">{{ $organizations->links() }}</div>
            </div>
        </div>

        <div x-show="memberOpen" x-cloak class="irrigation-delete-modal z-50" role="presentation" @click.self="closeMembers()">
            <section class="irrigation-delete-dialog w-full max-w-5xl max-h-[92vh] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="member-dialog-title" @click.stop>
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
                    <div>
                        <h2 id="member-dialog-title" class="text-xl font-semibold text-slate-950">Add Farmer Members</h2>
                        <p class="mt-1 text-sm text-slate-600"><span x-text="memberContext.tank_name"></span> | Tank ID: <span x-text="memberContext.tank_id || 'Not provided'"></span></p>
                        <p class="text-sm text-slate-600"><span x-text="memberContext.name"></span> | <span x-text="memberContext.group_id"></span></p>
                        <p class="text-xs text-slate-500">Contact: <span x-text="memberContext.contact || 'Not provided'"></span> | Status: <span x-text="memberContext.status"></span></p>
                    </div>
                    <button type="button" class="irrigation-delete-cancel" @click="closeMembers()">Close</button>
                </div>

                <form method="POST" :action="memberContext.store_url" class="mt-5 space-y-4">
                    @csrf
                    <template x-for="(member, index) in memberRows" :key="index">
                        <div class="irrigation-member-row">
                            <div class="mb-3 flex items-center justify-between"><h3 class="text-sm font-semibold text-slate-800">Member <span x-text="index + 1"></span> <span class="ml-2 text-xs font-normal text-slate-500">ID generated automatically by scheme</span></h3><button type="button" x-show="memberRows.length > 1" @click="removeMemberRow(index)" class="text-sm font-medium text-red-600">Remove</button></div>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div><label class="block text-sm font-medium text-slate-700">Name with Initials <span class="text-red-600">*</span></label><input x-model="member.name_with_initials" :name="`members[${index}][name_with_initials]`" required class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"></div>
                                <div><label class="block text-sm font-medium text-slate-700">Gender</label><select x-model="member.gender" :name="`members[${index}][gender]`" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"><option value="">Select</option><option>Male</option><option>Female</option></select></div>
                                <div><label class="block text-sm font-medium text-slate-700">NIC</label><input x-model="member.nic_number" :name="`members[${index}][nic_number]`" maxlength="12" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"></div>
                                <div><label class="block text-sm font-medium text-slate-700">Phone Number</label><input x-model="member.phone_number" :name="`members[${index}][phone_number]`" maxlength="10" inputmode="numeric" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"></div>
                                <div><label class="block text-sm font-medium text-slate-700">Land Extent (acres)</label><input x-model="member.land_extent_acres" :name="`members[${index}][land_extent_acres]`" type="number" min="0" step="0.001" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"></div>
                                <div><label class="block text-sm font-medium text-slate-700">Role in Farmer Organization</label><select x-model="member.role_in_organization" :name="`members[${index}][role_in_organization]`" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"><option value="">Select</option><option>Member</option><option>President</option><option>Secretary</option><option>Treasurer</option><option>Other</option></select></div>
                                <div class="sm:col-span-2 lg:col-span-3"><label class="block text-sm font-medium text-slate-700">Address</label><textarea x-model="member.address" :name="`members[${index}][address]`" rows="2" class="mt-1.5 block w-full rounded-lg border-slate-300 shadow-sm"></textarea></div>
                            </div>
                        </div>
                    </template>
                    <div class="flex flex-wrap justify-between gap-3"><button type="button" @click="addMemberRow()" class="tank-rehab-secondary">+ Add another member</button><button type="submit" class="tank-rehab-action">Save Farmer Members</button></div>
                </form>

                <div class="my-6 border-t border-slate-200"></div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-semibold text-slate-900">Upload members from Excel</h3><p class="mt-1 text-sm text-slate-600">Use the seven columns in the template. NIC may be left blank; member IDs are generated automatically.</p></div><a :href="memberContext.template_url" class="tank-rehab-secondary">Download Excel Template</a></div>
                    <form method="POST" :action="memberContext.import_url" enctype="multipart/form-data" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                        @csrf
                        <input type="file" name="members_file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="irrigation-excel-file min-w-0 flex-1">
                        <button type="submit" class="tank-rehab-action">Upload Member Sheet</button>
                    </form>
                </div>
            </section>
        </div>

        <div x-show="deleteOpen" x-cloak class="irrigation-delete-modal" role="presentation" @click.self="closeDelete()">
            <div class="irrigation-delete-dialog" role="alertdialog" aria-modal="true" aria-labelledby="delete-dialog-title" aria-describedby="delete-dialog-description" @click.stop>
                <div class="irrigation-delete-dialog-icon" aria-hidden="true">!</div>
                <h2 id="delete-dialog-title">Delete this Farmer Organization?</h2>
                <p class="irrigation-delete-scheme" x-text="deleteName"></p>
                <p id="delete-dialog-description">This also deletes its Farmer Organization members. This action cannot be undone.</p>
                <div class="irrigation-delete-dialog-actions">
                    <button type="button" class="irrigation-delete-cancel" @click="closeDelete()">No, keep it</button>
                    <form method="POST" :action="deleteUrl">@csrf @method('DELETE')<button type="submit" class="irrigation-delete-confirm">Yes, delete</button></form>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
