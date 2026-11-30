<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FlashesMessages;
use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\QueryBuilder;

class ItemController extends Controller
{
    use FlashesMessages;

    public function index(): Response
    {
        $items = QueryBuilder::for(Item::class)
            ->with('stocks.location')
            ->when(request()->filled('search'), function ($query) {
                $search = request()->string('search');
                $query->where(function ($q) use ($search) {
                    $q->where('kode', 'like', "%{$search}%")
                        ->orWhere('nama', 'like', "%{$search}%");
                });
            })
            ->when(request()->filled('kategori'), fn ($query) => $query->where('kategori', request('kategori')))
            ->when(request()->filled('status'), fn ($query) => $query->where('status', request('status')))
            ->allowedFilters(
                'kategori',
                'status',
            )
            ->allowedSorts('kode', 'nama', 'kategori', 'stok_minimum')
            ->defaultSort('kode')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Barang/Index', [
            'items' => $items,
            'filters' => request()->only(['search', 'kategori', 'status']),
            'nextKode' => $this->nextKode(),
        ]);
    }

    private function nextKode(): string
    {
        $lastKode = Item::query()->latest('id')->value('kode');

        if ($lastKode && preg_match('/^(.*?)(\d+)$/', $lastKode, $matches)) {
            return $matches[1].str_pad((string) ((int) $matches[2] + 1), strlen($matches[2]), '0', STR_PAD_LEFT);
        }

        return 'ATK-001';
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        $item = Item::create($request->validated());

        $this->flash('success', "Barang \"{$item->nama}\" berhasil ditambahkan.");

        activity()
            ->causedBy($request->user())
            ->withProperties([
                'type' => 'tambah_barang',
                'kode' => $item->kode,
                'nama' => $item->nama,
                'kategori' => $item->kategori,
                'satuan' => $item->satuan,
                'stok_minimum' => $item->stok_minimum,
            ])
            ->log("Menambahkan barang baru \"{$item->nama}\"");

        return redirect()->back();
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        $item->update($request->validated());

        $this->flash('success', "Barang \"{$item->nama}\" berhasil diperbarui.");

        activity()
            ->causedBy($request->user())
            ->withProperties([
                'type' => 'ubah_barang',
                'kode' => $item->kode,
                'nama' => $item->nama,
                'kategori' => $item->kategori,
                'satuan' => $item->satuan,
                'stok_minimum' => $item->stok_minimum,
            ])
            ->log("Mengubah data barang \"{$item->nama}\"");

        return redirect()->back();
    }

    public function destroy(Item $item): RedirectResponse
    {
        $nama = $item->nama;
        $item->delete();

        $this->flash('success', "Barang \"{$nama}\" berhasil dihapus.");

        activity()
            ->causedBy(request()->user())
            ->withProperties([
                'type' => 'hapus_barang',
                'kode' => $item->kode,
                'nama' => $nama,
            ])
            ->log("Menghapus barang \"{$nama}\"");

        return redirect()->back();
    }
}
