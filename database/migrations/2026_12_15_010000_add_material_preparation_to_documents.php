<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_documents', function (Blueprint $table) {
            $table->boolean('material_prepared')->default(false);
            $table->foreignId('ppc_completed_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ppc_completed_by');
            $table->dropColumn('material_prepared');
        });
    }
};
