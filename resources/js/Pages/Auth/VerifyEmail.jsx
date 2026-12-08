import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, LogOut, MailCheck, Send } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { route } from '@/lib/utils';

export default function VerifyEmail({ status }) {
    const { auth } = usePage().props;
    const { post, processing } = useForm({});

    const handleResend = (e) => {
        e.preventDefault();
        post(route('verification.send'));
    };

    const handleLogout = () => {
        router.post(route('logout'));
    };

    return (
        <GuestLayout title="Verificar correo">
            <Head title="Verificar correo" />

            <Card className="border-border/80 bg-card/90 shadow-2xl shadow-black/30 backdrop-blur">
                <CardHeader className="space-y-1.5 pb-4">
                    <div className="mb-2 flex size-10 items-center justify-center rounded-lg border border-primary/30 bg-primary/10 text-primary">
                        <MailCheck className="size-5" />
                    </div>
                    <CardTitle className="text-xl font-semibold tracking-tight">
                        Confirma tu correo electrónico
                    </CardTitle>
                    <CardDescription>
                        Hemos enviado un enlace de verificación a{' '}
                        <span className="font-medium text-foreground">
                            {auth?.user?.email ?? 'tu dirección de correo'}
                        </span>
                        . Haz clic en ese enlace para activar tu acceso al panel.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                    {status === 'verification-link-sent' && (
                        <Alert className="border-emerald-500/40 bg-emerald-500/10 text-emerald-200">
                            <CheckCircle2 className="size-4 text-emerald-400" />
                            <AlertTitle>Nuevo enlace enviado</AlertTitle>
                            <AlertDescription className="text-emerald-200/90">
                                Revisa tu bandeja de entrada o carpeta de spam para completar la verificación.
                            </AlertDescription>
                        </Alert>
                    )}

                    <p className="text-xs leading-relaxed text-muted-foreground">
                        Si no recibiste el mensaje en unos minutos, puedes solicitar un nuevo enlace de confirmación con el botón inferior.
                    </p>
                </CardContent>

                <CardFooter className="flex flex-col gap-3 pt-2">
                    <form onSubmit={handleResend} className="w-full">
                        <Button type="submit" className="w-full" disabled={processing}>
                            <Send className="size-4" />
                            {processing ? 'Reenviando enlace...' : 'Reenviar correo de confirmación'}
                        </Button>
                    </form>

                    <Button
                        type="button"
                        variant="ghost"
                        className="w-full text-muted-foreground hover:text-foreground"
                        onClick={handleLogout}
                    >
                        <LogOut className="size-4" />
                        Cerrar sesión
                    </Button>
                </CardFooter>
            </Card>
        </GuestLayout>
    );
}
