import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import StackTagInput from '@/components/StackTagInput';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

function slugify(value) {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^[-_]+|[-_]+$/g, '')
        .slice(0, 64);
}

function FieldError({ message }) {
    return message ? <p className="text-xs font-medium text-destructive">{message}</p> : null;
}

export default function ProyectoForm({
    proyecto = null,
    usuariosDisponibles = [],
    puedeGestionarMiembros = true,
}) {
    const isEdit = proyecto !== null;

    const { data, setData, post, put, processing, errors } = useForm({
        nombre: proyecto?.nombre ?? '',
        slug: proyecto?.slug ?? '',
        descripcion: proyecto?.descripcion ?? '',
        stack: proyecto?.stack ?? '',
        inicializar_plantillas: true,
        miembros_ids: proyecto?.miembros_ids ?? [],
    });

    const toggleMiembro = (userId) => {
        setData(
            'miembros_ids',
            data.miembros_ids.includes(userId)
                ? data.miembros_ids.filter((id) => id !== userId)
                : [...data.miembros_ids, userId],
        );
    };

    const [slugTouched, setSlugTouched] = React.useState(isEdit);

    const handleNombre = (value) => {
        setData((prev) => ({
            ...prev,
            nombre: value,
            slug: slugTouched ? prev.slug : slugify(value),
        }));
    };

    const breadcrumbs = isEdit
        ? [
              { label: 'Proyectos', href: route('proyectos.index') },
              { label: proyecto.nombre, href: route('proyectos.show', proyecto.slug) },
              { label: 'Editar' },
          ]
        : [{ label: 'Proyectos', href: route('proyectos.index') }, { label: 'Nuevo proyecto' }];

    const handleSubmit = (e) => {
        e.preventDefault();
        if (isEdit) {
            put(route('proyectos.update', proyecto.slug));
        } else {
            post(route('proyectos.store'));
        }
    };

    return (
        <AppLayout
            title={isEdit ? `Editar: ${proyecto.nombre}` : 'Nuevo Proyecto SSOT'}
            breadcrumbs={breadcrumbs}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={isEdit ? route('proyectos.show', proyecto.slug) : route('proyectos.index')}>
                        <ArrowLeft className="size-4" />
                        Volver
                    </Link>
                </Button>
            }
        >
            <Head title={isEdit ? `Editar ${proyecto.nombre}` : 'Nuevo Proyecto'} />

            <Card className="max-w-3xl">
                <CardHeader>
                    <CardTitle>Definición del proyecto</CardTitle>
                    <CardDescription>
                        El slug determina la URI base de los recursos MCP:{' '}
                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-primary">
                            ssot://{data.slug || 'slug'}/archivo.md
                        </code>
                    </CardDescription>
                </CardHeader>
                <form onSubmit={handleSubmit}>
                    <CardContent className="flex flex-col gap-5">
                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="nombre">Nombre del proyecto</Label>
                                <Input
                                    id="nombre"
                                    value={data.nombre}
                                    onChange={(e) => handleNombre(e.target.value)}
                                    placeholder="Plataforma de Pagos"
                                    required
                                />
                                <FieldError message={errors.nombre} />
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="slug">Identificador único (Slug)</Label>
                                <Input
                                    id="slug"
                                    className="font-mono"
                                    value={data.slug}
                                    onChange={(e) => {
                                        setSlugTouched(true);
                                        setData('slug', slugify(e.target.value));
                                    }}
                                    placeholder="plataforma-pagos"
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    {isEdit
                                        ? 'Cambiar este identificador actualiza las rutas web y la URI ssot:// del proyecto.'
                                        : 'Identificador corto para URLs y clientes IA (solo minúsculas, números y guiones).'}
                                </p>
                                <FieldError message={errors.slug} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="stack">Aplicaciones / Stack del ecosistema</Label>
                            <StackTagInput
                                id="stack"
                                value={data.stack}
                                onChange={(nextValue) => setData('stack', nextValue)}
                            />
                            <FieldError message={errors.stack} />
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="descripcion">Descripción funcional</Label>
                            <Textarea
                                id="descripcion"
                                value={data.descripcion}
                                onChange={(e) => setData('descripcion', e.target.value)}
                                placeholder="Propósito del ecosistema, dominios cubiertos y repositorios que consumen este contexto..."
                            />
                            <FieldError message={errors.descripcion} />
                        </div>

                        {puedeGestionarMiembros && usuariosDisponibles.length > 0 && (
                            <div className="flex flex-col gap-2">
                                <Label>Colaboradores autorizados (acceso web y MCP)</Label>
                                <div className="grid max-h-48 grid-cols-1 gap-2 overflow-y-auto rounded-lg border border-border bg-muted/25 p-3 sm:grid-cols-2">
                                    {usuariosDisponibles.map((u) => {
                                        const checked = data.miembros_ids.includes(u.id);
                                        return (
                                            <label
                                                key={u.id}
                                                className="flex cursor-pointer items-center gap-2.5 rounded-md border border-border/70 bg-card px-3 py-2 text-xs transition-colors hover:border-primary/40 select-none"
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-primary"
                                                    checked={checked}
                                                    onChange={() => toggleMiembro(u.id)}
                                                />
                                                <span className="min-w-0">
                                                    <span className="block truncate font-medium text-foreground">
                                                        {u.name}
                                                    </span>
                                                    <span className="block truncate text-muted-foreground">
                                                        {u.email}
                                                    </span>
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                                <FieldError message={errors.miembros_ids} />
                            </div>
                        )}

                        {!isEdit && (
                            <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-border bg-muted/40 p-3.5 select-none">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 size-4 accent-primary"
                                    checked={data.inicializar_plantillas}
                                    onChange={(e) => setData('inicializar_plantillas', e.target.checked)}
                                />
                                <span className="flex flex-col gap-0.5">
                                    <span className="text-sm font-medium text-foreground">
                                        Inicializar los 4 documentos fundacionales SSOT
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        Genera automáticamente arquitectura.md, api-contratos.md, modelos-datos.md y
                                        reglas-negocio.md listos para editar.
                                    </span>
                                </span>
                            </label>
                        )}
                    </CardContent>
                    <CardFooter className="justify-end gap-2 border-t border-border pt-4">
                        <Button type="submit" disabled={processing}>
                            <Save className="size-4" />
                            {processing ? 'Guardando...' : isEdit ? 'Guardar cambios' : 'Crear proyecto'}
                        </Button>
                    </CardFooter>
                </form>
            </Card>
        </AppLayout>
    );
}
