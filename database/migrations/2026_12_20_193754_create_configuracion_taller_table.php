<?php

use App\Services\Taller\ConfiguracionTaller;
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
        Schema::create(ConfiguracionTaller::TABLA, function (Blueprint $table): void {
            $table->id();
            $table->json('lineas');
            $table->mediumText('logo');
            $table->string('logo_mime', 16);
            $table->string('nombre_jefe', ConfiguracionTaller::MAX_NOMBRE_JEFE)->nullable();
            $table->timestamps();
        });

        if (DB::table('permissions')->where('guard_name', 'web')->exists()) {
            DB::table('permissions')->insertOrIgnore([
                'name' => ConfiguracionTaller::PERMISO,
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
        DB::table('permissions')->where('name', ConfiguracionTaller::PERMISO)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists(ConfiguracionTaller::TABLA);
    }
};
