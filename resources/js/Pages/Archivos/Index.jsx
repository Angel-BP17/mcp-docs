import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Copy, Eye, FilePlus2, FileText, FolderInput, Pencil, Search, Trash2, X } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { MoveFileDialog } from '@/components/FolderActionDialogs';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const ALL = '__todos__';

function highlightQuery(text = '', query = '') {
    const cleanQuery = String(query || '').trim();
    if (!cleanQuery) {
        return text;
    }

    const escaped = cleanQuery.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const parts = String(text).split(new RegExp(`(${escaped})`, 'gi'));

    return parts.map((part, idx) =>
        part.toLowerCase() === cleanQuery.toLowerCase() ? (
            <mark key={idx} className="rounded bg-warning/25 px-1 font-medium text-foreground">
                {part}
            </mark>
        ) : (
            <React.Fragment key={idx}>{part}</React.Fragment>
        ),
    );
}

export default function ArchivosIndex({
    archivos = [],
    proyectos = [],
    carpetasDisponibles = [],
    carpetasPorProyecto = {},
    coincidencias = null,
    filters = {},
}) {
    const [proyecto, setProyecto] = useState(filters.proyecto || ALL);
    const [carpeta, setCarpeta] = useState(filters.carpeta || ALL);
    const [consulta, setConsulta] = useState(filters.consulta || '');
    const [copiedUri, setCopiedUri] = useState(null);
    const [fileToMove, setFileToMove] = useState(null);

    const hasActiveFilters = proyecto !== ALL || carpeta !== ALL || Boolean(filters.consulta);

    const applyFilters = (nextProyecto = proyecto, nextCarpeta = carpeta, nextConsulta = consulta) => {
        router.get(
            route('archivos.index'),
            {
                proyecto: nextProyecto === ALL ? undefined : nextProyecto,
                carpeta: nextProyecto === ALL || nextCarpeta === ALL ? undefined : nextCarpeta,
                consulta: nextConsulta || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const resetFilters = () => {
        setProyecto(ALL);
        setCarpeta(ALL);
        setConsulta('');
        router.get(route('archivos.index'), {}, { preserveState: true, replace: true });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        applyFilters();
    };

    const copyUri = async (uri) => {
        await navigator.clipboard.writeText(uri);
        setCopiedUri(uri);
        setTimeout(() => setCopiedUri(null), 1800);
    };

    return (
        <AppLayout
            title="Archivos del Contexto"
            subtitle="Documentos Markdown consumidos en tiempo real por agentes IA a través del servidor MCP"
            actions={
                <Button asChild size="sm">
                    <Link href={route('archivos.create', proyecto !== ALL ? { proyecto } : {})}>
                        <FilePlus2 className="size-4" />
                        <span className="hidden sm:inline">Nuevo archivo</span>
                    </Link>
                </Button>
            }
        >
            <Head title="Archivos del Contexto" />

            <form onSubmit={handleSubmit} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div className="sm:w-64">
                    <Select
                        value={proyecto}
                        onValueChange={(value) => {
                            setProyecto(value);
                            setCarpeta(ALL);
                            applyFilters(value, ALL, consulta);
                        }}
                    >
                        <SelectTrigger aria-label="Filtrar por proyecto">
                            <SelectValue placeholder="Todos los proyectos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Todos los proyectos</SelectItem>
                            {proyectos.map((p) => (
                                <SelectItem key={p.id} value={p.slug}>
                                    {p.nombre}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {proyecto !== ALL && carpetasDisponibles.length > 0 && (
                    <div className="sm:w-56">
                        <Select
                            value={carpeta}
                            onValueChange={(value) => {
                                setCarpeta(value);
                                applyFilters(proyecto, value, consulta);
                            }}
                        >
                            <SelectTrigger aria-label="Filtrar por carpeta">
                                <SelectValue placeholder="Todas las carpetas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todas las carpetas</SelectItem>
                                <SelectItem value="__root__">Raíz del proyecto</SelectItem>
                                {carpetasDisponibles.map((folder) => (
                                    <SelectItem key={folder} value={folder}>
                                        {folder}/
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

                <div className="relative grow sm:max-w-md">
                    <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                    <Input
                        aria-label="Buscar contenido en archivos Markdown"
                        className="pl-9"
                        placeholder="Buscar endpoints, entidades o texto dentro de los .md..."
                        value={consulta}
                        onChange={(e) => setConsulta(e.target.value)}
                    />
                </div>

                <div className="flex items-center gap-2">
                    <Button type="submit" variant="outline">
                        Buscar
                    </Button>
                    {hasActiveFilters && (
                        <Button type="button" variant="ghost" size="sm" onClick={resetFilters}>
                            <X className="size-4" />
                            Limpiar
                        </Button>
                    )}
                </div>
            </form>

            {coincidencias !== null && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle>Coincidencias en contenido</CardTitle>
                        <CardDescription>
                            {coincidencias.length} línea(s) encontrada(s) para “{filters.consulta}”.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-2">
                        {coincidencias.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No se encontraron coincidencias en los documentos analizados.
                            </p>
                        )}
                        {coincidencias.map((match, idx) => (
                            <Link
                                key={`${match.ruta_relativa}-${match.linea}-${idx}`}
                                href={route('archivos.show', { proyecto: match.proyecto, archivo: match.archivo })}
                                className="flex flex-col gap-1 rounded-lg border border-border bg-muted/25 p-3 transition-colors hover:border-primary/50 hover:bg-accent/40"
                            >
                                <span className="flex items-center gap-2 text-xs text-muted-foreground">
                                    <span className="font-mono font-medium text-primary">{match.ruta_relativa}</span>
                                    <Badge variant="outline">Línea {match.linea}</Badge>
                                </span>
                                <span className="font-mono text-xs text-foreground">
                                    {highlightQuery(match.texto_linea, filters.consulta)}
                                </span>
                            </Link>
                        ))}
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardContent className="p-0">
                    {archivos.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 py-14 text-center">
                            <FileText className="size-8 text-muted-foreground" />
                            <p className="text-sm text-muted-foreground">No hay archivos Markdown para mostrar.</p>
                            {hasActiveFilters && (
                                <Button type="button" variant="outline" size="sm" onClick={resetFilters}>
                                    Mostrar todos los archivos
                                </Button>
                            )}
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Archivo / URI MCP</TableHead>
                                    <TableHead>Proyecto</TableHead>
                                    <TableHead>Tamaño</TableHead>
                                    <TableHead className="hidden lg:table-cell">Modificado</TableHead>
                                    <TableHead className="text-right">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {archivos.map((doc) => {
                                    const params = { proyecto: doc.proyecto_slug, archivo: doc.archivo };
                                    return (
                                        <TableRow key={doc.ruta_relativa}>
                                            <TableCell>
                                                <div className="flex flex-col items-start gap-0.5">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        {String(doc.archivo).includes('/') && (
                                                            <Badge variant="secondary" className="font-mono text-[11px]">
                                                                {String(doc.archivo).slice(0, String(doc.archivo).lastIndexOf('/') + 1)}
                                                            </Badge>
                                                        )}
                                                        <Link
                                                            href={route('archivos.show', params)}
                                                            className="font-medium text-foreground transition-colors hover:text-primary"
                                                        >
                                                            {String(doc.archivo).includes('/')
                                                                ? String(doc.archivo).slice(String(doc.archivo).lastIndexOf('/') + 1)
                                                                : doc.archivo}
                                                        </Link>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => copyUri(doc.uri_recurso)}
                                                        title="Copiar URI del recurso"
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
                                                <Link
                                                    href={route('proyectos.show', doc.proyecto_slug)}
                                                    className="text-sm text-muted-foreground transition-colors hover:text-primary"
                                                >
                                                    {doc.proyecto_nombre}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">{doc.tamano_legible}</Badge>
                                            </TableCell>
                                            <TableCell className="hidden text-xs text-muted-foreground lg:table-cell">
                                                {new Date(doc.ultima_modificacion).toLocaleString()}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        asChild
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Ver ${doc.archivo}`}
                                                        title="Ver"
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
                                                        title="Editar"
                                                    >
                                                        <Link href={route('archivos.edit', params)}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    {doc.puede_editar && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Mover ${doc.archivo}`}
                                                            title="Mover a otra carpeta"
                                                            onClick={() =>
                                                                setFileToMove({
                                                                    proyectoSlug: doc.proyecto_slug,
                                                                    archivo: doc.archivo,
                                                                })
                                                            }
                                                        >
                                                            <FolderInput className="size-4" />
                                                        </Button>
                                                    )}
                                                    <ConfirmDeleteDialog
                                                        title="¿Eliminar archivo?"
                                                        description={`Se eliminará "${doc.archivo}" del proyecto "${doc.proyecto_nombre}".`}
                                                        onConfirm={() =>
                                                            router.delete(route('archivos.destroy', params))
                                                        }
                                                        trigger={
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={`Eliminar ${doc.archivo}`}
                                                                title="Eliminar"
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

            <MoveFileDialog
                open={Boolean(fileToMove)}
                onOpenChange={(open) => {
                    if (!open) {
                        setFileToMove(null);
                    }
                }}
                proyectoSlug={fileToMove?.proyectoSlug ?? ''}
                archivo={fileToMove?.archivo ?? ''}
                carpetas={fileToMove ? carpetasPorProyecto[fileToMove.proyectoSlug] ?? [] : []}
            />
        </AppLayout>
    );
}
