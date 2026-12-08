import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Copy, Eye, FolderKanban, FolderPlus, Pencil, Search, Trash2, X } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

function parseStackChips(stack = '') {
    return String(stack || '')
        .split(/[,;|]+/)
        .map((s) => s.trim())
        .filter(Boolean);
}

export default function ProyectosIndex({ proyectos = [], filters = {} }) {
    const [buscar, setBuscar] = useState(filters.buscar || '');
    const [copiedSlug, setCopiedSlug] = useState(null);

    const handleSearch = (e) => {
        e.preventDefault();
        router.get(route('proyectos.index'), { buscar: buscar || undefined }, { preserveState: true, replace: true });
    };

    const clearSearch = () => {
        setBuscar('');
        router.get(route('proyectos.index'), {}, { preserveState: true, replace: true });
    };

    const copyUri = async (slug) => {
        await navigator.clipboard.writeText(`ssot://${slug}`);
        setCopiedSlug(slug);
        setTimeout(() => setCopiedSlug(null), 1800);
    };

    return (
        <AppLayout
            title="Proyectos SSOT"
            subtitle="Organiza y versiona la documentación de contexto por proyecto"
            actions={
                <Button asChild size="sm">
                    <Link href={route('proyectos.create')}>
                        <FolderPlus className="size-4" />
                        <span className="hidden sm:inline">Nuevo Proyecto</span>
                    </Link>
                </Button>
            }
        >
            <Head title="Proyectos" />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <form onSubmit={handleSearch} className="flex w-full max-w-md items-center gap-2">
                    <div className="relative grow">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <Input
                            aria-label="Buscar proyectos"
                            className="pr-8 pl-9"
                            placeholder="Buscar por nombre, slug o stack..."
                            value={buscar}
                            onChange={(e) => setBuscar(e.target.value)}
                        />
                        {buscar && (
                            <button
                                type="button"
                                onClick={clearSearch}
                                aria-label="Limpiar búsqueda"
                                className="absolute top-2.5 right-2.5 text-muted-foreground hover:text-foreground cursor-pointer"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                    </div>
                    <Button type="submit" variant="outline">
                        Buscar
                    </Button>
                </form>

                <span className="text-xs text-muted-foreground">{proyectos.length} proyecto(s)</span>
            </div>

            <Card>
                <CardContent className="p-0">
                    {proyectos.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 py-14 text-center">
                            <FolderKanban className="size-8 text-muted-foreground" />
                            <div className="flex flex-col gap-1">
                                <p className="text-sm font-medium text-foreground">No se encontraron proyectos</p>
                                <p className="text-xs text-muted-foreground">
                                    {filters.buscar
                                        ? `Sin resultados para "${filters.buscar}".`
                                        : 'Registra tu primer proyecto multi-aplicación en el repositorio SSOT.'}
                                </p>
                            </div>
                            {filters.buscar ? (
                                <Button type="button" variant="outline" size="sm" onClick={clearSearch}>
                                    Limpiar filtro
                                </Button>
                            ) : (
                                <Button asChild size="sm">
                                    <Link href={route('proyectos.create')}>Crear proyecto</Link>
                                </Button>
                            )}
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Proyecto / URI MCP</TableHead>
                                    <TableHead className="hidden md:table-cell">Stack</TableHead>
                                    <TableHead>Archivos</TableHead>
                                    <TableHead className="hidden lg:table-cell">Creador</TableHead>
                                    <TableHead className="text-right">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {proyectos.map((proyecto) => {
                                    const chips = parseStackChips(proyecto.stack);
                                    return (
                                        <TableRow key={proyecto.id}>
                                            <TableCell>
                                                <div className="flex flex-col items-start gap-1">
                                                    <Link
                                                        href={route('proyectos.show', proyecto.slug)}
                                                        className="font-semibold text-foreground transition-colors hover:text-primary"
                                                    >
                                                        {proyecto.nombre}
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() => copyUri(proyecto.slug)}
                                                        title="Copiar URI del proyecto"
                                                        className="inline-flex cursor-pointer items-center gap-1 font-mono text-xs text-muted-foreground transition-colors hover:text-primary"
                                                    >
                                                        <span>ssot://{proyecto.slug}</span>
                                                        {copiedSlug === proyecto.slug ? (
                                                            <Check className="size-3 text-success" />
                                                        ) : (
                                                            <Copy className="size-3 opacity-60" />
                                                        )}
                                                    </button>
                                                </div>
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                {chips.length === 0 ? (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                ) : (
                                                    <div className="flex max-w-xs flex-wrap gap-1">
                                                        {chips.slice(0, 3).map((chip) => (
                                                            <Badge key={chip} variant="outline" className="font-normal">
                                                                {chip}
                                                            </Badge>
                                                        ))}
                                                        {chips.length > 3 && (
                                                            <Badge variant="secondary">+{chips.length - 3}</Badge>
                                                        )}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={proyecto.total_documentos > 0 ? 'secondary' : 'outline'}>
                                                    {proyecto.total_documentos} .md
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="hidden text-muted-foreground lg:table-cell">
                                                {proyecto.creador || 'Sistema'}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        asChild
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Ver proyecto ${proyecto.nombre}`}
                                                        title="Ver proyecto"
                                                    >
                                                        <Link href={route('proyectos.show', proyecto.slug)}>
                                                            <Eye className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        asChild
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Editar proyecto ${proyecto.nombre}`}
                                                        title="Editar proyecto"
                                                    >
                                                        <Link href={route('proyectos.edit', proyecto.slug)}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    <ConfirmDeleteDialog
                                                        title="¿Eliminar proyecto SSOT?"
                                                        description={`Se eliminará "${proyecto.nombre}" junto con todos sus archivos Markdown (${proyecto.total_documentos}). El cambio quedará registrado en Git.`}
                                                        onConfirm={() =>
                                                            router.delete(route('proyectos.destroy', proyecto.slug))
                                                        }
                                                        trigger={
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={`Eliminar proyecto ${proyecto.nombre}`}
                                                                title="Eliminar proyecto"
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
        </AppLayout>
    );
}
