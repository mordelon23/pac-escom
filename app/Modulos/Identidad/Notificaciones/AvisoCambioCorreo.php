<?php

namespace App\Modulos\Identidad\Notificaciones;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** RB15 — Aviso de seguridad al correo anterior cuando se solicita o se confirma un cambio de correo. */
class AvisoCambioCorreo extends Notification
{
    use Queueable;

    public function __construct(public string $correoNuevo, public bool $confirmado) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $oculto = preg_replace('/(?<=^.).*(?=@)/u', '***', $this->correoNuevo);
        $m = (new MailMessage)->subject($this->confirmado ? 'Tu correo del portal cambió' : 'Solicitud de cambio de correo')
            ->greeting('Hola, '.$notifiable->nombre);

        return $this->confirmado
            ? $m->line("Tu cuenta del Portal de Actividades Culturales ahora usa el correo {$oculto}.")
                ->line('Si no fuiste tú, acude de inmediato a la Coordinación Cultural de la ESCOM.')
            : $m->line("Se solicitó cambiar el correo de tu cuenta a {$oculto}. El cambio se aplicará solo cuando se confirme desde esa dirección.")
                ->line('Si no fuiste tú, cambia tu contraseña desde «Mi cuenta».');
    }
}
