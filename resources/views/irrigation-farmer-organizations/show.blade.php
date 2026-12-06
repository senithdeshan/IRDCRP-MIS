<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700">Irrigation Infrastructure · Sections C and D</p>
                <h1 class="text-2xl font-semibold text-slate-950">{{ $organization->name }}</h1>
                <p class="mt-1 text-sm text-slate-500">Farmer Organization and linked member details.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('irrigation-farmer-organizations.index') }}" class="tank-rehab-secondary">Back to records</a>
                <a href="{{ route('irrigation-farmer-organizations.edit', $organization) }}" class="tank-rehab-action">Edit organization</a>
            </div>
        </div>
    </x-slot>

    @php
        $display = fn ($value) => filled($value) ? $value : '—';
        $fields = [
            'Related Scheme' => $organization->asset?->tank_name,
            'Scheme Registration Number' => $organization->asset?->tank_registration_number,
            'District' => $organization->asset?->district,
            'Legal / Registration Status' => $organization->legal_registration_status,
            'Registration Number' => $organization->registration_number,
            'Registration Date' => $organization->registration_date?->format('Y-m-d'),
            'Address' => $organization->address,
            'Contact Number' => $organization->contact_number,
            'Email Address' => $organization->email,
            'Total Number of Members above available' => $organization->total_members,
        ];
    @endphp

    <section class="irrigation-module px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))<div class="irrigation-notice" role="status">{{ session('status') }}</div>@endif
            <section class="irrigation-form-card irrigation-detail-card">
                <div class="mb-5 border-b border-slate-100 pb-4">
                    <h2 class="text-lg font-semibold text-slate-900">Section C: Farmer Organization</h2>
                    <p class="mt-1 text-sm text-slate-500">Organization details and related scheme.</p>
                </div>
                <dl class="irrigation-detail-grid grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($fields as $label => $value)
                        <div class="irrigation-detail-field">
                            <dt>{{ $label }}</dt>
                            <dd>{{ $display($value) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="irrigation-form-card irrigation-detail-card">
                <div class="mb-5 border-b border-slate-100 pb-4">
                    <h2 class="text-lg font-semibold text-slate-900">Section D: Farmer Organization Member Details</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $organization->members->count() }} member record(s).</p>
                </div>
                <div class="mb-5 grid gap-3 sm:grid-cols-3">
                    <div class="metric-tile p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total Members</p><p class="mt-2 text-2xl font-semibold text-emerald-700">{{ number_format($organization->members->count()) }}</p></div>
                    <div class="metric-tile p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Male Members</p><p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($organization->members->where('gender', 'Male')->count()) }}</p></div>
                    <div class="metric-tile p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Female Members</p><p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($organization->members->where('gender', 'Female')->count()) }}</p></div>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    @if (auth()->user()->isSuperAdmin())
                        <form id="delete-selected-members" method="POST" action="{{ route('irrigation-farmer-organizations.members.destroy-selected', $organization) }}" onsubmit="return confirm('Delete the selected member records? This cannot be undone.')">@csrf @method('DELETE')</form>
                        <div class="member-selection-toolbar">
                            <label class="member-select-all-label"><input class="member-delete-checkbox" type="checkbox" aria-label="Select all members" onchange="document.querySelectorAll('.member-row-checkbox').forEach(box => box.checked = this.checked)"> <span>Select all</span></label>
                            <button type="submit" form="delete-selected-members" class="member-bulk-delete-button">Delete selected</button>
                        </div>
                    @endif
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr>@if (auth()->user()->isSuperAdmin())<th class="px-4 py-3">Select</th>@endif<th class="px-4 py-3">Member ID</th><th class="px-4 py-3">Name with Initials</th><th class="px-4 py-3">Gender</th><th class="px-4 py-3">NIC</th><th class="px-4 py-3">Phone Number</th><th class="px-4 py-3">Address</th><th class="px-4 py-3">Land Extent (acres)</th><th class="px-4 py-3">Role in Farmer Organization</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($organization->members as $member)
                                <tr>@if (auth()->user()->isSuperAdmin())<td class="px-4 py-3"><input class="member-delete-checkbox member-row-checkbox" form="delete-selected-members" type="checkbox" name="member_ids[]" value="{{ $member->id }}" aria-label="Select {{ $member->name_with_initials }}"></td>@endif<td class="px-4 py-3 font-medium text-emerald-800">{{ $display($member->membership_number) }}</td><td class="px-4 py-3 font-medium text-slate-900">{{ $member->name_with_initials }}</td><td class="px-4 py-3">{{ $display($member->gender) }}</td><td class="px-4 py-3">{{ $display($member->nic_number) }}</td><td class="px-4 py-3">{{ $display($member->phone_number) }}</td><td class="px-4 py-3">{{ $display($member->address) }}</td><td class="px-4 py-3">{{ $display($member->land_extent_acres) }}</td><td class="px-4 py-3">{{ $display($member->role_in_organization) }}</td></tr>
                            @empty
                                <tr><td colspan="{{ auth()->user()->isSuperAdmin() ? 10 : 9 }}" class="px-4 py-8 text-center text-slate-500">No Farmer Organization members recorded for this scheme.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if (auth()->user()->isSuperAdmin())
                    <form method="POST" action="{{ route('irrigation-farmer-organizations.members.destroy-all', $organization) }}" onsubmit="return confirm('Delete ALL member records for this organization? This cannot be undone.')" class="flex justify-end">
                        @csrf @method('DELETE')
                        <button type="submit" class="member-bulk-delete-button">Delete all members</button>
                    </form>
                @endif
            </section>
        </div>
    </section>
</x-app-layout>
