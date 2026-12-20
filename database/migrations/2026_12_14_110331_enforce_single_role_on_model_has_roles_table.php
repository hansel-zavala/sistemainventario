<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Administracion\Auditorias\RegistrarAuditoria;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNAS = ['model_id', 'model_type'];

    public function up(): void
    {
        DB::transaction(function (): void {
            ProtegerSuperadministrador::bloquearRol();

            $prioridad = [User::ROL_SUPERADMINISTRADOR, User::ROL_ADMINISTRADOR, User::ROL_TECNICO];
            $duplicados = User::query()->has('roles', '>', 1)->with('roles')->lockForUpdate();
            foreach ($duplicados->lazyById(100) as $usuario) {
                $roles = $usuario->roles->toBase()->where('guard_name', 'web')->keyBy('name');
                if ($roles->count() !== $usuario->roles->count() || $roles->keys()->diff($prioridad)->isNotEmpty()) {
                    throw new RuntimeException("Revisa los roles no reconocidos de la cuenta #{$usuario->id} antes de continuar.");
                }

                $principal = collect($prioridad)->first(fn (string $rol): bool => $roles->has($rol));
                $usuario->roles()->detach($roles->except($principal)->pluck('id')->all());
                RegistrarAuditoria::cambioRol($usuario, $roles->keys()->implode(', '), $principal);
            }

            if (DB::table('model_has_roles')->select(self::COLUMNAS)->groupBy(self::COLUMNAS)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Quedan asignaciones múltiples sin usuario. Revísalas antes de crear el índice único.');
            }
        }, 3);

        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->unique(self::COLUMNAS);
            $table->dropIndex(self::COLUMNAS);
        });
    }

    /** Revertir el índice no vuelve a conceder roles retirados. */
    public function down(): void
    {
        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->index(self::COLUMNAS);
            $table->dropUnique(self::COLUMNAS);
        });
    }
};
