<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\GroupReviewController;
use App\Http\Controllers\Admin\OfficialGroupController;
use App\Http\Controllers\Admin\ReportReviewController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\UserModerationController;
use App\Http\Controllers\Auth\AuthTokenController;
use App\Http\Controllers\Auth\PhoneController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\TwoFactorLoginController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\DiscoveryFilterController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\Groups\GroupActivityController;
use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupImageController;
use App\Http\Controllers\Groups\GroupMembershipController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\Messages\MessageController;
use App\Http\Controllers\NearbyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileInterestController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\RecoverPasswordController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResendVerificationEmailController;
use App\Http\Controllers\SmsPasswordRecoveryController;
use App\Http\Controllers\SwipeController;
use App\Http\Controllers\UniversityController;
use App\Http\Controllers\UserLocationController;
use App\Http\Controllers\VideoCallController;
use App\Http\Controllers\ZoneController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Registro con correo institucional y verificación por enlace firmado (T-04, RF-01).
Route::post('/register', [RegisterController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('auth.register');

// El correo abre la pantalla del frontend, que llama aquí con `expires` y `signature`. La firma es
// relativa para que no dependa del host con que la app llama a la API (localhost, IP de la red, etc.).
Route::get('/email/verify/{id}/{hash}', EmailVerificationController::class)
    ->middleware('signed:relative')
    ->name('verification.verify');

// Reenviar el correo de verificación desde la pantalla "Revisa tu correo" de la app (DEF-48).
Route::post('/email/verification-notification', ResendVerificationEmailController::class)
    ->middleware('throttle:6,1')
    ->name('verification.send');

Route::post('/login', [AuthTokenController::class, 'store'])->name('auth.login');

// Segundo paso del login cuando la verificación en dos pasos está activa (T-47).
Route::post('/login/two-factor', TwoFactorLoginController::class)
    ->middleware('throttle:10,1')
    ->name('auth.login.two-factor');

Route::post('/logout', [AuthTokenController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->name('auth.logout');

// Recuperación de contraseña por correo, con enlace de un solo uso (T-45).
Route::post('/forgot-password', [RecoverPasswordController::class, 'sendResetLink'])
    ->middleware('throttle:6,1')
    ->name('password.email');

Route::post('/reset-password', [RecoverPasswordController::class, 'reset'])
    ->middleware('throttle:6,1')
    ->name('password.update');

// Recuperación de contraseña por SMS: código al celular verificado, que se cambia por el token de
// /reset-password (T-45).
Route::post('/forgot-password/sms', [SmsPasswordRecoveryController::class, 'send'])
    ->middleware('throttle:6,1')
    ->name('password.sms');
Route::post('/forgot-password/sms/verify', [SmsPasswordRecoveryController::class, 'verify'])
    ->middleware('throttle:6,1')
    ->name('password.sms.verify');

// Rutas de usuario: requieren token y correo verificado (RF-01).
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('/user', fn (Request $request) => new UserResource($request->user()))->name('user.show');

    // Catálogo de universidades activas, para estudiantes y staff (T-58).
    Route::get('/universities', [UniversityController::class, 'index'])->name('universities.index');

    // Aviso de privacidad, normas de comunidad y eliminación de la cuenta (T-23, RF-04 y RF-16).
    Route::post('/legal/accept', [AccountController::class, 'acceptLegal'])->name('legal.accept');
    Route::delete('/user', [AccountController::class, 'destroy'])
        ->middleware('throttle:6,1')
        ->name('user.destroy');

    // Gestión de sesiones (T-46): para estudiantes y staff. Cada quien solo ve y cierra las suyas.
    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('/sessions', [SessionController::class, 'destroyOthers'])
        ->middleware('throttle:10,1')
        ->name('sessions.destroy-others');
    Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])
        ->whereNumber('session')
        ->middleware('throttle:30,1')
        ->name('sessions.destroy');

    // Celular para recuperar la contraseña por SMS (T-45): para estudiantes y staff.
    Route::get('/phone', [PhoneController::class, 'show'])->name('phone.show');
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('/phone', [PhoneController::class, 'store'])->name('phone.store');
        Route::post('/phone/verify', [PhoneController::class, 'verify'])->name('phone.verify');
        Route::delete('/phone', [PhoneController::class, 'destroy'])->name('phone.destroy');
    });

    // Verificación en dos pasos con app de autenticación (T-47): para estudiantes y staff.
    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('/two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::delete('/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
        Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
            ->name('two-factor.recovery-codes');
    });

    // Funciones sociales: solo estudiantes. El staff no tiene perfil y solo usa el panel (RF-22).
    Route::middleware('role:student')->group(function () {
        // Perfil, intereses y fotos (T-07, RF-03).
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::get('/interests', [ProfileInterestController::class, 'index']);
        Route::put('/profile/interests', [ProfileInterestController::class, 'update']);
        Route::post('/profile/photos', [ProfilePhotoController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::delete('/profile/photos/{photo}', [ProfilePhotoController::class, 'destroy'])
            ->whereNumber('photo');

        // Zonas y ubicación aproximada: nunca se recibe ni se guarda una coordenada (T-28, RF-18, RNF-11).
        Route::get('/zones', [ZoneController::class, 'index'])->name('zones.index');
        Route::get('/location', [UserLocationController::class, 'show'])->name('location.show');
        Route::put('/location/zone', [UserLocationController::class, 'updateZone'])->name('location.zone');
        Route::put('/location/nearby', [UserLocationController::class, 'enableNearby'])
            ->middleware('throttle:30,1')
            ->name('location.nearby.enable');
        Route::delete('/location/nearby', [UserLocationController::class, 'disableNearby'])->name('location.nearby.disable');

        // Descubrimiento, filtros y swipe (T-09, RF-05 y RF-06).
        Route::get('/discover', [DiscoveryController::class, 'index'])->middleware('profile.complete')->name('discover.index');
        Route::get('/discover/filters', [DiscoveryFilterController::class, 'show'])->name('discover.filters.show');
        Route::put('/discover/filters', [DiscoveryFilterController::class, 'update'])->name('discover.filters.update');
        // Vista "Cerca" (T-35, RF-19): quién está cerca, alrededor de su última celda y a qué distancia aproximada.
        Route::get('/discover/nearby', [NearbyController::class, 'index'])
            ->middleware(['profile.complete', 'throttle:30,1'])
            ->name('discover.nearby');
        Route::post('/swipes', [SwipeController::class, 'store'])->middleware('profile.complete')->name('swipes.store');

        // Matches (T-10, RF-07).
        Route::get('/matches', [MatchController::class, 'index'])->name('matches.index');
        // Info del match (T-22): perfil completo y grupos en común; desde ahí se bloquea o reporta.
        Route::get('/matches/{match}', [MatchController::class, 'show'])->whereNumber('match')->name('matches.show');
        Route::prefix('matches/{match}')
            ->whereNumber('match')
            ->name('matches.messages.')
            ->group(function () {
                Route::get('/messages', [MessageController::class, 'index'])->name('index');
                Route::post('/messages', [MessageController::class, 'store'])
                    ->middleware('throttle:30,1')
                    ->name('store');
                Route::patch('/messages/read', [MessageController::class, 'markRead'])->name('read');
                // El emisor elimina una ubicación que compartió (T-32).
                Route::delete('/messages/{message}', [MessageController::class, 'destroy'])
                    ->whereNumber('message')
                    ->middleware('throttle:30,1')
                    ->name('destroy');
            });

        // Videollamada 1 a 1 con LiveKit (T-19, RF-10).
        Route::prefix('matches/{match}/call')
            ->whereNumber('match')
            ->name('matches.call.')
            ->group(function () {
                Route::post('/', [VideoCallController::class, 'start'])->middleware('throttle:10,1')->name('start');
                Route::post('/token', [VideoCallController::class, 'token'])->middleware('throttle:20,1')->name('token');
                Route::delete('/', [VideoCallController::class, 'end'])->middleware('throttle:20,1')->name('end');
            });

        // Bloqueo y reporte de usuarios (T-21, RF-13 y RF-14).
        Route::get('/blocks', [BlockController::class, 'index'])->name('blocks.index');
        Route::post('/blocks', [BlockController::class, 'store'])->name('blocks.store');
        Route::delete('/blocks/{user}', [BlockController::class, 'destroy'])->whereNumber('user')->name('blocks.destroy');
        Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('reports.store');

        // Grupos: explorar, crear, unirse y actividades (T-17, RF-11 y RF-12).
        Route::prefix('groups')
            ->name('groups.')
            ->where(['group' => '[0-9]+', 'activity' => '[0-9]+'])
            ->scopeBindings()
            ->group(function () {
                Route::get('/', [GroupController::class, 'index'])->name('index');
                Route::get('/mine', [GroupController::class, 'mine'])->name('mine');
                Route::post('/', [GroupController::class, 'store'])->middleware('throttle:10,1')->name('store');
                Route::get('/{group}', [GroupController::class, 'show'])->name('show');
                Route::patch('/{group}', [GroupController::class, 'update'])->name('update');
                Route::delete('/{group}', [GroupController::class, 'destroy'])->name('destroy');
                Route::post('/{group}/image', [GroupImageController::class, 'store'])
                    ->middleware('throttle:10,1')
                    ->name('image.store');

                Route::get('/{group}/members', [GroupMembershipController::class, 'index'])->name('members.index');
                Route::post('/{group}/members', [GroupMembershipController::class, 'store'])->name('members.store');
                Route::delete('/{group}/members/me', [GroupMembershipController::class, 'destroy'])->name('members.destroy');

                Route::get('/{group}/activities', [GroupActivityController::class, 'index'])->name('activities.index');
                Route::post('/{group}/activities', [GroupActivityController::class, 'store'])->name('activities.store');
                Route::patch('/{group}/activities/{activity}', [GroupActivityController::class, 'update'])->name('activities.update');
                Route::delete('/{group}/activities/{activity}', [GroupActivityController::class, 'destroy'])->name('activities.destroy');
            });
    });
});

