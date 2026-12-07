<?php

namespace App\Console\Commands;

use App\Modulos\Actividades\Enums\EstadoActividad;
use App\Modulos\Actividades\Modelos\Actividad;
use App\Modulos\Asistencia\Enums\EstadoSesion;
use App\Modulos\Asistencia\Modelos\SesionAsistencia;
use App\Modulos\Compartido\Auditoria\Auditor;
use App\Modulos\Inscripciones\Enums\EstadoInscripcion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Corrección del defecto D-12 — Cierra el periodo de las actividades que ya terminaron:
 *   · la actividad PUBLICADA cuya fecha de fin ya pasó cambia a FINALIZADA;
 *   · sus inscripciones ACTIVAS cambian a CONCLUIDA, con lo que dejan de contar para el límite de RB6;
 *   · las sesiones de asistencia que quedaron abiertas se cierran.
 * Se programa a diario (routes/console.php) y puede ejecutarse a mano:
 *   php artisan pac:finalizar
 */
class FinalizarActividades extends Command
{
    protected $signature = 'pac:finalizar';

    protected $description = 'Finaliza las actividades cuyo periodo terminó y concluye sus inscripciones';

    public function handle(): int
    {
        $hoy = now()->toDateString();
        $actividades = 0;
        $inscripciones = 0;

        Actividad::query()
            ->where('estado', EstadoActividad::PUBLICADA)
            ->where('fecha_fin', '<', $hoy)
            ->orderBy('id')
            ->each(function (Actividad $a) use (&$actividades, &$inscripciones) {
                DB::transaction(function () use ($a, &$actividades, &$inscripciones) {
                    $concluidas = $a->inscripciones()
                        ->where('estado', EstadoInscripcion::ACTIVA)
                        ->update(['estado' => EstadoInscripcion::CONCLUIDA, 'updated_at' => now()]);
                    SesionAsistencia::whereIn('horario_id', $a->horarios()->select('id'))
                        ->where('estado', '!=', EstadoSesion::CERRADA)
                        ->update(['estado' => EstadoSesion::CERRADA, 'fin' => now(), 'updated_at' => now()]);
                    $a->update(['estado' => EstadoActividad::FINALIZADA]);
                    Auditor::registrar('actividad.finalizar', 'actividades', $a->id, ['inscripciones_concluidas' => $concluidas]);
                    $actividades++;
                    $inscripciones += $concluidas;
                });
            });

        $this->info("Actividades finalizadas: {$actividades}; inscripciones concluidas: {$inscripciones}");

        return self::SUCCESS;
    }
}
