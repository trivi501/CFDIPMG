<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De dónde salió cada factura: 'autofactura' para las que timbró el contribuyente desde el portal
 * público; null para las que se hacen dentro del sistema. Las del portal que ya existían se
 * reconocen por la bitácora, que guarda la ruta de la API con que se dieron de alta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('origen', 20)->nullable()->after('is_global')->index()
                ->comment('autofactura = portal público; null = dentro del sistema');
        });

        if (! Schema::hasTable('auditoria')) {
            return;
        }

        $ids = DB::table('auditoria')
            ->where('tabla', 'invoices')
            ->where('accion', 'alta')
            ->where('origen', 'like', '%autofactura/facturar%')
            ->pluck('auditable_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach (array_chunk($ids, 500) as $lote) {
            DB::table('invoices')->whereIn('id', $lote)->update(['origen' => 'autofactura']);
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['origen']);
            $table->dropColumn('origen');
        });
    }
};
