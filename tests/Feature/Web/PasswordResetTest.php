<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\CacheTokenRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

it('usa CacheTokenRepository configurado en el broker de contraseñas', function () {
    expect(Password::broker()->getRepository())->toBeInstanceOf(CacheTokenRepository::class);
});

it('muestra la pantalla de recuperación de contraseña a invitados', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword'));
});

it('envía el enlace de recuperación por correo cuando el usuario existe', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'ana@ejemplo.com']);

    $response = $this->post(route('password.email'), [
        'email' => 'Ana@Ejemplo.com',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
    $this->assertDatabaseCount('password_reset_tokens', 0);
});

it('muestra la pantalla de restablecimiento con token y correo', function () {
    $this->get(route('password.reset', ['token' => 'token-prueba', 'email' => 'ana@ejemplo.com']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/ResetPassword')
            ->where('token', 'token-prueba')
            ->where('email', 'ana@ejemplo.com')
        );
});

it('restablece la contraseña con un token válido y lo invalida tras su uso', function () {
    Notification::fake();
    Event::fake([PasswordReset::class]);

    $user = User::factory()->create([
        'email' => 'ana@ejemplo.com',
        'password' => Hash::make('Antigua123!'),
    ]);

    $this->post(route('password.email'), ['email' => 'ana@ejemplo.com']);

    $capturedToken = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$capturedToken) {
        $capturedToken = $notification->token;

        return true;
    });

    expect($capturedToken)->not->toBeNull();

    $response = $this->post(route('password.update'), [
        'token' => $capturedToken,
        'email' => 'ana@ejemplo.com',
        'password' => 'NuevaClaveSegura123!',
        'password_confirmation' => 'NuevaClaveSegura123!',
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status');

    expect(Hash::check('NuevaClaveSegura123!', $user->fresh()->password))->toBeTrue();
    Event::assertDispatched(PasswordReset::class);

    // El mismo token no puede reutilizarse (un solo uso)
    $reuseResponse = $this->post(route('password.update'), [
        'token' => $capturedToken,
        'email' => 'ana@ejemplo.com',
        'password' => 'OtraClaveDistinta123!',
        'password_confirmation' => 'OtraClaveDistinta123!',
    ]);

    $reuseResponse->assertSessionHasErrors('email');
    expect(Hash::check('OtraClaveDistinta123!', $user->fresh()->password))->toBeFalse();
});

it('rechaza un token inválido al intentar restablecer la contraseña', function () {
    $user = User::factory()->create([
        'email' => 'ana@ejemplo.com',
        'password' => Hash::make('Antigua123!'),
    ]);

    $response = $this->from(route('password.reset', ['token' => 'token-invalido', 'email' => 'ana@ejemplo.com']))
        ->post(route('password.update'), [
            'token' => 'token-invalido',
            'email' => 'ana@ejemplo.com',
            'password' => 'NuevaClaveSegura123!',
            'password_confirmation' => 'NuevaClaveSegura123!',
        ]);

    $response->assertRedirect(route('password.reset', ['token' => 'token-invalido', 'email' => 'ana@ejemplo.com']));
    $response->assertSessionHasErrors('email');
    expect(Hash::check('Antigua123!', $user->fresh()->password))->toBeTrue();
});
