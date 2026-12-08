import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, Eye, FilePlus2, FileText, Pencil, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

function parseStackChips(stack = '') {
    return String(stack || '')
        .split(/[,;|]+/)
        .map((s) => s.trim())
        .filter(Boolean);
}

export default function ProyectoShow({ proyecto, documentos = [] }) {
    const [copiedUri, setCopiedUri] = useState(null);
    const chips = parseStackChips(proyecto.stack);

    const copyText = async (text) => {
        await navigator.clipboard.writeText(text);
        setCopiedUri(text);
        setTimeout(() => setCopiedUri(null), 1800);
    };

    return (
        <AppLayout
            title={proyecto.nombre}
            breadcrumbs={[{ label: 'Proyectos', href: route('proyectos.index') }, { label: proyecto.nombre }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('proyectos.index')}>
                            <ArrowLeft className="size-4" />
                            <span className="hidden sm:inline">Proyectos</span>
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('proyectos.edit', proyecto.slug)}>
                            <Pencil className="size-4" />
                            <span className="hidden sm:inline">Editar</span>
                        </Link>
                    </Button>
                    <Button asChild size="sm">
                        <Link href={route('archivos.create', { proyecto: proyecto.slug })}>
                            <FilePlus2 className="size-4" />
                            <span className="hidden sm:inline">Nuevo archivo</span>
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title={proyecto.nombre} />

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <Card className="lg:col-span-4">
                    <CardHeader>
                        <CardTitle>Ficha del Proyecto</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4 text-sm">
                        <div className="flex flex-col gap-1">
                            <span className="text-xs font-medium text-muted-foreground">URI Base MCP</span>
                            <button
                                type="button"
                                onClick={() => copyText(`ssot://${proyecto.slug}`)}
                                className="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-md border border-primary/30 bg-primary/8 px-2.5 py-1 font-mono text-xs font-medium text-primary hover:bg-primary/15"
                            >
                                <span>ssot://{proyecto.slug}</span>
                                {copiedUri === `ssot://${proyecto.slug}` ? (
                                    <Check className="size-3.5 text-success" />
                                ) : (
                                    <Copy className="size-3.5" />
                                )}
                            </button>
                        </div>

                        <div className="flex flex-col gap-1">
                            <span className="text-xs font-medium text-muted-foreground">Descripción</span>
                            <p className="leading-relaxed text-foreground">
                                {proyecto.descripcion || 'Sin descripción registrada.'}
                            </p>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <span className="text-xs font-medium text-muted-foreground">Aplicaciones / Stack</span>
                            {chips.length === 0 ? (
                                <span className="text-xs text-muted-foreground">—</span>
                            ) : (
                                <div className="flex flex-wrap gap-1.5">
                                    {chips.map((chip) => (
                                        <Badge key={chip} variant="secondary">
                                            {chip}
                                        </Badge>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="flex flex-col gap-1">
                            <span className="text-xs font-medium text-muted-foreground">Identificador (Slug)</span>
                            <code className="w-fit rounded bg-muted px-2 py-1 font-mono text-xs text-foreground">
                                {proyecto.slug}
                            </code>
                        </div>

                        <div className="flex flex-col gap-1">
                            <span className="text-xs font-medium text-muted-foreground">Creado por</span>
                            <p className="text-foreground">{proyecto.creador || 'Sistema'}</p>
                        </div>

                        {proyecto.miembros && proyecto.miembros.length > 0 && (
                            <div className="flex flex-col gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">
                                    Miembros con acceso ({proyecto.miembros.length})
                                </span>
                                <div className="flex flex-wrap gap-1.5">
                                    {proyecto.miembros.map((m) => (
                                        <Badge key={m.id} variant="outline" title={m.email}>
                                            {m.name}
                                        </Badge>
                                    ))}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-8">
                    <CardHeader>
                        <CardTitle>Archivos del Contexto</CardTitle>
                        <CardDescription>
                            {documentos.length} documento(s) Markdown disponibles para clientes IA en este proyecto.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {documentos.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border py-12 text-center">
                                <FileText className="size-8 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">
                                    Este proyecto aún no tiene archivos Markdown.
                                </p>
                                <Button asChild size="sm">
                                    <Link href={route('archivos.create', { proyecto: proyecto.slug })}>
                                        Crear primer archivo
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Archivo / URI</TableHead>
                                        <TableHead>Tamaño</TableHead>
                                        <TableHead className="hidden md:table-cell">Modificado</TableHead>
                                        <TableHead className="text-right">Acciones</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {documentos.map((doc) => {
                                        const params = { proyecto: proyecto.slug, archivo: doc.archivo };
                                        return (
                                            <TableRow key={doc.archivo}>
                                                <TableCell>
                                                    <div className="flex flex-col items-start gap-0.5">
                                                        <Link
                                                            href={route('archivos.show', params)}
                                                            className="font-medium text-foreground transition-colors hover:text-primary"
                                                        >
                                                            {doc.archivo}
                                                        </Link>
                                                        <button
                                                            type="button"
                                                            onClick={() => copyText(doc.uri_recurso)}
                                                            className="inline-flex cursor-pointer items-center gap-1 font-mono text-xs text-muted-foreground hover:text-primary"
                                                        >
                                                            <span>{doc.uri_recurso}</span>
                                                            {copiedUri === doc.uri_recurso ? (
                                                                <Check className="size-3 text-success" />
                                                            ) : (
                                                                <Copy className="size-3 opacity-60" />
                                                            )}
                                                        </button>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">{doc.tamano_legible}</Badge>
                                                </TableCell>
                                                <TableCell className="hidden text-xs text-muted-foreground md:table-cell">
                                                    {new Date(doc.ultima_modificacion).toLocaleString()}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Ver ${doc.archivo}`}
                                                            title="Ver documento"
                                                        >
                                                            <Link href={route('archivos.show', params)}>
                                                                <Eye className="size-4" />
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Editar ${doc.archivo}`}
                                                            title="Editar documento"
                                                        >
                                                            <Link href={route('archivos.edit', params)}>
                                                                <Pencil className="size-4" />
                                                            </Link>
                                                        </Button>
                                                        <ConfirmDeleteDialog
                                                            title="¿Eliminar archivo?"
                                                            description={`Se eliminará "${doc.archivo}" y se registrará el cambio en Git.`}
                                                            onConfirm={() =>
                                                                router.delete(route('archivos.destroy', params))
                                                            }
                                                            trigger={
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label={`Eliminar ${doc.archivo}`}
                                                                    title="Eliminar documento"
                                                                >
                                                                    <Trash2 className="size-4 text-destructive" />
                                                                </Button>
                                                            }
                                                        />
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
