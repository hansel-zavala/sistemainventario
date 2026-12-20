<?php

use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create(EncabezadoExportacion::TABLA, function (Blueprint $table): void {
            $table->id();
            $table->json('lineas');
            $table->mediumText('logo')->nullable();
            $table->string('logo_mime', 16)->nullable();
            $table->timestamps();
        });

        DB::table(EncabezadoExportacion::TABLA)->insert([
            'id' => 1,
            'lineas' => json_encode(EncabezadoExportacion::LINEAS_INICIALES, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (DB::table('permissions')->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insertOrIgnore([
                'name' => EncabezadoExportacion::PERMISO,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('permissions')->where('name', EncabezadoExportacion::PERMISO)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists(EncabezadoExportacion::TABLA);
    }
};
