<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMutation;
use App\Models\Item;
use App\Models\ItemLocationStock;
use App\Models\Location;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TransactionHistoryCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_edit_and_delete_incoming_with_exact_stock_reversal_and_immutable_number(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $item = $this->item();
        [$firstLocation, $secondLocation] = $this->locations();

        $this->actingAs($admin)->post('/barang-masuk', [
            'tanggal' => '2026-12-01',
            'item_id' => $item->id,
            'location_id' => $firstLocation->id,
            'jumlah' => 10,
        ])->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $number = $transaction->nomor;
        $this->actingAs($admin)->get(route('barang-masuk.index', [
            'search' => 'ATK-001',
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'item_id' => $item->id,
        ]))->assertInertia(fn (Assert $page) => $page
            ->component('Transaksi/Masuk')
            ->has('transactions.data', 1)
            ->where('filters.date_from', '2026-12-01')
            ->where('filters.date_to', '2026-12-03')
            ->where('stats.total_transactions', 1)
            ->where('stats.total_units', 10));

        $this->actingAs($admin)->put("/barang-masuk/{$transaction->id}", [
            'nomor' => 'CHANGED',
            'tanggal' => '2026-12-02',
            'item_id' => $item->id,
            'location_id' => $secondLocation->id,
            'jumlah' => 4,
            'sumber_supplier' => 'Vendor',
        ])->assertRedirect(route('barang-masuk.show', $transaction));

        $this->assertSame($number, $transaction->fresh()->nomor);
        $this->assertDatabaseHas('item_location_stocks', [
            'item_id' => $item->id,
            'location_id' => $firstLocation->id,
            'jumlah' => 0,
        ]);
        $this->assertDatabaseHas('item_location_stocks', [
            'item_id' => $item->id,
            'location_id' => $secondLocation->id,
            'jumlah' => 4,
        ]);

        $this->actingAs($admin)->delete("/barang-masuk/{$transaction->id}")
            ->assertRedirect(route('barang-masuk.index'));

        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
        $this->assertDatabaseHas('item_location_stocks', [
            'item_id' => $item->id,
            'location_id' => $secondLocation->id,
            'jumlah' => 0,
        ]);
    }

    public function test_petugas_can_create_and_view_a_transaction_but_cannot_edit_or_delete_it(): void
    {
        $petugas = User::factory()->create();
        $petugas->assignRole('Petugas Gudang');
        $item = $this->item();
        [$location] = $this->locations();

        $this->actingAs($petugas)->post('/barang-masuk', [
            'tanggal' => '2026-12-01',
            'item_id' => $item->id,
            'location_id' => $location->id,
            'jumlah' => 2,
        ])->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $this->actingAs($petugas)->get("/barang-masuk/{$transaction->id}")->assertOk();
        $this->actingAs($petugas)->put("/barang-masuk/{$transaction->id}", [
            'tanggal' => '2026-12-02',
            'item_id' => $item->id,
            'location_id' => $location->id,
            'jumlah' => 3,
        ])->assertForbidden();
        $this->actingAs($petugas)->delete("/barang-masuk/{$transaction->id}")->assertForbidden();
    }

    public function test_outgoing_and_transfer_edits_and_deletes_reverse_their_stock_effects(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $item = $this->item();
        [$from, $to, $other] = $this->locations();
        ItemLocationStock::create(['item_id' => $item->id, 'location_id' => $from->id, 'jumlah' => 10]);

        $this->actingAs($admin)->post('/barang-keluar', [
            'tanggal' => '2026-12-01',
            'item_id' => $item->id,
            'location_id' => $from->id,
            'jumlah' => 4,
            'nama_pengambil' => 'Petugas',
        ])->assertRedirect();
        $outgoing = Transaction::where('tipe', 'keluar')->firstOrFail();
        $this->actingAs($admin)->put("/barang-keluar/{$outgoing->id}", [
            'tanggal' => '2026-12-02',
            'item_id' => $item->id,
            'location_id' => $from->id,
            'jumlah' => 2,
            'nama_pengambil' => 'Petugas Baru',
        ])->assertRedirect();
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $from->id, 'jumlah' => 8]);
        $this->actingAs($admin)->delete("/barang-keluar/{$outgoing->id}")->assertRedirect();
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $from->id, 'jumlah' => 10]);

        $this->actingAs($admin)->post('/mutasi', [
            'tanggal' => '2026-12-03',
            'item_id' => $item->id,
            'location_from_id' => $from->id,
            'location_to_id' => $to->id,
            'jumlah' => 3,
        ])->assertRedirect();
        $transfer = Transaction::where('tipe', 'mutasi')->firstOrFail();
        $number = $transfer->nomor;
        $this->actingAs($admin)->put("/mutasi/{$transfer->id}", [
            'nomor' => 'CHANGED',
            'tanggal' => '2026-12-04',
            'item_id' => $item->id,
            'location_from_id' => $from->id,
            'location_to_id' => $other->id,
            'jumlah' => 2,
        ])->assertRedirect(route('mutasi.show', $transfer));
        $this->assertSame($number, $transfer->fresh()->nomor);
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $from->id, 'jumlah' => 8]);
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $to->id, 'jumlah' => 0]);
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $other->id, 'jumlah' => 2]);
        $this->actingAs($admin)->get(route('mutasi.index', [
            'date_from' => '2026-12-01',
            'item_id' => $item->id,
        ]))->assertInertia(fn (Assert $page) => $page
            ->component('Transaksi/Mutasi')
            ->has('transactions.data', 1)
            ->where('stats.total_mutations', 1)
            ->where('stats.total_units', 2)
            ->where('stats.top_destination', $other->nama));

        $this->actingAs($admin)->delete("/mutasi/{$transfer->id}")->assertRedirect(route('mutasi.index'));
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $from->id, 'jumlah' => 10]);
        $this->assertDatabaseHas('item_location_stocks', ['item_id' => $item->id, 'location_id' => $other->id, 'jumlah' => 0]);
    }

    public function test_asset_mutation_can_only_be_reverted_when_latest_and_restores_asset_state(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        [$firstLocation, $secondLocation, $thirdLocation] = $this->locations();
        $asset = Asset::create([
            'kode' => 'INV-001',
            'nama' => 'Laptop',
            'kategori' => 'Elektronik',
            'location_id' => $firstLocation->id,
            'penanggung_jawab' => 'Pemilik Awal',
        ]);

        $this->actingAs($admin)->post("/mutasi-aset/{$asset->id}", [
            'tanggal' => '2026-12-01',
            'to_location_id' => $secondLocation->id,
            'pj_baru' => 'Pemilik Kedua',
        ])->assertRedirect(route('aset.mutasi.index'));
        $firstMutation = $asset->mutations()->firstOrFail();

        $this->actingAs($admin)->post("/mutasi-aset/{$asset->id}", [
            'tanggal' => '2026-12-02',
            'to_location_id' => $thirdLocation->id,
        ])->assertRedirect();
        $latestMutation = $asset->mutations()->firstOrFail();

        $this->actingAs($admin)->delete("/mutasi-aset/riwayat/{$firstMutation->id}")->assertStatus(409);
        $this->actingAs($admin)->delete("/mutasi-aset/riwayat/{$latestMutation->id}")
            ->assertRedirect(route('aset.mutasi.index'));

        $asset->refresh();
        $this->assertSame($secondLocation->id, $asset->location_id);
        $this->assertSame('Pemilik Kedua', $asset->penanggung_jawab);
        $this->assertDatabaseMissing('asset_mutations', ['id' => $latestMutation->id]);
    }

    public function test_petugas_can_view_asset_mutation_history_and_create_mutations(): void
    {
        $petugas = User::factory()->create();
        $petugas->assignRole('Petugas Gudang');
        [$firstLocation, $secondLocation] = $this->locations();
        $asset = Asset::create([
            'kode' => 'INV-002',
            'nama' => 'Printer',
            'kategori' => 'Elektronik',
            'location_id' => $firstLocation->id,
        ]);

        $this->actingAs($petugas)->get(route('aset.mutasi.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Aset/Mutasi/Index')
                ->has('mutations.data', 0)
                ->has('stats.total_mutations')
                ->has('stats.this_month')
                ->has('stats.unique_assets')
                ->has('stats.top_destination')
                ->has('filters.date_from')
                ->has('assets')
                ->has('locations'));

        $this->actingAs($petugas)->post(route('aset.mutasi.store', $asset), [
            'tanggal' => '2026-12-01',
            'to_location_id' => $secondLocation->id,
        ])->assertRedirect();

        $this->actingAs($petugas)->get(route('aset.mutasi.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('mutations.data', 1)
                ->where('stats.total_mutations', 1)
                ->where('stats.unique_assets', 1)
                ->where('stats.top_destination', $secondLocation->nama));
    }

    public function test_legacy_latest_asset_mutation_without_prior_responsible_party_stays_uneditable_and_undeletable(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        [$from, $to, $other] = $this->locations();
        $asset = Asset::create([
            'kode' => 'INV-003',
            'nama' => 'Scanner',
            'kategori' => 'Elektronik',
            'location_id' => $to->id,
            'penanggung_jawab' => 'Current Owner',
        ]);
        $mutation = AssetMutation::create([
            'asset_id' => $asset->id,
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'tanggal' => '2026-12-01',
            'pj_baru' => 'Current Owner',
        ]);

        $this->actingAs($admin)->get(route('aset.mutasi.edit', $mutation))->assertStatus(409);
        $this->actingAs($admin)->put(route('aset.mutasi.update', $mutation), [
            'to_location_id' => $other->id,
            'tanggal' => '2026-12-02',
        ])->assertStatus(409);
        $this->actingAs($admin)->delete(route('aset.mutasi.destroy', $mutation))->assertStatus(409);

        $this->assertDatabaseHas('asset_mutations', ['id' => $mutation->id]);
        $this->assertSame($to->id, $asset->fresh()->location_id);
        $this->assertSame('Current Owner', $asset->fresh()->penanggung_jawab);
    }

    private function item(): Item
    {
        return Item::create([
            'kode' => 'ATK-001',
            'nama' => 'Kertas',
            'kategori' => 'ATK',
            'satuan' => 'Rim',
            'status' => 'aktif',
        ]);
    }

    private function locations(): array
    {
        return [
            Location::create(['nama' => 'Gudang Satu']),
            Location::create(['nama' => 'Gudang Dua']),
            Location::create(['nama' => 'Gudang Tiga']),
        ];
    }
}
