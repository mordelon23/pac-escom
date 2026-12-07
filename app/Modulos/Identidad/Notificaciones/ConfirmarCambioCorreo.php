<?php

namespace App\Modulos\Identidad\Notificaciones;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** RB15 — Enlace para confirmar el correo nuevo. Se envía a la dirección nueva, no a la registrada. */
class ConfirmarCambioCorreo extends Notification
{
    use Queueable;

    public function __construct(public string $nombre, public string $enlace, public int $minutos) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirma tu nuevo correo del Portal de Actividades Culturales')
            ->greeting('Hola, '.$this->nombre)
            ->line('Solicitaste usar esta dirección como tu correo en el Portal de Actividades Culturales de la ESCOM.')
            ->action('Confirmar correo nuevo', $this->enlace)
            ->line("El enlace es válido durante {$this->minutos} minutos. Hasta que lo confirmes seguirás entrando con tu correo anterior.")
            ->line('Si no hiciste esta solicitud, ignora este mensaje.');
    }
}
