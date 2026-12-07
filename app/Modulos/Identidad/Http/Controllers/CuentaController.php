<?php

namespace App\Modulos\Identidad\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modulos\Compartido\Auditoria\Auditor;
use App\Modulos\Compartido\Notificaciones\Notificador;
use App\Modulos\Identidad\Modelos\Usuario;
use App\Modulos\Identidad\Notificaciones\AvisoCambioCorreo;
use App\Modulos\Identidad\Notificaciones\ConfirmarCambioCorreo;
use App\Modulos\Identidad\Reglas\CorreoAlumnoIpn;
use App\Modulos\Identidad\Reglas\CorreoPersonalIpn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Mi cuenta: consulta de los datos personales registrados (RNF8), cambio de contraseña (RB2) y de correo (RB15). */
class CuentaController extends Controller
{
    public function show(Request $request): View
    {
        return view('cuenta', ['u' => $request->user()->fresh()]);   // incluye todas las columnas (modo estricto)
    }

    public function actualizarContrasena(Request $request): RedirectResponse
    {
        $request->validate([
            'actual' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'max:64', 'different:actual', Password::min(8)->mixedCase()->numbers()],
        ], [
            'actual.current_password' => 'La contraseña actual no es correcta.',
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ], ['actual' => 'contraseña actual', 'password' => 'nueva contraseña']);

        $request->user()->forceFill(['password' => $request->password])->save();
        $request->session()->regenerate();
        Auditor::registrar('cuenta.cambiar_contrasena', 'usuarios', $request->user()->id);

        return back()->with('estado', 'Tu contraseña se actualizó correctamente.');
    }

    /** Minutos de validez del enlace de confirmación del correo nuevo. */
    public const MINUTOS_ENLACE = 60;

    /**
     * RB15 — Solicitar el cambio de correo. Se valida la contraseña actual y el dominio que corresponde al rol (RB1);
     * el correo no cambia todavía: se envía un enlace firmado a la dirección nueva y un aviso a la registrada.
     */
    public function solicitarCambioCorreo(Request $request): RedirectResponse
    {
        $u = $request->user();
        $request->merge(['correo_nuevo' => mb_strtolower(trim((string) $request->input('correo_nuevo')))]);
        $request->validateWithBag('correo', [
            'correo_nuevo' => ['required', 'string', 'max:120', 'email:rfc', $u->esAlumno() ? new CorreoAlumnoIpn : new CorreoPersonalIpn,
                'not_in:'.$u->correo, 'unique:usuarios,correo'],
            'actual_correo' => ['required', 'current_password'],
        ], [
            'correo_nuevo.not_in' => 'Ese ya es tu correo actual.',
            'correo_nuevo.unique' => 'Ese correo ya pertenece a otra cuenta.',
            'actual_correo.current_password' => 'La contraseña actual no es correcta.',
        ], ['correo_nuevo' => 'correo nuevo', 'actual_correo' => 'contraseña actual']);

        $nuevo = $request->input('correo_nuevo');
        $enlace = URL::temporarySignedRoute('cuenta.correo.confirmar', now()->addMinutes(self::MINUTOS_ENLACE), [
            'usuario' => $u->id, 'correo' => $nuevo, 'anterior' => sha1($u->correo),
        ]);
        Notificador::enviar(Notification::route('mail', $nuevo), new ConfirmarCambioCorreo($u->nombre, $enlace, self::MINUTOS_ENLACE));
        Notificador::enviar($u, new AvisoCambioCorreo($nuevo, false));
        Auditor::registrar('cuenta.solicitar_cambio_correo', 'usuarios', $u->id, ['correo_nuevo' => $nuevo]);

        $mensaje = "Te enviamos un enlace a {$nuevo}. Ábrelo en los próximos ".self::MINUTOS_ENLACE.' minutos para confirmar el cambio.';
        // En desarrollo, con el correo configurado para escribirse en la bitácora, se muestra el enlace para poder probar el flujo.
        if (app()->environment('local') && config('mail.default') === 'log') {
            return back()->with('estado', $mensaje)->with('enlace_demo', $enlace);
        }

        return back()->with('estado', $mensaje);
    }

    /**
     * RB15 — Confirmar el correo nuevo desde el enlace firmado. El enlace deja de servir si expiró, si fue alterado,
     * si el correo de la cuenta cambió desde la solicitud o si otra cuenta tomó esa dirección mientras tanto.
     */
    public function confirmarCambioCorreo(Request $request, Usuario $usuario): RedirectResponse
    {
        abort_unless($request->user()->is($usuario), 403, 'Este enlace pertenece a otra cuenta. Inicia sesión con la cuenta que solicitó el cambio.');
        $nuevo = (string) $request->query('correo');
        if (! hash_equals(sha1($usuario->correo), (string) $request->query('anterior'))) {
            return redirect()->route('cuenta')->with('error', 'Este enlace ya no es válido porque el correo de tu cuenta cambió después de solicitarlo.');
        }
        if (Usuario::where('correo', $nuevo)->whereKeyNot($usuario->id)->exists()) {
            return redirect()->route('cuenta')->with('error', 'Ese correo ya pertenece a otra cuenta. Solicita el cambio con otra dirección.');
        }

        $anterior = $usuario->correo;
        $usuario->forceFill(['correo' => $nuevo, 'correo_verificado_en' => now()])->save();
        Notificador::enviar(Notification::route('mail', $anterior), new AvisoCambioCorreo($nuevo, true));
        Auditor::registrar('cuenta.cambiar_correo', 'usuarios', $usuario->id, ['anterior' => $anterior, 'nuevo' => $nuevo]);

        return redirect()->route('cuenta')->with('estado', "Listo: tu correo ahora es {$nuevo}. Úsalo para iniciar sesión.");
    }
}
