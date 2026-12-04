<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('irrigation_asset_cac_members', function (Blueprint $table): void {
            $table->string('member_name')->nullable()->change();
            $table->string('position')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('irrigation_asset_cac_members')->whereNull('member_name')->update(['member_name' => '']);
        DB::table('irrigation_asset_cac_members')->whereNull('position')->update(['position' => '']);

        Schema::table('irrigation_asset_cac_members', function (Blueprint $table): void {
            $table->string('member_name')->nullable(false)->change();
            $table->string('position')->nullable(false)->change();
        });
    }
};
