<?php

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::findOrCreate(RolUsuario::Usuario->value, 'web');
});

it('muestra la pantalla de registro a invitados', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Register'));
});

it('registra un usuario, asigna el rol usuario, envía el correo de verificación y redirige al aviso', function () {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name' => 'Ana García',
        'email' => 'Ana@Ejemplo.com',
        'password' => 'ContrasenaSegura123!',
        'password_confirmation' => 'ContrasenaSegura123!',
    ]);

    $response->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'ana@ejemplo.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole(RolUsuario::Usuario->value))->toBeTrue();
    expect($user->hasVerifiedEmail())->toBeFalse();

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('bloquea rutas protegidas para usuarios sin correo verificado', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($user)
        ->get(route('proyectos.index'))
        ->assertRedirect(route('verification.notice'));
});

it('permite verificar el correo mediante un enlace firmado válido incluso detrás de un proxy HTTP/HTTPS', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();

    URL::forceScheme('https');

    $notification = new VerifyEmail;
    $mailMessage = $notification->toMail($user);
    $httpsSignedUrl = $mailMessage->actionUrl;

    URL::forceScheme(null);

    expect($httpsSignedUrl)->toStartWith('https://');

    // Simula que el proxy inverso entrega la petición internamente por http://
    $internalHttpUrl = preg_replace('/^https:\/\//', 'http://', $httpsSignedUrl);

    $response = $this->actingAs($user)->get($internalHttpUrl);

    $response->assertRedirect(route('dashboard'));
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});

it('rechaza un enlace de verificación con hash inválido o sin firma válida', function () {
    $user = User::factory()->unverified()->create();

    $invalidUrl = url(URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('otro@ejemplo.com')],
        absolute: false,
    ));

    $this->actingAs($user)->get($invalidUrl)->assertForbidden();

    $tamperedSignatureUrl = route('verification.verify', [
        'id' => $user->id,
        'hash' => sha1($user->email),
        'expires' => now()->addMinutes(60)->timestamp,
        'signature' => 'firma-alterada',
    ]);

    $this->actingAs($user)->get($tamperedSignatureUrl)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('reenvía el correo de verificación cuando el usuario lo solicita', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)
        ->from(route('verification.notice'))
        ->post(route('verification.send'));

    $response->assertRedirect(route('verification.notice'));
    $response->assertSessionHas('status', 'verification-link-sent');
    Notification::assertSentTo($user, VerifyEmail::class);
});
