<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ResendVerificationEmailRequest;
use App\Models\User;
use App\Support\Security\MasksEmail;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Reenvío del correo de verificación del registro (DEF-48, RF-01).
 *
 * Quien acaba de registrarse todavía no tiene token, así que la ruta es pública y recibe el correo. La respuesta
 * es la misma exista o no la cuenta y esté o no verificada, para no revelar qué correos están registrados.
 */
#[Group('Autenticación', weight: 1)]
class ResendVerificationEmailController extends Controller
{
    /** Segundos de espera entre dos reenvíos al mismo correo, igual que el enlace para restablecer la contraseña. */
    public const COOLDOWN_SECONDS = 60;

    /**
     * Reenviar el correo de verificación.
     *
     * Solo manda el correo si la cuenta existe y no está verificada, y como máximo uno por minuto al mismo correo.
     *
     * @unauthenticated
     */
    public function __invoke(ResendVerificationEmailRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();
        $user = User::query()->where('email', $email)->first();

        $sent = false;
        if ($user instanceof User && ! $user->hasVerifiedEmail()) {
            $sent = RateLimiter::attempt(
                'verification-resend:'.sha1($email),
                1,
                fn () => $user->sendEmailVerificationNotification(),
                self::COOLDOWN_SECONDS,
            );
        }

        Log::channel('security')->info('Solicitud para reenviar el correo de verificación.', [
            'email' => MasksEmail::mask($email),
            'sent' => $sent,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Si tu cuenta está pendiente de verificar, te enviamos un nuevo correo.',
        ]);
    }
}
