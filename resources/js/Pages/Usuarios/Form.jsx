import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

function FieldError({ message }) {
    return message ? <p className="text-xs font-medium text-destructive">{message}</p> : null;
}

export default function UsuarioForm({ usuario = null, rolesDisponibles = [] }) {
    const isEdit = usuario !== null;

    const { data, setData, post, put, processing, errors } = useForm({
        name: usuario?.name ?? '',
        email: usuario?.email ?? '',
        password: '',
        password_confirmation: '',
        role: usuario?.role ?? 'usuario',
    });

    const breadcrumbs = [
        { label: 'Usuarios y Roles', href: route('usuarios.index') },
        { label: isEdit ? usuario.name : 'Nuevo usuario' },
    ];

    const handleSubmit = (e) => {
        e.preventDefault();
        if (isEdit) {
            put(route('usuarios.update', usuario.id));
        } else {
            post(route('usuarios.store'));
        }
    };

    return (
        <AppLayout
            title={isEdit ? `Editar: ${usuario.name}` : 'Nuevo usuario'}
            breadcrumbs={breadcrumbs}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={route('usuarios.index')}>
                        <ArrowLeft className="size-4" />
                        Volver
                    </Link>
                </Button>
            }
        >
            <Head title={isEdit ? 'Editar usuario' : 'Nuevo usuario'} />

            <Card className="max-w-2xl">
                <CardHeader>
                    <CardTitle>Credenciales y Rol</CardTitle>
                    <CardDescription>
                        {isEdit
                            ? 'Deja los campos de contraseña en blanco para mantener la contraseña actual.'
                            : 'El usuario podrá iniciar sesión en el panel web y emitir sus propios tokens MCP.'}
                    </CardDescription>
                </CardHeader>
                <form onSubmit={handleSubmit}>
                    <CardContent className="flex flex-col gap-5">
                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="name">Nombre completo</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Ana Martínez"
                                    required
                                />
                                <FieldError message={errors.name} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="email">Correo electrónico</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="ana@empresa.dev"
                                    required
                                />
                                <FieldError message={errors.email} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label>Rol en el sistema</Label>
                            <Select value={data.role} onValueChange={(value) => setData('role', value)}>
                                <SelectTrigger aria-label="Rol del usuario" className="md:w-64">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {rolesDisponibles.map((rol) => (
                                        <SelectItem key={rol.value} value={rol.value}>
                                            {rol.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <FieldError message={errors.role} />
                        </div>

                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="password">Contraseña {isEdit ? '(opcional)' : ''}</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    required={!isEdit}
                                />
                                <FieldError message={errors.password} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="password_confirmation">Confirmar contraseña</Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    required={!isEdit}
                                />
                            </div>
                        </div>
                    </CardContent>
                    <CardFooter className="justify-end border-t border-border pt-4">
                        <Button type="submit" disabled={processing}>
                            <Save className="size-4" />
                            {processing ? 'Guardando...' : isEdit ? 'Guardar cambios' : 'Crear usuario'}
                        </Button>
                    </CardFooter>
                </form>
            </Card>
        </AppLayout>
    );
}
