<?php

namespace Tests\Feature\Requisitos;

use App\Modulos\Actividades\Enums\EstadoActividad;
use App\Modulos\Asistencia\Enums\EstadoSesion;
use App\Modulos\Asistencia\Modelos\SesionAsistencia;
use App\Modulos\Compartido\Excepciones\ReglaNegocioException;
use App\Modulos\Identidad\Enums\RolSistema;
use App\Modulos\Identidad\Notificaciones\AvisoCambioCorreo;
use App\Modulos\Identidad\Notificaciones\ConfirmarCambioCorreo;
use App\Modulos\Inscripciones\Acciones\InscribirAlumno;
use App\Modulos\Inscripciones\Enums\EstadoInscripcion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Support\CreaDatos;
use Tests\TestCase;

/** Correcciones posteriores a la verificación de conformidad del diseño: defecto D-12 y regla RB15. */
class CorreccionesTest extends TestCase
{
    use CreaDatos, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarRoles();
        Notification::fake();
    }

    /** Lleva una actividad al pasado: periodo de hace dos meses a ayer. */
    private function terminar($actividad): void
    {
        $actividad->forceFill(['fecha_inicio' => now()->subMonths(2)->toDateString(), 'fecha_fin' => now()->subDay()->toDateString()])->save();
    }

    public function test_d12_finaliza_actividades_vencidas_y_concluye_sus_inscripciones(): void
    {
        $vencida = $this->actividad();
        $vigente = $this->actividad();
        [$a1, $a2] = [$this->usuario(), $this->usuario()];
        foreach ([$a1, $a2] as $al) {
            app(InscribirAlumno::class)->ejecutar($al, $vencida->id);
            app(InscribirAlumno::class)->ejecutar($al, $vigente->id);
        }
        $sesion = SesionAsistencia::create(['horario_id' => $vencida->horarios->first()->id, 'abierta_por' => $vencida->responsable_id,
            'fecha' => now()->toDateString(), 'inicio' => now(), 'secreto_hmac' => str_repeat('a', 64), 'estado' => EstadoSesion::ABIERTA]);
        $this->terminar($vencida);

        $this->artisan('pac:finalizar')->expectsOutputToContain('Actividades finalizadas: 1; inscripciones concluidas: 2')->assertSuccessful();

        $this->assertSame(EstadoActividad::FINALIZADA, $vencida->fresh()->estado);
        $this->assertSame(EstadoActividad::PUBLICADA, $vigente->fresh()->estado);
        $this->assertSame(2, $vencida->inscripciones()->where('estado', EstadoInscripcion::CONCLUIDA)->count());
        $this->assertSame(2, $vigente->inscripcionesActivas()->count());
        $this->assertSame(EstadoSesion::CERRADA, $sesion->fresh()->estado);
        $this->assertDatabaseHas('auditoria', ['accion' => 'actividad.finalizar', 'entidad_id' => $vencida->id]);

        $this->artisan('pac:finalizar')->expectsOutputToContain('Actividades finalizadas: 0');   // idempotente
    }

    public function test_d12_las_inscripciones_concluidas_liberan_el_limite_de_rb6(): void
    {
        $alumno = $this->usuario();
        $actividades = collect(range(1, 5))->map(fn () => $this->actividad());
        $actividades->each(fn ($a) => app(InscribirAlumno::class)->ejecutar($alumno, $a->id));
        $sexta = $this->actividad();

        try {
            app(InscribirAlumno::class)->ejecutar($alumno, $sexta->id);
            $this->fail('Se esperaba el incumplimiento de RB6');
        } catch (ReglaNegocioException $e) {
            $this->assertSame('RB6', $e->regla);
        }

        $this->terminar($actividades->first());
        $this->artisan('pac:finalizar')->assertSuccessful();

        $this->assertSame(EstadoInscripcion::ACTIVA, app(InscribirAlumno::class)->ejecutar($alumno, $sexta->id)->estado);
        $this->actingAs($alumno)->get('/mis-actividades')->assertOk()->assertSee('Concluida');
    }

    public function test_d12_el_comando_esta_programado_a_diario(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('pac:finalizar');
    }

    public function test_rb15_validaciones_del_cambio_de_correo(): void
    {
        $alumno = $this->usuario();
        $otro = $this->usuario();
        $this->actingAs($alumno);
        $enviar = fn (array $datos) => $this->put('/mi-cuenta/correo', $datos + ['actual_correo' => 'Secreta123']);

        $enviar(['correo_nuevo' => 'nuevo@gmail.com'])->assertSessionHasErrorsIn('correo', 'correo_nuevo');      // RB1: dominio
        $enviar(['correo_nuevo' => 'nuevo@ipn.mx'])->assertSessionHasErrorsIn('correo', 'correo_nuevo');         // dominio de personal
        $enviar(['correo_nuevo' => $alumno->correo])->assertSessionHasErrorsIn('correo', 'correo_nuevo');       // el mismo
        $enviar(['correo_nuevo' => strtoupper($otro->correo)])->assertSessionHasErrorsIn('correo', 'correo_nuevo'); // ya registrado
        $this->put('/mi-cuenta/correo', ['correo_nuevo' => 'nuevo@alumno.ipn.mx', 'actual_correo' => 'Incorrecta1'])
            ->assertSessionHasErrorsIn('correo', 'actual_correo');

        Notification::assertNothingSent();
        $this->assertSame($alumno->correo, $alumno->fresh()->correo);
    }

    public function test_rb15_el_correo_cambia_solo_al_confirmar_desde_el_correo_nuevo(): void
    {
        $alumno = $this->usuario();
        $anterior = $alumno->correo;
        $this->actingAs($alumno)->put('/mi-cuenta/correo', ['correo_nuevo' => ' Nuevo.Correo@Alumno.IPN.mx ', 'actual_correo' => 'Secreta123'])
            ->assertSessionHasNoErrors()->assertSessionHas('estado');

        $this->assertSame($anterior, $alumno->fresh()->correo);   // todavía no cambia
        $enlace = null;
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmarCambioCorreo::class, function ($n, $canales, $destino) use (&$enlace) {
            $enlace = $n->enlace;

            return $destino->routes['mail'] === 'nuevo.correo@alumno.ipn.mx';
        });
        Notification::assertSentTo($alumno, AvisoCambioCorreo::class, fn ($n) => ! $n->confirmado);

        $this->get($enlace)->assertRedirect('/mi-cuenta')->assertSessionHas('estado');
        $this->assertSame('nuevo.correo@alumno.ipn.mx', $alumno->fresh()->correo);
        $this->assertNotNull($alumno->fresh()->correo_verificado_en);
        $this->assertDatabaseHas('auditoria', ['accion' => 'cuenta.cambiar_correo', 'entidad_id' => $alumno->id]);
        Notification::assertSentTo(new AnonymousNotifiable, AvisoCambioCorreo::class,
            fn ($n, $c, $destino) => $n->confirmado && $destino->routes['mail'] === $anterior);

        // Reutilizar el enlace ya no sirve: el correo de la cuenta cambió
        $this->get($enlace)->assertRedirect('/mi-cuenta')->assertSessionHas('error');
    }

    public function test_rb15_enlaces_alterados_vencidos_o_ajenos_se_rechazan(): void
    {
        $alumno = $this->usuario();
        $intruso = $this->usuario();
        $firmar = fn ($min, $correo = 'nuevo@alumno.ipn.mx', $u = null) => URL::temporarySignedRoute('cuenta.correo.confirmar',
            now()->addMinutes($min), ['usuario' => ($u ?? $alumno)->id, 'correo' => $correo, 'anterior' => sha1(($u ?? $alumno)->correo)]);

        $alterado = str_replace('nuevo%40', 'otro%40', $firmar(60));
        $this->actingAs($alumno)->get($alterado)->assertForbidden();
        $this->get($firmar(-1))->assertForbidden();                         // vencido
        $this->actingAs($intruso)->get($firmar(60))->assertForbidden();     // de otra cuenta

        $personal = $this->usuario(RolSistema::COORDINADOR);
        $this->actingAs($personal)->put('/mi-cuenta/correo', ['correo_nuevo' => 'nuevo@alumno.ipn.mx', 'actual_correo' => 'Secreta123'])
            ->assertSessionHasErrorsIn('correo', 'correo_nuevo');           // el personal usa @ipn.mx

        $this->assertSame($alumno->correo, $alumno->fresh()->correo);
    }
}
