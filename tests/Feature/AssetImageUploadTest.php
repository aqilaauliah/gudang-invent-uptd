<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssetImageUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_an_asset_with_a_multipart_photo_upload(): void
    {
        Storage::fake('public');
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $location = Location::create(['nama' => 'Gudang Utama']);
        $asset = Asset::create([
            'kode' => 'INV-001',
            'nama' => 'Laptop',
            'kategori' => 'Elektronik',
            'location_id' => $location->id,
            'kondisi' => 'Baik',
            'status' => 'Digunakan',
        ]);

        $this->actingAs($admin)
            ->post(route('aset.update', $asset), [
                '_method' => 'put',
                'kode' => $asset->kode,
                'nama' => $asset->nama,
                'kategori' => $asset->kategori,
                'location_id' => $location->id,
                'kondisi' => $asset->kondisi,
                'status' => $asset->status,
                'foto' => UploadedFile::fake()->image('asset.jpg'),
            ])
            ->assertRedirect(route('aset.index'));

        $asset->refresh();
        $this->assertNotNull($asset->foto);
        Storage::disk('public')->assertExists($asset->foto);
    }
}
