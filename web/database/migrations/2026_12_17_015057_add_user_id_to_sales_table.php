<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Data dummy lama memakai nama teks. Dikosongkan, lalu diisi ulang oleh SaleSeeder.
        DB::table('sales')->truncate();

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('salesperson');
            $table->foreignId('user_id')->nullable()->after('team')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->string('salesperson')->default('');
        });
    }
};