<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-emerald-700">CERC · {{ ucfirst($tankType) }} Tank</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-950">Farmer Organization &amp; Members</h1>
                <p class="mt-1 text-sm text-slate-500">Sections C and D · {{ ucfirst($tankType) }} Tanks</p>
            </div>
            <a href="{{ route('cerc-farmer-organizations.create', ['tank_type' => $tankType]) }}" class="tank-rehab-action">Add Farmer Organization</a>
        </div>
    </x-slot>

    <section class="irrigation-module px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-5">
            @if (session('status'))<div role="status" class="irrigation-notice">{{ session('status') }}</div>@endif
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cerc-farmer-organizations.index', ['tank_type' => 'minor']) }}" class="tank-rehab-secondary">Minor Tanks</a>
                <a href="{{ route('cerc-farmer-organizations.index', ['tank_type' => 'major']) }}" class="tank-rehab-secondary">Major Tanks</a>
                <a href="{{ route('cerc.index') }}" class="tank-rehab-secondary">Back to CERC</a>
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50"><tr><th class="px-5 py-3 text-left text-xs font-semibold uppercase text-slate-500">Tank</th><th class="px-5 py-3 text-left text-xs font-semibold uppercase text-slate-500">Farmer Organization</th><th class="px-5 py-3 text-left text-xs font-semibold uppercase text-slate-500">Registration status</th><th class="px-5 py-3 text-left text-xs font-semibold uppercase text-slate-500">Members</th><th class="px-5 py-3 text-right text-xs font-semibold uppercase text-slate-500">Actions</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($organizations as $organization)
                                <tr>
                                    <td class="px-5 py-4 text-sm font-medium text-slate-700">{{ $organization->asset?->tank_name ?? 'Tank record unavailable' }}</td>
                                    <td class="px-5 py-4 text-sm font-semibold text-slate-900">{{ $organization->name }}</td>
                                    <td class="px-5 py-4 text-sm text-slate-600">{{ $organization->legal_registration_status }}</td>
                                    <td class="px-5 py-4 text-sm text-slate-600">{{ $organization->members->count() }}</td>
                                    <td class="px-5 py-4 text-right"><div class="flex items-center justify-end gap-4"><a class="font-semibold text-emerald-800 hover:underline" href="{{ route('cerc-farmer-organizations.show', $organization) }}">View</a><a class="font-semibold text-slate-700 hover:underline" href="{{ route('cerc-farmer-organizations.edit', $organization) }}">Edit</a><form method="POST" action="{{ route('cerc-farmer-organizations.destroy', $organization) }}" onsubmit="return confirm('Delete this farmer organization and its members?')">@csrf @method('DELETE')<button class="font-semibold text-rose-700 hover:text-rose-900">Delete</button></form></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">No {{ $tankType }} tank farmer organizations have been registered.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-4">{{ $organizations->links() }}</div>
            </div>
        </div>
    </section>
</x-app-layout>
