<?php

namespace Database\Seeders;

use App\Modulos\Actividades\Enums\EstadoActividad;
use App\Modulos\Actividades\Modelos\Actividad;
use App\Modulos\Actividades\Modelos\Categoria;
use App\Modulos\Asistencia\Modelos\Asistencia;
use App\Modulos\Asistencia\Modelos\BitacoraContingencia;
use App\Modulos\Asistencia\Modelos\SesionAsistencia;
use App\Modulos\Asistencia\Servicios\ServicioTokenQR;
use App\Modulos\Comunidad\Modelos\Publicacion;
use App\Modulos\Identidad\Enums\RolSistema;
use App\Modulos\Identidad\Modelos\Rol;
use App\Modulos\Identidad\Modelos\Usuario;
use App\Modulos\Inscripciones\Acciones\InscribirAlumno;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Datos de demostración para la maqueta. Todas las contraseñas de prueba son «Pac2026demo».
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Pac2026demo';

    public function run(): void
    {
        Notification::fake();   // no enviar correos al sembrar
        $rol = fn (RolSistema $r) => Rol::where('clave', $r->value)->value('id');
        $usuario = function (RolSistema $r, string $nombre, string $apellidos, string $correo, ?string $boleta = null) use ($rol) {
            $u = Usuario::firstOrCreate(['correo' => $correo], [
                'rol_id' => $rol($r), 'nombre' => $nombre, 'apellidos' => $apellidos,
                'matricula' => $boleta, 'password' => self::PASSWORD,
            ]);
            $u->forceFill(['correo_verificado_en' => now()])->save();

            return $u;
        };

        $coord = $usuario(RolSistema::COORDINADOR, 'Laura', 'Méndez Ruiz', 'coordinacion@ipn.mx');
        $resp1 = $usuario(RolSistema::RESPONSABLE, 'Carlos', 'Hernández Vega', 'chernandez@ipn.mx');
        $resp2 = $usuario(RolSistema::RESPONSABLE, 'Ana', 'Torres Salinas', 'atorres@ipn.mx');
        $resp3 = $usuario(RolSistema::RESPONSABLE, 'Roberto', 'Aguilar Núñez', 'raguilar@ipn.mx');
        $resp4 = $usuario(RolSistema::RESPONSABLE, 'Patricia', 'Lozano Ibarra', 'plozano@ipn.mx');
        $alumnos = collect([
            ['Juan', 'Pérez López', '2023630101'], ['María', 'García Soto', '2023630102'],
            ['Diego', 'Ramírez Cruz', '2022630203'], ['Sofía', 'Martínez Ortega', '2024630304'],
            ['Luis', 'Flores Medina', '2022630405'], ['Valeria', 'Castillo Romero', '2023630506'],
        ])->map(fn ($a, $i) => $usuario(RolSistema::ALUMNO, $a[0], $a[1], "alumno{$i}@alumno.ipn.mx", $a[2]));
        $alumnos = $alumnos->concat($this->alumnosAdicionales($usuario));

        $cat = Categoria::pluck('id', 'nombre');
        $fin = now()->addMonths(3);
        $actividades = [
            ['Música', 'Taller de guitarra', 'Aprende acordes, rasgueos y canciones populares desde cero.', 'Sala de música, edificio de gobierno', 25, $resp1, [[1, '14:00', '16:00'], [3, '14:00', '16:00']]],
            ['Danza', 'Danza folklórica', 'Grupo representativo de danza folklórica mexicana.', 'Explanada principal', 30, $resp2, [[2, '13:00', '15:00'], [4, '13:00', '15:00']]],
            ['Teatro', 'Improvisación teatral', 'Juegos de improvisación para desarrollar expresión y confianza.', 'Auditorio A', 20, $resp1, [[5, '12:00', '14:00']]],
            ['Literatura', 'Círculo de lectura', 'Lectura y discusión de ciencia ficción latinoamericana.', 'Biblioteca, sala 2', 15, $resp2, [[3, '17:00', '18:30']]],
            ['Deportes', 'Ajedrez competitivo', 'Preparación para el torneo interpolitécnico.', 'Sala de usos múltiples', 16, $resp1, [[1, '10:00', '12:00'], [2, '10:00', '12:00'], [3, '10:00', '12:00'], [4, '10:00', '12:00'], [5, '10:00', '12:00']]],
            ['Artes visuales', 'Fotografía con celular', 'Composición, luz y edición básica para redes.', 'Laboratorio 3', 20, $resp2, [[4, '16:00', '18:00']]],
            ['Deportes', 'Fútbol', 'Entrenamiento de fútbol soccer y selección para el torneo interescolar.', 'Cancha de fútbol', 30, $resp3, [[1, '16:00', '18:00'], [3, '16:00', '18:00']]],
            ['Deportes', 'Fútbol americano', 'Equipo de fútbol americano: fundamentos, jugadas y acondicionamiento.', 'Campo de fútbol americano', 40, $resp3, [[2, '07:00', '09:00'], [4, '07:00', '09:00']]],
            ['Deportes', 'Tocho bandera', 'Fútbol americano sin contacto, mixto, para todos los niveles.', 'Cancha de fútbol', 24, $resp3, [[5, '14:00', '16:00']]],
            ['Deportes', 'Béisbol', 'Práctica de bateo, pitcheo y fildeo; partidos amistosos los viernes.', 'Campo de béisbol', 25, $resp3, [[2, '15:00', '17:00'], [5, '10:00', '12:00']]],
            ['Deportes', 'Voleibol', 'Equipos varonil y femenil de voleibol de sala.', 'Gimnasio', 24, $resp4, [[1, '12:00', '14:00'], [3, '12:00', '14:00']]],
            ['Tecnología', 'Ciberseguridad', 'Fundamentos de seguridad informática, análisis de vulnerabilidades y retos CTF.', 'Laboratorio de redes', 30, $resp4, [[2, '17:00', '19:00'], [4, '17:00', '19:00']]],
            ['Tecnología', 'Google: nube y herramientas', 'Introducción a Google Cloud, Workspace y preparación para certificaciones de Google.', 'Laboratorio 5', 30, $resp4, [[3, '15:00', '17:00']]],
            ['Tecnología', 'Programación competitiva', 'Algoritmos y estructuras de datos para concursos de programación.', 'Laboratorio 4', 30, $resp1, [[1, '18:00', '20:00'], [4, '14:00', '16:00']]],
            ['Tecnología', 'Mecatrónica y robótica', 'Diseño y construcción de robots con Arduino, sensores y motores.', 'Laboratorio de electrónica', 20, $resp2, [[2, '12:00', '14:00'], [5, '16:00', '18:00']]],
        ];

        foreach ($actividades as $k => [$categoria, $titulo, $desc, $lugar, $cupo, $resp, $horarios]) {
            // La mitad está en curso desde hace dos semanas (con historial de asistencia); la otra mitad inicia la próxima semana (permite probar la cancelación, RB9)
            $inicio = $k % 2 === 0 ? now()->startOfWeek()->subWeeks(2) : now()->next('Monday');
            $a = Actividad::firstOrCreate(['titulo' => $titulo], [
                'categoria_id' => $cat[$categoria], 'responsable_id' => $resp->id, 'creada_por' => $coord->id,
                'descripcion' => $desc, 'lugar' => $lugar, 'fecha_inicio' => $inicio, 'fecha_fin' => $fin,
                'cupo_maximo' => $cupo, 'imagen_ruta' => $this->imagenDemo($categoria, $titulo), 'estado' => EstadoActividad::PUBLICADA,
            ]);
            if ($a->horarios()->doesntExist()) {
                foreach ($horarios as [$dia, $hi, $hf]) {
                    $a->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => $hi, 'hora_fin' => $hf]);
                }
            }
        }

        // Algunas inscripciones de ejemplo: los 6 alumnos originales en las primeras actividades
        // y los alumnos adicionales repartidos en 2 o 3 actividades cada uno (respetando cupo y límite)
        $inscribir = app(InscribirAlumno::class);
        $ids = Actividad::orderBy('id')->pluck('id');
        mt_srand(630);
        foreach ($alumnos as $i => $alumno) {
            $elegidas = $i < 6 ? $ids->take(6)->slice($i % 3, 2) : $ids->shuffle(mt_rand())->take(mt_rand(2, 3));
            foreach ($elegidas as $id) {
                try {
                    $inscribir->ejecutar($alumno, $id);
                } catch (\Throwable) { /* ya inscrito */
                }
            }
        }

        // Ajedrez se imparte de lunes a viernes: con inscritos siempre hay una sesión de hoy para probar el QR
        $ajedrez = Actividad::where('titulo', 'Ajedrez competitivo')->value('id');
        foreach ($alumnos->slice(1, 4) as $alumno) {
            try {
                $inscribir->ejecutar($alumno, $ajedrez);
            } catch (\Throwable) { /* ya inscrito o límite */
            }
        }

        $this->sesionesPasadas();
        $this->publicacionesMuro($alumnos);

        // Actividad del periodo anterior: muestra el cierre automático (D-12) y el historial «Concluida» de los alumnos
        $pasada = Actividad::firstOrCreate(['titulo' => 'Torneo de ajedrez de otoño'], [
            'categoria_id' => $cat['Deportes'], 'responsable_id' => $resp1->id, 'creada_por' => $coord->id,
            'descripcion' => 'Torneo por sistema suizo del periodo anterior.', 'lugar' => 'Sala de usos múltiples',
            'fecha_inicio' => today()->subMonths(3), 'fecha_fin' => today()->subWeeks(2), 'cupo_maximo' => 16,
            'imagen_ruta' => $this->imagenDemo('Deportes', 'Torneo de ajedrez de otoño'), 'estado' => EstadoActividad::PUBLICADA,
        ]);
        if ($pasada->horarios()->doesntExist()) {
            $pasada->horarios()->create(['dia_semana' => 5, 'hora_inicio' => '12:00', 'hora_fin' => '14:00']);
            foreach ($alumnos->take(10) as $alumno) {
                $pasada->inscripciones()->create(['usuario_id' => $alumno->id, 'estado' => 'ACTIVA', 'fecha_inscripcion' => today()->subMonths(3)]);
            }
        }
        Artisan::call('pac:finalizar');
    }

    /** Sesiones de las dos semanas anteriores con asistencias (QR y algunas manuales), para reportes. */
    private function sesionesPasadas(): void
    {
        if (SesionAsistencia::exists()) {
            return;
        }
        mt_srand(2026);
        $actividades = Actividad::with(['horarios', 'inscripcionesActivas'])->where('fecha_inicio', '<', today())->get();
        foreach ($actividades as $a) {
            for ($d = today()->subDays(14); $d->lt(today()); $d = $d->addDay()) {
                foreach ($a->horariosDelDia($d) as $h) {
                    [$hh, $mm] = explode(':', $h->hora_inicio);
                    $sesion = SesionAsistencia::create([
                        'horario_id' => $h->id, 'abierta_por' => $a->responsable_id, 'fecha' => $d->toDateString(),
                        'inicio' => $d->copy()->setTime((int) $hh, (int) $mm), 'fin' => $d->copy()->setTime((int) $hh, (int) $mm)->addMinutes(20),
                        'secreto_hmac' => ServicioTokenQR::nuevoSecreto(), 'estado' => 'CERRADA',
                    ]);
                    foreach ($a->inscripcionesActivas as $k => $ins) {
                        if (mt_rand(1, 100) > 80) {
                            continue;   // ~20 % de inasistencia
                        }
                        $manual = mt_rand(1, 100) <= 12;
                        $asis = Asistencia::create([
                            'sesion_id' => $sesion->id, 'usuario_id' => $ins->usuario_id,
                            'registrada_por' => $manual ? $a->responsable_id : $ins->usuario_id,
                            'metodo' => $manual ? 'MANUAL' : 'QR', 'registrada_en' => $sesion->inicio->copy()->addMinutes(mt_rand(1, 15)),
                        ]);
                        if ($manual) {
                            BitacoraContingencia::create([
                                'sesion_id' => $sesion->id, 'asistencia_id' => $asis->id, 'alumno_id' => $ins->usuario_id,
                                'responsable_id' => $a->responsable_id, 'motivo' => 'FALLA_DISPOSITIVO_ALUMNO',
                                'detalle' => 'Teléfono sin batería',
                            ]);
                        }
                    }
                }
            }
        }
    }

    private function publicacionesMuro($alumnos): void
    {
        if (Publicacion::exists()) {
            return;
        }
        $textos = [
            ['¡Primera clase de guitarra! Ya me salen los acordes de Sol y Re 🎸', 'APROBADA'],
            ['La presentación de danza en la explanada estuvo increíble, gracias a todos los que fueron.', 'APROBADA'],
            ['Recomiendo muchísimo el círculo de lectura, el libro de esta semana está buenísimo.', 'APROBADA'],
            ['¿Alguien que quiera practicar ajedrez los viernes después del taller?', 'PENDIENTE'],
            ['Excelente ambiente en el taller, se aprende mucho.', 'PENDIENTE'],
        ];
        foreach ($textos as $k => [$texto, $estado]) {
            $alumno = $alumnos[$k % count($alumnos)];
            $actividadId = $alumno->inscripciones()->value('actividad_id');
            if ($actividadId) {
                Publicacion::create([
                    'usuario_id' => $alumno->id, 'actividad_id' => $actividadId, 'contenido' => $texto, 'estado_moderacion' => $estado,
                ]);
            }
        }
    }

    /**
     * 44 alumnos adicionales con nombres y boletas de ejemplo (en total 50 alumnos de demostración).
     * Correos alumno6@alumno.ipn.mx … alumno49@alumno.ipn.mx.
     */
    private function alumnosAdicionales(callable $usuario): Collection
    {
        $nombres = ['Andrea', 'Carlos', 'Daniela', 'Emilio', 'Fernanda', 'Gabriel', 'Hugo', 'Isabel', 'Jorge', 'Karla', 'Leonardo',
            'Mariana', 'Néstor', 'Óscar', 'Paola', 'Ricardo', 'Samantha', 'Tomás', 'Ximena', 'Alejandro', 'Brenda', 'Cristian'];
        $apellidos = ['Hernández', 'González', 'Rodríguez', 'Sánchez', 'Morales', 'Jiménez', 'Reyes', 'Gutiérrez', 'Vázquez', 'Domínguez',
            'Mendoza', 'Aguilar', 'Rojas', 'Navarro', 'Salazar', 'Cortés', 'Guerrero', 'Ortiz', 'Ríos', 'Luna', 'Delgado', 'Campos'];
        $generaciones = ['2022', '2023', '2024', '2025'];

        return collect(range(6, 49))->map(function (int $n) use ($usuario, $nombres, $apellidos, $generaciones) {
            $nombre = $nombres[$n % count($nombres)];
            $ap = $apellidos[($n * 7) % count($apellidos)].' '.$apellidos[($n * 3 + 5) % count($apellidos)];
            $boleta = $generaciones[$n % 4].'630'.str_pad((string) (100 + $n * 7), 3, '0', STR_PAD_LEFT);

            return $usuario(RolSistema::ALUMNO, $nombre, $ap, "alumno{$n}@alumno.ipn.mx", $boleta);
        });
    }

    /** Genera una imagen SVG sencilla por actividad (color de su categoría) para no depender de archivos externos. */
    private function imagenDemo(string $categoria, string $titulo): string
    {
        $ruta = 'demo/'.Str::slug($titulo).'.svg';
        $colores = ['Música' => '#006699', 'Danza' => '#7A2E5C', 'Teatro' => '#4A1430', 'Literatura' => '#7A4A2E',
            'Artes visuales' => '#2E5E6C', 'Deportes' => '#2E6C45', 'Tecnología' => '#003A57'];
        $c = $colores[$categoria] ?? '#006699';
        $texto = htmlspecialchars($titulo, ENT_XML1);
        $tam = mb_strlen($titulo) > 18 ? 48 : 64;
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 450"><rect width="800" height="450" fill="$c"/>
<circle cx="640" cy="110" r="160" fill="#ffffff" opacity=".08"/><circle cx="120" cy="400" r="220" fill="#ffffff" opacity=".06"/>
<text x="60" y="210" font-family="Arial, sans-serif" font-size="26" fill="#ffffff" opacity=".75">$categoria</text>
<text x="60" y="275" font-family="Arial, sans-serif" font-size="$tam" font-weight="700" fill="#ffffff">$texto</text></svg>
SVG;
        Storage::disk('public')->put($ruta, $svg);

        return $ruta;
    }
}
