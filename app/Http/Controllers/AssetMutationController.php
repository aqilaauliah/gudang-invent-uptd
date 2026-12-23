<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FlashesMessages;
use App\Http\Requests\StoreAssetMutationRequest;
use App\Http\Requests\UpdateAssetMutationRequest;
use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\AssetMutation;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssetMutationController extends Controller
{
    use FlashesMessages;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AssetMutation::class);
        $filters = $this->historyFilters($request);
        $query = $this->filteredMutations($filters);

        return Inertia::render('Aset/Mutasi/Index', [
            'mutations' => (clone $query)->latest('tanggal')->latest('id')->paginate(10)->withQueryString(),
            'stats' => $this->mutationStats($query),
            'filters' => $filters,
            'assets' => Asset::with('location')->orderBy('nama')->get(['id', 'kode', 'nama', 'location_id']),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', AssetMutation::class);

        return Inertia::render('Aset/Mutasi/Form', [
            'assets' => Asset::with('location')->orderBy('nama')->get(['id', 'kode', 'nama', 'location_id']),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    public function show(Request $request, AssetMutation $mutation): Response
    {
        $this->authorize('view', $mutation);
        $mutation->load(['asset', 'fromLocation', 'toLocation', 'recorder']);
        $filters = $this->historyFilters($request);
        $query = $this->filteredMutations($filters);

        return Inertia::render('Aset/Mutasi/Index', [
            'mutation' => $mutation,
            'mutations' => (clone $query)->latest('tanggal')->latest('id')->paginate(10)->withQueryString(),
            'stats' => $this->mutationStats($query),
            'filters' => $filters,
            'assets' => Asset::with('location')->orderBy('nama')->get(['id', 'kode', 'nama', 'location_id']),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    public function edit(AssetMutation $mutation): Response
    {
        $this->authorize('update', $mutation);
        abort_unless($this->isLatestMutation($mutation), 409, 'Hanya mutasi aset terbaru yang dapat diubah.');
        abort_unless($mutation->snapshot_lengkap, 409, 'Mutasi lama tidak memiliki data lengkap untuk dibatalkan dengan aman.');

        return Inertia::render('Aset/Mutasi/Form', [
            'mutation' => $mutation->load(['asset', 'fromLocation', 'toLocation']),
            'assets' => Asset::with('location')->orderBy('nama')->get(['id', 'kode', 'nama', 'location_id']),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ]);
    }

    public function store(StoreAssetMutationRequest $request, Asset $asset): RedirectResponse
    {
        $this->authorize('create', AssetMutation::class);
        $data = $request->validated();

        $mutation = DB::transaction(function () use ($request, $asset, $data): AssetMutation {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $fromLocationId = $asset->location_id;
            $previousPj = $asset->penanggung_jawab;
            if ((int) $data['to_location_id'] === (int) $fromLocationId) {
                throw ValidationException::withMessages([
                    'to_location_id' => 'Lokasi tujuan harus berbeda dari lokasi asal.',
                ]);
            }

            $mutation = AssetMutation::create([
                'asset_id' => $asset->id,
                'from_location_id' => $fromLocationId,
                'to_location_id' => $data['to_location_id'],
                'tanggal' => $data['tanggal'],
                'pj_baru' => $data['pj_baru'] ?? null,
                'pj_sebelumnya' => $previousPj,
                'snapshot_lengkap' => true,
                'keterangan' => $data['keterangan'] ?? null,
                'dicatat_oleh' => $request->user()->id,
            ]);

            $asset->update([
                'location_id' => $data['to_location_id'],
                'penanggung_jawab' => $data['pj_baru'] ?? $previousPj,
            ]);

            AssetHistory::create([
                'asset_id' => $asset->id,
                'tanggal' => $data['tanggal'],
                'lokasi' => Location::find($data['to_location_id'])?->nama,
                'kondisi' => $asset->kondisi,
                'status' => $asset->status,
                'catatan' => 'Aset dipindahkan melalui mutasi aset.',
                'user_id' => $request->user()->id,
            ]);

            activity()
                ->causedBy($request->user())
                ->withProperties([
                    'type' => 'mutasi_aset',
                    'kode' => $asset->kode,
                    'nama' => $asset->nama,
                    'dari_lokasi_id' => $fromLocationId,
                    'ke_lokasi_id' => $data['to_location_id'],
                    'tanggal' => $data['tanggal'],
                    'before' => ['location_id' => $fromLocationId, 'penanggung_jawab' => $previousPj],
                    'after' => ['location_id' => $data['to_location_id'], 'penanggung_jawab' => $asset->penanggung_jawab],
                    'pj_baru' => $data['pj_baru'] ?? null,
                ])
                ->log("Memutasi aset \"{$asset->nama}\"");

            return $mutation;
        });

        $this->flash('success', "Aset \"{$asset->nama}\" berhasil dimutasi.");

        return redirect()->route('aset.mutasi.index');
    }

    public function update(UpdateAssetMutationRequest $request, AssetMutation $mutation): RedirectResponse
    {
        $this->authorize('update', $mutation);
        $data = $request->validated();

        $updated = DB::transaction(function () use ($request, $mutation, $data): array {
            $mutation = AssetMutation::query()->lockForUpdate()->findOrFail($mutation->id);
            $asset = Asset::query()->lockForUpdate()->findOrFail($mutation->asset_id);

            abort_unless($this->isLatestMutation($mutation), 409, 'Hanya mutasi aset terbaru yang dapat diubah.');
            abort_unless($mutation->snapshot_lengkap, 409, 'Mutasi lama tidak memiliki data lengkap untuk dibatalkan dengan aman.');
            abort_unless($asset->location_id === $mutation->to_location_id, 409, 'Lokasi aset berubah setelah mutasi ini dicatat.');

            $before = [
                'mutation' => $mutation->only(['asset_id', 'from_location_id', 'to_location_id', 'tanggal', 'pj_baru', 'pj_sebelumnya', 'keterangan']),
                'asset' => $asset->only(['location_id', 'penanggung_jawab']),
            ];
            $newResponsibleParty = $data['pj_baru'] ?? $mutation->pj_sebelumnya;

            $mutation->update([
                'to_location_id' => $data['to_location_id'],
                'tanggal' => $data['tanggal'],
                'pj_baru' => $data['pj_baru'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
            ]);
            $asset->update([
                'location_id' => $data['to_location_id'],
                'penanggung_jawab' => $newResponsibleParty,
            ]);

            AssetHistory::create([
                'asset_id' => $asset->id,
                'tanggal' => $data['tanggal'],
                'lokasi' => Location::find($data['to_location_id'])?->nama,
                'kondisi' => $asset->kondisi,
                'status' => $asset->status,
                'catatan' => 'Data mutasi aset diperbarui.',
                'user_id' => $request->user()->id,
            ]);

            return [
                'mutation' => $mutation->refresh(),
                'before' => $before,
                'after' => [
                    'mutation' => $mutation->only(['asset_id', 'from_location_id', 'to_location_id', 'tanggal', 'pj_baru', 'pj_sebelumnya', 'keterangan']),
                    'asset' => $asset->only(['location_id', 'penanggung_jawab']),
                ],
            ];
        });

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'ubah_mutasi_aset', 'before' => $updated['before'], 'after' => $updated['after']])
            ->log("Mengubah mutasi aset \"{$updated['mutation']->asset?->nama}\"");

        $this->flash('success', 'Mutasi aset berhasil diperbarui.');

        return redirect()->route('aset.mutasi.show', $mutation);
    }

    public function destroy(Request $request, AssetMutation $mutation): RedirectResponse
    {
        $this->authorize('delete', $mutation);

        $deleted = DB::transaction(function () use ($request, $mutation): array {
            $mutation = AssetMutation::query()->lockForUpdate()->findOrFail($mutation->id);
            $asset = Asset::query()->lockForUpdate()->findOrFail($mutation->asset_id);

            abort_unless($this->isLatestMutation($mutation), 409, 'Hanya mutasi aset terbaru yang dapat dihapus.');
            abort_unless($mutation->snapshot_lengkap, 409, 'Mutasi lama tidak memiliki data lengkap untuk dibatalkan dengan aman.');
            abort_unless($asset->location_id === $mutation->to_location_id, 409, 'Lokasi aset berubah setelah mutasi ini dicatat.');

            $before = [
                'mutation' => $mutation->only(['asset_id', 'from_location_id', 'to_location_id', 'tanggal', 'pj_baru', 'pj_sebelumnya', 'keterangan']),
                'asset' => $asset->only(['location_id', 'penanggung_jawab']),
            ];
            $asset->update([
                'location_id' => $mutation->from_location_id,
                'penanggung_jawab' => $mutation->pj_sebelumnya,
            ]);
            AssetHistory::create([
                'asset_id' => $asset->id,
                'tanggal' => now()->toDateString(),
                'lokasi' => $asset->location?->nama,
                'kondisi' => $asset->kondisi,
                'status' => $asset->status,
                'catatan' => 'Mutasi aset dibatalkan.',
                'user_id' => $request->user()->id,
            ]);
            $mutation->delete();

            return [
                'before' => $before,
                'after' => ['mutation' => null, 'asset' => $asset->only(['location_id', 'penanggung_jawab'])],
                'name' => $asset->nama,
            ];
        });

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'hapus_mutasi_aset', 'before' => $deleted['before'], 'after' => $deleted['after']])
            ->log("Menghapus mutasi aset \"{$deleted['name']}\"");

        $this->flash('success', "Mutasi aset \"{$deleted['name']}\" berhasil dihapus.");

        return redirect()->route('aset.mutasi.index');
    }

    private function isLatestMutation(AssetMutation $mutation): bool
    {
        return (int) AssetMutation::query()->where('asset_id', $mutation->asset_id)->max('id') === (int) $mutation->id;
    }

    private function historyFilters(Request $request): array
    {
        return [
            'date_from' => $request->input('filter.date_from', $request->input('date_from', $request->input('tanggal_dari'))),
            'date_to' => $request->input('filter.date_to', $request->input('date_to', $request->input('tanggal_sampai'))),
            'asset_id' => $request->input('filter.asset_id', $request->input('asset_id')),
            'location_id' => $request->input('filter.location_id', $request->input('location_id')),
            'search' => $request->input('filter.search', $request->input('search')),
        ];
    }

    private function mutationStats(Builder $query): array
    {
        $topDestination = (clone $query)
            ->select('to_location_id')
            ->selectRaw('COUNT(*) as destination_count')
            ->whereNotNull('to_location_id')
            ->groupBy('to_location_id')
            ->orderByDesc('destination_count')
            ->first();

        return [
            'total_mutations' => (clone $query)->count(),
            'this_month' => (clone $query)->whereBetween('tanggal', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count(),
            'unique_assets' => (clone $query)->distinct('asset_id')->count('asset_id'),
            'top_destination' => Location::find($topDestination?->to_location_id)?->nama,
        ];
    }

    private function filteredMutations(array $filters): Builder
    {
        return AssetMutation::query()
            ->with(['asset', 'fromLocation', 'toLocation', 'recorder'])
            ->when($filters['date_from'], fn (Builder $q, $date) => $q->whereDate('tanggal', '>=', $date))
            ->when($filters['date_to'], fn (Builder $q, $date) => $q->whereDate('tanggal', '<=', $date))
            ->when($filters['asset_id'], fn (Builder $q, $id) => $q->where('asset_id', $id))
            ->when($filters['location_id'], fn (Builder $q, $id) => $q->where(fn (Builder $locationQuery) => $locationQuery
                ->where('from_location_id', $id)
                ->orWhere('to_location_id', $id)))
            ->when($filters['search'], fn (Builder $q, $search) => $q->whereHas('asset', fn (Builder $assetQuery) => $assetQuery
                ->where('nama', 'like', "%{$search}%")
                ->orWhere('kode', 'like', "%{$search}%")));
    }
}
