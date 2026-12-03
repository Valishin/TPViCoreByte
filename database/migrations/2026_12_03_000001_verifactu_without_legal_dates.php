<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VERI*FACTU sin fechas legales en el código (1.1.5):
 *  - el entorno de la AEAT se guarda en el estado de cada registro;
 *  - se anulan las activaciones programadas: hasta ahora solo se podían programar
 *    para las fechas legales antiguas, así que toda fecha futura es una de ellas;
 *  - un equipo de cliente que estuviera activo contra el entorno de PRUEBAS se
 *    desactiva: ahora enviaría a producción con una cadena empezada en pruebas.
 * Todo queda en auditoría. Los equipos activos en producción no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = DB::table('settings')->first();

        Schema::table('fiscal_record_states', fn (Blueprint $t) => $t->string('environment', 12)->default($settings?->verifactu_environment ?? 'produccion'));
        Schema::table('fiscal_record_states', fn (Blueprint $t) => $t->string('environment', 12)->default('produccion')->change());
        // Los ya enviados, con el entorno al que fueron de verdad.
        DB::statement('UPDATE fiscal_record_states SET environment = s.environment FROM verifactu_submissions s WHERE s.id = fiscal_record_states.last_submission_id');

        if (! $settings || ! $settings->verifactu_enabled || ! $settings->verifactu_started_at) {
            return;
        }
        $active = Carbon::parse($settings->verifactu_started_at)->isPast();   // hora de la aplicación (Madrid)
        $action = match (true) {
            ! $active => 'verifactu.programacion_anulada',
            $settings->verifactu_environment !== 'produccion' && config('tpv.install_mode') === 'cliente' => 'verifactu.pruebas_desactivado',
            default => null,
        };
        if (! $action) {
            return;
        }
        DB::table('settings')->where('id', $settings->id)->update(['verifactu_enabled' => false, 'verifactu_started_at' => null]);
        DB::table('audit_logs')->insert([
            'action' => $action, 'subject_type' => 'App\\Models\\Setting', 'subject_id' => $settings->id,
            'old_values' => json_encode(['verifactu_started_at' => $settings->verifactu_started_at, 'entorno' => $settings->verifactu_environment]),
            'new_values' => json_encode(['verifactu_started_at' => null]),
        ]);
    }

    public function down(): void
    {
        Schema::table('fiscal_record_states', fn (Blueprint $t) => $t->dropColumn('environment'));
    }
};
