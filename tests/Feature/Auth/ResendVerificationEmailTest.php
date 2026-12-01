<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Reenvío del correo de verificación (DEF-48).
 */
class ResendVerificationEmailTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/email/verification-notification';

    private const GENERIC_MESSAGE = 'Si tu cuenta está pendiente de verificar, te enviamos un nuevo correo.';

    public function test_an_unverified_account_receives_a_new_verification_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'alumno@uttcampus.edu.mx']);

        $this->postJson(self::URL, ['email' => '  Alumno@UTTcampus.edu.mx '])
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        Notification::assertSentToOnce($user, VerifyEmailNotification::class);
    }

    public function test_a_verified_account_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'alumno@uttcampus.edu.mx']);

        $this->postJson(self::URL, ['email' => 'alumno@uttcampus.edu.mx'])
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        Notification::assertNothingSent();
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->postJson(self::URL, ['email' => 'nadie@uttcampus.edu.mx'])
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        Notification::assertNothingSent();
    }

    public function test_the_same_email_gets_at_most_one_email_per_minute(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'alumno@uttcampus.edu.mx']);

        $this->postJson(self::URL, ['email' => 'alumno@uttcampus.edu.mx'])->assertOk();
        $this->postJson(self::URL, ['email' => 'alumno@uttcampus.edu.mx'])
            ->assertOk()
            ->assertExactJson(['message' => self::GENERIC_MESSAGE]);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);

        $this->travel(61)->seconds();
        $this->postJson(self::URL, ['email' => 'alumno@uttcampus.edu.mx'])->assertOk();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);
    }

    public function test_requests_are_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 6) as $attempt) {
            $this->postJson(self::URL, ['email' => "nadie{$attempt}@uttcampus.edu.mx"])->assertOk();
        }

        $this->postJson(self::URL, ['email' => 'nadie7@uttcampus.edu.mx'])->assertTooManyRequests();
    }

    public function test_the_email_is_required_and_must_be_valid(): void
    {
        $this->postJson(self::URL, [])->assertInvalid(['email']);
        $this->postJson(self::URL, ['email' => 'no-es-correo'])->assertInvalid(['email']);
    }
}
