<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Concerns\AppliesTransactionStock;
use App\Http\Controllers\Concerns\FlashesMessages;
use App\Http\Controllers\Concerns\ProvidesItemOptions;
use App\Http\Controllers\Concerns\ProvidesTransactionHistory;
use App\Http\Requests\StoreOutgoingRequest;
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

class BarangKeluarController extends Controller
{
    use AppliesTransactionStock, FlashesMessages, ProvidesItemOptions, ProvidesTransactionHistory;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Transaction::class);

        return Inertia::render('Transaksi/Keluar', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('keluar'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Transaction::class);

        return Inertia::render('Transaksi/Keluar', $this->pageData($request) + [
            'nomor' => Transaction::generateNomor('keluar'),
        ]);
    }

    public function show(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'keluar', 404);
        $this->authorize('view', $transaction);

        return Inertia::render('Transaksi/Keluar', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    public function edit(Request $request, Transaction $transaction): Response
    {
        abort_unless($transaction->tipe === 'keluar', 404);
        $this->authorize('update', $transaction);

        return Inertia::render('Transaksi/Keluar', $this->pageData($request) + [
            'transaction' => $transaction,
            'nomor' => $transaction->nomor,
        ]);
    }

    private function pageData(Request $request): array
    {
        return $this->transactionHistory('keluar', $request) + [
            'items' => $this->formItems(),
            'locations' => Location::orderBy('nama')->get(['id', 'nama']),
        ];
    }

    public function store(StoreOutgoingRequest $request, StockService $stocks): RedirectResponse
    {
        $this->authorize('create', Transaction::class);
        $data = $request->validated();

        $transaction = DB::transaction(function () use ($data, $request, $stocks) {
            $stocks->subtract((int) $data['item_id'], (int) $data['location_id'], (int) $data['jumlah']);

            return Transaction::create([
                'nomor' => Transaction::generateNomor('keluar'),
                'tipe' => 'keluar',
                'item_id' => $data['item_id'],
                'location_id' => $data['location_id'],
                'jumlah' => $data['jumlah'],
                'tanggal' => $data['tanggal'],
                'dicatat_oleh' => 'petugas',
                'nama_petugas' => $request->user()->name,
                'nama_pengambil' => $data['nama_pengambil'],
                'keperluan' => $data['keperluan'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        $item = Item::find($transaction->item_id);
        $keperluan = $transaction->keperluan ? " untuk {$transaction->keperluan}" : '';

        $this->flash('success', 'Barang keluar berhasil dicatat.');

        activity()
            ->causedBy($request->user())
            ->withProperties([
                'type' => 'barang_keluar',
                'nomor' => $transaction->nomor,
                'tanggal' => $transaction->tanggal->format('d M Y'),
                'item' => $item?->nama,
                'kode' => $item?->kode,
                'jumlah' => $transaction->jumlah,
                'satuan' => $item?->satuan,
                'lokasi' => $transaction->location?->nama,
                'nama_pengambil' => $transaction->nama_pengambil,
                'keperluan' => $transaction->keperluan,
                'petugas' => $transaction->nama_petugas,
            ])
            ->log("Mencatat barang keluar {$transaction->nomor} - {$item?->nama} ({$transaction->jumlah} {$item?->satuan}) oleh {$transaction->nama_pengambil}{$keperluan}");

        return redirect()->back();
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'keluar', 404);
        $this->authorize('update', $transaction);
        $data = $request->validated();
        $before = $this->transactionSnapshot($transaction);

        try {
            $transaction = DB::transaction(function () use ($data, $transaction, $stocks) {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id, $data['item_id']]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'keluar', true, $stocks);

                $attributes = array_replace($transaction->getAttributes(), $data);
                $this->applyTransactionStock($attributes, 'keluar', false, $stocks);
                $transaction->fill($data)->save();

                return $transaction->refresh();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'ubah_barang_keluar', 'before' => $before, 'after' => $this->transactionSnapshot($transaction)])
            ->log("Mengubah barang keluar {$transaction->nomor}");

        $this->flash('success', "Barang keluar {$transaction->nomor} berhasil diperbarui.");

        return redirect()->route('barang-keluar.show', $transaction);
    }

    public function destroy(Request $request, Transaction $transaction, StockService $stocks): RedirectResponse
    {
        abort_unless($transaction->tipe === 'keluar', 404);
        $this->authorize('delete', $transaction);
        $before = $this->transactionSnapshot($transaction);

        try {
            DB::transaction(function () use ($transaction, $stocks): void {
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
                $stocks->lockItems([$transaction->item_id]);
                $this->applyTransactionStock($this->transactionAttributes($transaction), 'keluar', true, $stocks);
                $transaction->delete();
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['jumlah' => $exception->getMessage()]);
        }

        activity()->causedBy($request->user())
            ->withProperties(['type' => 'hapus_barang_keluar', 'before' => $before, 'after' => null])
            ->log("Menghapus barang keluar {$before['nomor']}");

        $this->flash('success', "Barang keluar {$before['nomor']} berhasil dihapus.");

        return redirect()->route('barang-keluar.index');
    }
}
