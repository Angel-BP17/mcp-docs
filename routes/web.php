<?php

declare(strict_types=1);

use App\Http\Controllers\ArchivoContextoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CarpetaController;
use App\Http\Controllers\ChatAgentesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\McpTokenController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProyectoController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', static function () {
    return Inertia::render('Welcome');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('register.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])
        ->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    // Confirmación de correo electrónico
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed:relative', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/tokens', [McpTokenController::class, 'index'])->name('mcp-tokens.index');
    Route::get('/chat-agentes', [ChatAgentesController::class, 'index'])->name('chat-agentes.index');
    Route::post('/chat-agentes', [ChatAgentesController::class, 'store'])->name('chat-agentes.store');
    Route::post('/chat-agentes/{consulta}/respuestas', [ChatAgentesController::class, 'reply'])
        ->whereNumber('consulta')
        ->name('chat-agentes.reply');
    Route::patch('/chat-agentes/{consulta}/estado', [ChatAgentesController::class, 'toggleStatus'])
        ->whereNumber('consulta')
        ->name('chat-agentes.toggle-status');
    Route::post('/dashboard/tokens', [McpTokenController::class, 'store'])->name('mcp-tokens.store');
    Route::delete('/dashboard/tokens/{tokenId}', [McpTokenController::class, 'destroy'])
        ->whereNumber('tokenId')
        ->name('mcp-tokens.destroy');

    // CRUD de Proyectos SSOT
    Route::resource('proyectos', ProyectoController::class)
        ->parameters(['proyectos' => 'proyecto']);

    // CRUD de Archivos del Contexto (.md)
    Route::get('/archivos', [ArchivoContextoController::class, 'index'])->name('archivos.index');
    Route::get('/archivos/crear', [ArchivoContextoController::class, 'create'])->name('archivos.create');
    Route::post('/archivos', [ArchivoContextoController::class, 'store'])->name('archivos.store');

    Route::get('/proyectos/{proyecto}/archivos/{archivo}/editar', [ArchivoContextoController::class, 'edit'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->name('archivos.edit');

    Route::get('/proyectos/{proyecto}/archivos/{archivo}/historial/{commit}', [ArchivoContextoController::class, 'revision'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->where('commit', '[a-fA-F0-9]{4,40}')
        ->name('archivos.revision');

    Route::post('/proyectos/{proyecto}/archivos/{archivo}/restaurar/{commit}', [ArchivoContextoController::class, 'restore'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->where('commit', '[a-fA-F0-9]{4,40}')
        ->name('archivos.restore');

    Route::patch('/proyectos/{proyecto}/archivos/{archivo}/mover', [ArchivoContextoController::class, 'move'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->name('archivos.move');

    Route::post('/proyectos/{proyecto}/carpetas', [CarpetaController::class, 'store'])
        ->name('carpetas.store');

    Route::patch('/proyectos/{proyecto}/carpetas/{carpeta}', [CarpetaController::class, 'update'])
        ->where('carpeta', '[A-Za-z0-9_\/-]+')
        ->name('carpetas.update');

    Route::delete('/proyectos/{proyecto}/carpetas/{carpeta}', [CarpetaController::class, 'destroy'])
        ->where('carpeta', '[A-Za-z0-9_\/-]+')
        ->name('carpetas.destroy');

    Route::get('/proyectos/{proyecto}/archivos/{archivo}', [ArchivoContextoController::class, 'show'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->name('archivos.show');

    Route::put('/proyectos/{proyecto}/archivos/{archivo}', [ArchivoContextoController::class, 'update'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->name('archivos.update');

    Route::delete('/proyectos/{proyecto}/archivos/{archivo}', [ArchivoContextoController::class, 'destroy'])
        ->where('archivo', '[A-Za-z0-9._\/-]+')
        ->name('archivos.destroy');

    // CRUD de Usuarios (exclusivo para rol administrador)
    Route::middleware('role:administrador')->group(function (): void {
        Route::resource('usuarios', UserController::class)
            ->parameters(['usuarios' => 'usuario'])
            ->except(['show']);
    });
});
