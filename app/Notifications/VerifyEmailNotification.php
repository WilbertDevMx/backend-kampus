<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * Correo de verificación del registro (T-04, RF-01), enviado por la cola para que el registro no espere
 * al servidor de correo.
 */
class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * El enlace abre la pantalla `/auth/verify-email` del frontend con `id`, `hash`, `expires` y
     * `signature`; esa pantalla llama a `GET /api/email/verify/{id}/{hash}` con la firma.
     */
    protected function verificationUrl($notifiable): string
    {
        $id = $notifiable->getKey();
        $hash = sha1($notifiable->getEmailForVerification());

        // Firma relativa (la ruta usa `signed:relative`): no depende del host de la API.
        $signedPath = URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes(Config::get('auth.verification.expire', 60)),
            ['id' => $id, 'hash' => $hash],
            absolute: false,
        );

        parse_str((string) parse_url($signedPath, PHP_URL_QUERY), $signature);

        return rtrim((string) Config::get('app.frontend_url'), '/').'/auth/verify-email?'
            .http_build_query(['id' => $id, 'hash' => $hash] + $signature);
    }

    /**
     * Textos en español (DEF-47): el correo de Laravel viene en inglés ("Verify Email Address").
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = Config::get('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject('Verifica tu correo de Kampus')
            ->greeting('Hola')
            ->line('Gracias por registrarte en Kampus. Toca el botón para verificar tu correo institucional y activar tu cuenta.')
            ->action('Verificar correo', $url)
            ->line("El enlace vence en {$minutes} minutos.")
            ->line('Si no creaste una cuenta en Kampus, ignora este correo.')
            ->salutation('El equipo de Kampus');
    }
}
