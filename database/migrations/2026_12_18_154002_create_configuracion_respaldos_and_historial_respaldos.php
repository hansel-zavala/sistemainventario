<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_respaldos', function (Blueprint $table): void {
            $table->id();
            $table->boolean('automatico')->default(true);
            $table->string('hora', 5)->default('02:05');
            $table->boolean('externo')->default(false);
            $table->text('carpeta')->nullable();
            $table->string('correo')->nullable();
            $table->timestamps();
        });
        DB::table('configuracion_respaldos')->insert([
            'id' => 1, 'externo' => (bool) config('database.respaldo_externo'),
            'carpeta' => config('database.respaldo_externo'), 'correo' => config('database.respaldo_alerta'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::create('historial_respaldos', function (Blueprint $table): void {
            $table->id();
            $table->string('origen', 20);
            $table->string('operacion', 20);
            $table->string('estado', 20);
            $table->string('archivo')->nullable()->index();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->boolean('externo')->default(false);
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index(['estado', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_respaldos');
        Schema::dropIfExists('configuracion_respaldos');
    }
};
