<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_mutations', function (Blueprint $table) {
            $table->string('pj_sebelumnya')->nullable()->after('pj_baru');
            $table->boolean('snapshot_lengkap')->default(false)->after('pj_sebelumnya');
        });
    }

    public function down(): void
    {
        Schema::table('asset_mutations', function (Blueprint $table) {
            $table->dropColumn(['pj_sebelumnya', 'snapshot_lengkap']);
        });
    }
};