// Panel de administración (módulo de Administración): token, correo verificado y una cuenta de staff.
Route::middleware(['auth:sanctum', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    // Gestión de staff: solo administradores (T-41, RF-22).
    Route::middleware('role:admin')->group(function () {
        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
        Route::patch('/staff/{staff}', [StaffController::class, 'update'])
            ->whereNumber('staff')
            ->name('staff.update');
    });

    // Revisión de grupos y grupos oficiales: moderadores (su universidad) y administradores (T-42, RF-23).
    Route::middleware('role:moderator,admin')->group(function () {
        Route::get('/groups', [GroupReviewController::class, 'index'])->name('groups.index');
        Route::post('/groups', [OfficialGroupController::class, 'store'])->name('groups.store');
        Route::post('/groups/{group}/approve', [GroupReviewController::class, 'approve'])
            ->whereNumber('group')
            ->name('groups.approve');
        Route::post('/groups/{group}/reject', [GroupReviewController::class, 'reject'])
            ->whereNumber('group')
            ->name('groups.reject');

        // Reportes: los del reportado de su universidad para el moderador; todos para el administrador (T-37, RF-15).
        Route::get('/reports', [ReportReviewController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportReviewController::class, 'show'])
            ->whereNumber('report')
            ->name('reports.show');
        Route::patch('/reports/{report}', [ReportReviewController::class, 'update'])
            ->whereNumber('report')
            ->name('reports.update');

        // Consulta de usuarios y suspensión: el moderador, solo estudiantes de su universidad y con un reporte (T-43, RF-24).
        Route::prefix('users')->name('users.')->whereNumber('user')->group(function () {
            Route::get('/', [UserModerationController::class, 'index'])->name('index');
            Route::get('/{user}', [UserModerationController::class, 'show'])->name('show');
            Route::post('/{user}/suspend', [UserModerationController::class, 'suspend'])->name('suspend');
            Route::post('/{user}/reactivate', [UserModerationController::class, 'reactivate'])->name('reactivate');
            // Eliminación de la cuenta con todos sus datos (T-23, RF-16), con las mismas reglas que suspender.
            Route::delete('/{user}', [UserModerationController::class, 'destroy'])->name('destroy');
        });
    });
});
