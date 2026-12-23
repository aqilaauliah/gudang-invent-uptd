<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Location;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait ProvidesTransactionHistory
{
    protected function transactionHistory(string $type, Request $request): array
    {
        $filters = [
            'date_from' => $request->input('filter.date_from', $request->input('date_from', $request->input('tanggal_dari'))),
            'date_to' => $request->input('filter.date_to', $request->input('date_to', $request->input('tanggal_sampai'))),
            'item_id' => $request->input('filter.item_id', $request->input('item_id')),
            'location_id' => $request->input('filter.location_id', $request->input('location_id')),
            'search' => $request->input('filter.search', $request->input('search')),
        ];

        $query = Transaction::query()
            ->with(['item', 'location', 'locationFrom', 'locationTo', 'user'])
            ->where('tipe', $type)
            ->when($filters['date_from'], fn (Builder $q, $date) => $q->whereDate('tanggal', '>=', $date))
            ->when($filters['date_to'], fn (Builder $q, $date) => $q->whereDate('tanggal', '<=', $date))
            ->when($filters['item_id'], fn (Builder $q, $id) => $q->where('item_id', $id))
            ->when($filters['location_id'], function (Builder $q, $id) use ($type) {
                if ($type === 'mutasi') {
                    $q->where(fn (Builder $locationQuery) => $locationQuery
                        ->where('location_from_id', $id)
                        ->orWhere('location_to_id', $id));
                } else {
                    $q->where('location_id', $id);
                }
            })
            ->when($filters['search'], function (Builder $q, $search) {
                $q->where(function (Builder $searchQuery) use ($search) {
                    $searchQuery->where('nomor', 'like', "%{$search}%")
                        ->orWhere('nama_petugas', 'like', "%{$search}%")
                        ->orWhereHas('item', fn (Builder $itemQuery) => $itemQuery
                            ->where('nama', 'like', "%{$search}%")
                            ->orWhere('kode', 'like', "%{$search}%"));
                });
            });

        $stats = [
            'total_transactions' => (clone $query)->count(),
            'total_units' => (int) (clone $query)->sum('jumlah'),
            'this_month' => (clone $query)->whereBetween('tanggal', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count(),
            'today' => (clone $query)->whereDate('tanggal', today())->count(),
        ];

        if ($type === 'mutasi') {
            $destination = (clone $query)
                ->whereNotNull('location_to_id')
                ->select('location_to_id')
                ->selectRaw('COUNT(*) as destination_count')
                ->groupBy('location_to_id')
                ->orderByDesc('destination_count')
                ->first();
            $stats['total_mutations'] = $stats['total_transactions'];
            $stats['top_destination'] = Location::find($destination?->location_to_id)?->nama;
        }

        return [
            'transactions' => $query->latest('tanggal')->latest('id')->paginate(10)->withQueryString(),
            'stats' => $stats,
            'filters' => $filters,
        ];
    }

    protected function transactionSnapshot(Transaction $transaction): array
    {
        return $transaction->only([
            'nomor',
            'tipe',
            'item_id',
            'location_id',
            'location_from_id',
            'location_to_id',
            'jumlah',
            'tanggal',
            'nama_petugas',
            'nama_pengambil',
            'sumber_supplier',
            'no_dokumen',
            'keperluan',
            'keterangan',
        ]);
    }
}
