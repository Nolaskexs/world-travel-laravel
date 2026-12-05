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
        Schema::table('reserva_pasajeros', function (Blueprint $table) {
            if (! Schema::hasColumn('reserva_pasajeros', 'tipo_asiento')) {
                $table->string('tipo_asiento', 10)->default('std')->after('nacionalidad');
            }
            if (! Schema::hasColumn('reserva_pasajeros', 'precio_asiento')) {
                $table->decimal('precio_asiento', 10, 2)->default(0)->after('tipo_asiento');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reserva_pasajeros', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['tipo_asiento', 'precio_asiento'],
                fn (string $column): bool => Schema::hasColumn('reserva_pasajeros', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
