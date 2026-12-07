<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Respaldo diario de la base de datos a las 02:30 (ver app/Console/Commands/RespaldarBaseDatos.php).
Schedule::command('pac:respaldo')->dailyAt('02:30')->withoutOverlapping();

// RF8: recordatorio por correo 24 h antes de que inicie cada actividad (revisa cada hora).
Schedule::command('pac:recordatorios')->hourly()->withoutOverlapping();

// D-12: al iniciar cada día, las actividades cuyo periodo terminó pasan a FINALIZADA y sus inscripciones a CONCLUIDA.
Schedule::command('pac:finalizar')->dailyAt('00:05')->withoutOverlapping();
