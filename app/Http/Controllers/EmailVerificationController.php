<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationController extends Controller
{
    /**
     * Muestra la vista de aviso solicitando la confirmación del correo electrónico.
     */
    public function notice(Request $request): RedirectResponse|Response
    {
        $user = $request->user();

        if ($user !== null && $user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        return Inertia::render('Auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Valida la firma del enlace recibido por correo y marca la cuenta como verificada.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()
            ->intended(route('dashboard'))
            ->with('success', '¡Tu correo electrónico ha sido confirmado correctamente!');
    }

    /**
     * Reenvía el enlace de confirmación al correo del usuario autenticado.
     */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
