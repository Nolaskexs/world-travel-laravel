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
        Schema::table('reservas', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservas', 'checkin_estado')) {
                $table->string('checkin_estado', 20)->default('pendiente')->after('estado');
            }
            if (! Schema::hasColumn('reservas', 'checkin_realizado_en')) {
                $table->timestamp('checkin_realizado_en')->nullable()->after('checkin_estado');
            }
            if (! Schema::hasColumn('reservas', 'checkin_demo_habilitado')) {
                $table->boolean('checkin_demo_habilitado')->default(false)->after('checkin_realizado_en');
            }
            if (! Schema::hasColumn('reservas', 'checkin_tramos')) {
                $table->json('checkin_tramos')->nullable()->after('checkin_demo_habilitado');
            }
        });

        Schema::table('reserva_pasajeros', function (Blueprint $table): void {
            if (! Schema::hasColumn('reserva_pasajeros', 'es_titular')) {
                $table->boolean('es_titular')->default(false)->after('reserva_id');
            }
            if (! Schema::hasColumn('reserva_pasajeros', 'tipo_documento')) {
                $table->string('tipo_documento', 20)->nullable()->after('documento');
            }
            if (! Schema::hasColumn('reserva_pasajeros', 'nacionalidad')) {
                $table->string('nacionalidad', 60)->nullable()->after('tipo_documento');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table): void {
            $cols = array_filter([
                'checkin_estado',
                'checkin_realizado_en',
                'checkin_demo_habilitado',
                'checkin_tramos',
            ], fn (string $col): bool => Schema::hasColumn('reservas', $col));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('reserva_pasajeros', function (Blueprint $table): void {
            $cols = array_filter([
                'es_titular',
                'tipo_documento',
                'nacionalidad',
            ], fn (string $col): bool => Schema::hasColumn('reserva_pasajeros', $col));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
