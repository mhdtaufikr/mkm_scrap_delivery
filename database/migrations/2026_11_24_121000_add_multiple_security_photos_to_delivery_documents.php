<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_documents', function (Blueprint $table) {
            $table->json('security_photo_paths')->nullable()->after('security_photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_documents', fn (Blueprint $table) => $table->dropColumn('security_photo_paths'));
    }
};
