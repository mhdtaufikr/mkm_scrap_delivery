<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_documents', function (Blueprint $table) {
            $table->string('security_photo_path')->nullable()->after('handover_path');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_documents', fn (Blueprint $table) => $table->dropColumn('security_photo_path'));
    }
};
