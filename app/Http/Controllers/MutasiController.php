<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Concerns\AppliesTransactionStock;
use App\Http\Controllers\Concerns\FlashesMessages;
use App\Http\Controllers\Concerns\ProvidesItemOptions;
use App\Http\Controllers\Concerns\ProvidesTransactionHistory;
use App\Http\Requests\StoreMutationRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\Item;
use App\Models\Location;
use App\Models\Transaction;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MutasiController extends Controller
{
    use AppliesTransactionStock, FlashesMessages, ProvidesItemOptions, ProvidesTransactionHistory;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Transaction::class);

        return Inertia::render('Transaksi/Mutasi', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('mutasi'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Transaction::class);

        return Inertia::render('Transaksi/Mutasi', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('mutasi'),
        ]);
    }

    public function show(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'mutasi', 404);
        $this->authorize('view', $transaction);

        return Inertia::render('Transaksi/Mutasi', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    public function edit(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'mutasi', 404);
        $this->authorize('update', $transaction);

        return Inertia::render('Transaksi/Mutasi', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    private function pageData(Request $request): array
    {
        $data = $this->transactionHistory('mutasi', $request);

        return $data + [
            'items' => $this->formItems(),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ];
    }

    public function store(StoreMutationRequest $request, StockService $stocks): RedirectResponse
    {
        $this->authorize('create', Transaction::class);
        $data = $request->validated();

        $transaction = DB::transaction(function () use ($data, $request, $stocks) {
            $stocks->transfer(
                (int) $data['item_id'],
                (int) $data['location_from_id'],
                (int) $data['location_to_id'],
                (int) $data['jumlah'],
            );

            return Transaction::create([
                'nomor' => Transaction::generateNomor('mutasi'),
                'tipe' => 'mutasi',
                'item_id' => $data['item_id'],
                'location_from_id' => $data['location_from_id'],
                'location_to_id' => $data['location_to_id'],
                'jumlah' => $data['jumlah'],
                'tanggal' => $data['tanggal'],
                'dicatat_oleh' => 'petugas',
                'nama_petugas' => $request->user()->name,
                'keterangan' => $data['keterangan'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        $item = Item::find($transaction->item_id);
        $from = Location::find($transaction->location_from_id);
        $to = Location::find($transaction->location_to_id);

        $this->flash('info', "Barang berhasil dipindahkan ke {$to?->nama}.");

        activity()
            ->causedBy($request->user())
            ->withProperties([
                'type' => 'mutasi',
                'nomor' => $transaction->nomor,
                'tanggal' => $transaction->tanggal->format('d M Y'),
                'item' => $item?->nama,
                'kode' => $item?->kode,
                'jumlah' => $transaction->jumlah,
                'satuan' => $item?->satuan,
                'dari' => $from?->nama,
                'ke' => $to?->nama,
                'keterangan' => $transaction->keterangan,
                'petugas' => $transaction->nama_petugas,
            ])
            ->log("Melakukan mutasi barang {$item?->nama} dari {$from?->nama} ke {$to?->nama} ({$transaction->jumlah} {$item?->satuan})");

        return redirect()->back();
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'mutasi', 404);
        $this->authorize('update', $transaction);
        $data = $request->validated();
        $before = $this->transactionSnapshot($transaction);

        try {
            $transaction = DB::transaction(function () use ($data, $transaction, $stocks) {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id, $data['item_id']]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'mutasi', true, $stocks);

                $attributes = array_replace($transaction->getAttributes(), $data);
                $this->applyTransactionStock($attributes, 'mutasi', false, $stocks);
                $transaction->fill($data)->save();

                return $transaction->refresh();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'ubah_mutasi_barang', 'before' => $before, 'after' => $this->transactionSnapshot($transaction)])
            ->log("Mengubah mutasi barang {$transaction->nomor}");

        $this->flash('success', "Mutasi barang {$transaction->nomor} berhasil diperbarui.");

        return redirect()->route('mutasi.show', $transaction);
    }

    public function destroy(Request $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'mutasi', 404);
        $this->authorize('delete', $transaction);
        $before = $this->transactionSnapshot($transaction);

        try {
            DB::transaction(function () use ($transaction, $stocks): void {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'mutasi', true, $stocks);
                $transaction->delete();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'hapus_mutasi_barang', 'before' => $before, 'after' => null])
            ->log("Menghapus mutasi barang {$before['nomor']}");

        $this->flash('success', "Mutasi barang {$before['nomor']} berhasil dihapus.");

        return redirect()->route('mutasi.index');
    }
}
