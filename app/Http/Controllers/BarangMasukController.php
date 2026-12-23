<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Concerns\AppliesTransactionStock;
use App\Http\Controllers\Concerns\FlashesMessages;
use App\Http\Controllers\Concerns\ProvidesItemOptions;
use App\Http\Controllers\Concerns\ProvidesTransactionHistory;
use App\Http\Requests\StoreIncomingRequest;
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

class BarangMasukController extends Controller
{
    use AppliesTransactionStock, FlashesMessages, ProvidesItemOptions, ProvidesTransactionHistory;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Transaction::class);

        return Inertia::render('Transaksi/Masuk', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('masuk'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Transaction::class);

        return Inertia::render('Transaksi/Masuk', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('masuk'),
        ]);
    }

    public function show(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'masuk', 404);
        $this->authorize('view', $transaction);

        return Inertia::render('Transaksi/Masuk', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    public function edit(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'masuk', 404);
        $this->authorize('update', $transaction);

        return Inertia::render('Transaksi/Masuk', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    private function pageData(Request $request): array
    {
        return $this->transactionHistory('masuk', $request) + [
            'items' => $this->formItems(),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ];
    }

    public function store(StoreIncomingRequest $request, StockService $stocks): RedirectResponse
    {
        $this->authorize('create', Transaction::class);
        $data = $request->validated();

        $transaction = DB::transaction(function () use ($data, $request, $stocks) {
            $stocks->add((int) $data['item_id'], (int) $data['location_id'], (int) $data['jumlah']);

            return Transaction::create([
                'nomor' => Transaction::generateNomor('masuk'),
                'tipe' => 'masuk',
                'item_id' => $data['item_id'],
                'location_id' => $data['location_id'],
                'jumlah' => $data['jumlah'],
                'tanggal' => $data['tanggal'],
                'dicatat_oleh' => 'petugas',
                'nama_petugas' => $request->user()->name,
                'sumber_supplier' => $data['sumber_supplier'] ?? null,
                'no_dokumen' => $data['no_dokumen'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        $item = Item::find($transaction->item_id);

        $this->flash('success', 'Barang masuk berhasil dicatat.');

        activity()
            ->causedBy($request->user())
            ->withProperties([
                'type' => 'barang_masuk',
                'nomor' => $transaction->nomor,
                'tanggal' => $transaction->tanggal->format('d M Y'),
                'item' => $item?->nama,
                'kode' => $item?->kode,
                'jumlah' => $transaction->jumlah,
                'satuan' => $item?->satuan,
                'lokasi' => $transaction->location?->nama,
                'sumber_supplier' => $transaction->sumber_supplier,
                'no_dokumen' => $transaction->no_dokumen,
                'petugas' => $transaction->nama_petugas,
            ])
            ->log("Mencatat barang masuk {$transaction->nomor} - {$item?->nama} ({$transaction->jumlah} {$item?->satuan})");

        return redirect()->back();
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'masuk', 404);
        $this->authorize('update', $transaction);
        $data = $request->validated();
        $before = $this->transactionSnapshot($transaction);

        try {
            $transaction = DB::transaction(function () use ($data, $transaction, $stocks) {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id, $data['item_id']]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'masuk', true, $stocks);

                $attributes = array_replace($transaction->getAttributes(), $data);
                $this->applyTransactionStock($attributes, 'masuk', false, $stocks);
                $transaction->fill($data)->save();

                return $transaction->refresh();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'ubah_barang_masuk', 'before' => $before, 'after' => $this->transactionSnapshot($transaction)])
            ->log("Mengubah barang masuk {$transaction->nomor}");

        $this->flash('success', "Barang masuk {$transaction->nomor} berhasil diperbarui.");

        return redirect()->route('barang-masuk.show', $transaction);
    }

    public function destroy(Request $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'masuk', 404);
        $this->authorize('delete', $transaction);
        $before = $this->transactionSnapshot($transaction);

        try {
            DB::transaction(function () use ($transaction, $stocks): void {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'masuk', true, $stocks);
                $transaction->delete();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'hapus_barang_masuk', 'before' => $before, 'after' => null])
            ->log("Menghapus barang masuk {$before['nomor']}");

        $this->flash('success', "Barang masuk {$before['nomor']} berhasil dihapus.");

        return redirect()->route('barang-masuk.index');
    }
}
