<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('prestamos', function (Blueprint $table) {
            $table->string('archivo_firmado')->nullable();
            $table->timestamp('firma_adjuntada_at')->nullable();
            $table->foreignId('firma_adjuntada_por')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prestamos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('firma_adjuntada_por');
            $table->dropColumn(['archivo_firmado', 'firma_adjuntada_at']);
        });
    }
};
