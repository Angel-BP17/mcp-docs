import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Lock, LogIn, Mail, ShieldCheck } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('login.store'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Iniciar Sesión" />

            <Card className="border-border/80 bg-card/95 shadow-lg backdrop-blur-sm">
                <CardHeader className="pb-4">
                    <CardTitle className="text-xl">Iniciar sesión</CardTitle>
                    <CardDescription>
                        Ingresa con tu cuenta para gestionar proyectos, documentos de contexto y tokens MCP.
                    </CardDescription>
                </CardHeader>

                <form onSubmit={handleSubmit}>
                    <CardContent className="flex flex-col gap-4">
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <div className="relative">
                                <Mail className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                <Input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    placeholder="admin@ssot.local"
                                    className="pl-9"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={Boolean(errors.email)}
                                    required
                                />
                            </div>
                            {errors.email && <p className="text-xs font-medium text-destructive">{errors.email}</p>}
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <Link
                                    href={route('password.request')}
                                    className="text-xs font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    ¿Olvidaste tu contraseña?
                                </Link>
                            </div>
                            <div className="relative">
                                <Lock className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                <Input
                                    id="password"
                                    type={showPassword ? 'text' : 'password'}
                                    autoComplete="current-password"
                                    placeholder="••••••••"
                                    className="pr-10 pl-9"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    aria-invalid={Boolean(errors.password)}
                                    required
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    aria-label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                                    className="absolute top-2 right-2.5 rounded p-0.5 text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring cursor-pointer"
                                >
                                    {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                </button>
                            </div>
                            {errors.password && (
                                <p className="text-xs font-medium text-destructive">{errors.password}</p>
                            )}
                        </div>

                        <label className="flex cursor-pointer items-center gap-2 text-sm text-muted-foreground select-none">
                            <input
                                type="checkbox"
                                className="size-4 rounded border-input accent-primary"
                                checked={data.remember}
                                onChange={(e) => setData('remember', e.target.checked)}
                            />
                            <span>Mantener sesión iniciada en este equipo</span>
                        </label>
                    </CardContent>

                    <CardFooter className="flex flex-col gap-3 pt-2">
                        <Button type="submit" className="w-full" disabled={processing}>
                            <LogIn className="size-4" />
                            {processing ? 'Verificando credenciales...' : 'Entrar al Panel SSOT'}
                        </Button>

                        <p className="text-center text-xs text-muted-foreground">
                            ¿No tienes cuenta?{' '}
                            <Link
                                href={route('register')}
                                className="font-medium text-primary underline-offset-4 hover:underline"
                            >
                                Crear cuenta
                            </Link>
                        </p>

                        <p className="flex items-center justify-center gap-1.5 text-center text-xs text-muted-foreground">
                            <ShieldCheck className="size-3.5 text-primary" />
                            <span>Acceso protegido por roles y tokens Sanctum SHA-256</span>
                        </p>
                    </CardFooter>
                </form>
            </Card>
        </GuestLayout>
    );
}
