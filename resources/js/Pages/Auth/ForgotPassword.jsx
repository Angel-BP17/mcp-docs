import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, KeyRound, Mail, Send } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { route } from '@/lib/utils';

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('password.email'));
    };

    return (
        <GuestLayout title="Recuperar contraseña">
            <Head title="Recuperar contraseña" />

            <Card className="border-border/80 bg-card/90 shadow-2xl shadow-black/30 backdrop-blur">
                <CardHeader className="space-y-1.5 pb-4">
                    <div className="mb-2 flex size-10 items-center justify-center rounded-lg border border-primary/30 bg-primary/10 text-primary">
                        <KeyRound className="size-5" />
                    </div>
                    <CardTitle className="text-xl font-semibold tracking-tight">
                        ¿Olvidaste tu contraseña?
                    </CardTitle>
                    <CardDescription>
                        Ingresa tu correo electrónico y te enviaremos un enlace temporal para definir una nueva contraseña.
                    </CardDescription>
                </CardHeader>

                <form onSubmit={handleSubmit}>
                    <CardContent className="space-y-4">
                        {status && (
                            <Alert className="border-emerald-500/40 bg-emerald-500/10 text-emerald-200">
                                <CheckCircle2 className="size-4 text-emerald-400" />
                                <AlertDescription className="text-emerald-200/90">
                                    {status}
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <div className="relative">
                                <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    autoFocus
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="ana@ejemplo.com"
                                    className="pl-9"
                                    aria-invalid={Boolean(errors.email)}
                                    required
                                />
                            </div>
                            {errors.email && (
                                <p className="text-xs font-medium text-destructive">{errors.email}</p>
                            )}
                        </div>
                    </CardContent>

                    <CardFooter className="flex flex-col gap-3 pt-2">
                        <Button type="submit" className="w-full" disabled={processing}>
                            <Send className="size-4" />
                            {processing ? 'Enviando enlace...' : 'Enviar enlace de recuperación'}
                        </Button>

                        <Link
                            href={route('login')}
                            className="inline-flex items-center justify-center gap-1.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                        >
                            <ArrowLeft className="size-3.5" />
                            Volver a iniciar sesión
                        </Link>
                    </CardFooter>
                </form>
            </Card>
        </GuestLayout>
    );
}
