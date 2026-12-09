import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardCopy, Copy, FolderInput, GitCommitHorizontal, History, ListTree, Pencil, RotateCcw, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { MoveFileDialog } from '@/components/FolderActionDialogs';
import MarkdownPreview, { extractHeadings } from '@/components/MarkdownPreview';
import { cn, route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

function formatBytes(bytes) {
    if (!bytes || bytes < 1024) {
        return `${bytes || 0} B`;
    }
    return `${(bytes / 1024).toFixed(1)} KB`;
}

export default function ArchivoShow({
    proyecto,
    documento,
    carpetas = [],
    historial = [],
    git_enabled = false,
}) {
    const [copiedUri, setCopiedUri] = useState(false);
    const [copiedRaw, setCopiedRaw] = useState(false);
    const [moveDialogOpen, setMoveDialogOpen] = useState(false);
    const [selectedRevision, setSelectedRevision] = useState(null);
    const [loadingRevision, setLoadingRevision] = useState(false);
    const [revisionError, setRevisionError] = useState(null);

    const loadRevision = async (commitHash) => {
        setLoadingRevision(true);
        setRevisionError(null);

        try {
            const response = await fetch(
                route('archivos.revision', { ...params, commit: commitHash }),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error('No se pudo cargar el detalle de esta revisión.');
            }

            const data = await response.json();
            setSelectedRevision(data);
        } catch (err) {
            setRevisionError(err.message);
        } finally {
            setLoadingRevision(false);
        }
    };

    const params = { proyecto: proyecto.slug, archivo: documento.archivo };
    const headings = useMemo(() => extractHeadings(documento.contenido), [documento.contenido]);
    const rawLines = useMemo(
        () => String(documento.contenido || '').replace(/\r\n/g, '\n').split('\n'),
        [documento.contenido],
    );

    const copyUri = async () => {
        await navigator.clipboard.writeText(documento.uri_recurso);
        setCopiedUri(true);
        setTimeout(() => setCopiedUri(false), 2000);
    };

    const copyRawContent = async () => {
        await navigator.clipboard.writeText(documento.contenido || '');
        setCopiedRaw(true);
        setTimeout(() => setCopiedRaw(false), 2000);
    };

    const breadcrumbs = useMemo(() => {
        const items = [
            { label: 'Proyectos', href: route('proyectos.index') },
            { label: proyecto.nombre, href: route('proyectos.show', proyecto.slug) },
        ];
        const parts = String(documento.archivo || '').split('/');
        const baseName = parts.pop() || documento.archivo;
        let acc = '';

        for (const folder of parts) {
            acc = acc ? `${acc}/${folder}` : folder;
            items.push({
                label: folder,
                href: route('proyectos.show', { proyecto: proyecto.slug, carpeta: acc }),
            });
        }

        items.push({ label: baseName });
        return items;
    }, [proyecto.nombre, proyecto.slug, documento.archivo]);

    return (
        <AppLayout
            title={documento.archivo}
            breadcrumbs={breadcrumbs}
            actions={
                <div className="flex items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('proyectos.show', proyecto.slug)}>
                            <ArrowLeft className="size-4" />
                            <span className="hidden sm:inline">Proyecto</span>
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('archivos.edit', params)}>
                            <Pencil className="size-4" />
                            <span className="hidden sm:inline">Editar</span>
                        </Link>
                    </Button>
                    {proyecto.puede_editar && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setMoveDialogOpen(true)}
                            title="Mover a otra carpeta"
                        >
                            <FolderInput className="size-4" />
                            <span className="hidden sm:inline">Mover</span>
                        </Button>
                    )}
                    <ConfirmDeleteDialog
                        title="¿Eliminar archivo del contexto?"
                        description={`Se eliminará permanentemente "${documento.archivo}" y se registrará la baja en Git.`}
                        onConfirm={() => router.delete(route('archivos.destroy', params))}
                        trigger={
                            <Button variant="destructive" size="sm">
                                <Trash2 className="size-4" />
                                <span className="hidden sm:inline">Eliminar</span>
                            </Button>
                        }
                    />
                </div>
            }
        >
            <Head title={`${documento.archivo} — ${proyecto.nombre}`} />

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3">
                <div className="flex flex-wrap items-center gap-2 text-xs">
                    <button
                        type="button"
                        onClick={copyUri}
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-primary/30 bg-primary/8 px-2.5 py-1 font-mono font-medium text-primary transition-colors hover:bg-primary/15"
                        title="Copiar URI del recurso MCP"
                    >
                        {copiedUri ? <Check className="size-3.5 text-success" /> : <Copy className="size-3.5" />}
                        {documento.uri_recurso}
                    </button>
                    <Badge variant="outline">{formatBytes(documento.tamano_bytes)}</Badge>
                    <Badge variant="outline">{documento.total_lineas} líneas</Badge>
                    <Badge variant="secondary">
                        Actualizado: {new Date(documento.ultima_modificacion).toLocaleString()}
                    </Badge>
                </div>

                <Button type="button" variant="outline" size="sm" onClick={copyRawContent}>
                    {copiedRaw ? <Check className="size-3.5 text-success" /> : <ClipboardCopy className="size-3.5" />}
                    {copiedRaw ? 'Markdown copiado' : 'Copiar Markdown'}
                </Button>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className={cn(headings.length >= 2 ? 'lg:col-span-9' : 'lg:col-span-12')}>
                    <Tabs defaultValue="render">
                        <TabsList>
                            <TabsTrigger value="render">Documento renderizado</TabsTrigger>
                            <TabsTrigger value="source">Fuente Markdown</TabsTrigger>
                            <TabsTrigger value="history" className="gap-1.5">
                                <History className="size-3.5" />
                                Historial ({historial.length})
                            </TabsTrigger>
                        </TabsList>

                        <TabsContent value="render">
                            <Card>
                                <CardContent className="p-6 sm:p-8">
                                    <MarkdownPreview content={documento.contenido} />
                                </CardContent>
                            </Card>
                        </TabsContent>

                        <TabsContent value="source">
                            <Card>
                                <CardContent className="p-0">
                                    <div className="overflow-x-auto py-3 font-mono text-xs leading-relaxed">
                                        {rawLines.map((line, idx) => (
                                            <div
                                                key={idx}
                                                className="flex px-4 hover:bg-muted/50"
                                            >
                                                <span className="w-10 shrink-0 pr-4 text-right text-muted-foreground/60 select-none">
                                                    {idx + 1}
                                                </span>
                                                <span className="whitespace-pre text-foreground">{line || ' '}</span>
                                            </div>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsContent>

                        <TabsContent value="history">
                            <Card>
                                <CardContent className="flex flex-col gap-4 p-5">
                                    {!git_enabled ? (
                                        <p className="rounded-lg border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                                            El historial Git está deshabilitado (`SSOT_GIT_ENABLED=false`). Actívalo en el entorno para registrar commits por cada cambio.
                                        </p>
                                    ) : historial.length === 0 ? (
                                        <p className="rounded-lg border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                                            Aún no hay commits registrados en Git para este documento.
                                        </p>
                                    ) : (
                                        <div className="flex flex-col gap-2">
                                            {historial.map((entry, idx) => (
                                                <div
                                                    key={entry.commit_hash}
                                                    className={cn(
                                                        'flex flex-wrap items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5 transition-colors',
                                                        selectedRevision?.commit_hash === entry.commit_hash
                                                            ? 'border-primary/50 bg-primary/5'
                                                            : 'border-border bg-card',
                                                    )}
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex items-center gap-2">
                                                            <Badge variant="outline" className="font-mono text-[11px]">
                                                                <GitCommitHorizontal className="mr-1 size-3" />
                                                                {entry.short_hash}
                                                            </Badge>
                                                            {idx === 0 && (
                                                                <Badge variant="secondary" className="text-[11px]">
                                                                    Actual
                                                                </Badge>
                                                            )}
                                                            <span className="truncate text-sm font-medium text-foreground">
                                                                {entry.message}
                                                            </span>
                                                        </div>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {entry.author} · {new Date(entry.date).toLocaleString()}
                                                        </p>
                                                    </div>

                                                    <div className="flex items-center gap-1.5">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={loadingRevision}
                                                            onClick={() => loadRevision(entry.commit_hash)}
                                                        >
                                                            Ver diff
                                                        </Button>
                                                        {idx > 0 && (
                                                            <ConfirmDeleteDialog
                                                                title="¿Restaurar esta versión?"
                                                                description={`El contenido de "${documento.archivo}" volverá al estado del commit ${entry.short_hash} y se creará un nuevo commit de restauración en Git.`}
                                                                confirmLabel="Restaurar versión"
                                                                onConfirm={() =>
                                                                    router.post(
                                                                        route('archivos.restore', {
                                                                            ...params,
                                                                            commit: entry.commit_hash,
                                                                        }),
                                                                    )
                                                                }
                                                                trigger={
                                                                    <Button type="button" variant="secondary" size="sm">
                                                                        <RotateCcw className="size-3.5" />
                                                                        Restaurar
                                                                    </Button>
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {revisionError && (
                                        <p className="text-xs font-medium text-destructive">{revisionError}</p>
                                    )}

                                    {selectedRevision && (
                                        <div className="overflow-hidden rounded-lg border border-border bg-muted/40">
                                            <div className="flex items-center justify-between border-b border-border bg-muted/80 px-3 py-2 text-xs">
                                                <span className="font-mono font-semibold text-foreground">
                                                    Diff {selectedRevision.short_hash}: {selectedRevision.message}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => setSelectedRevision(null)}
                                                    className="cursor-pointer text-muted-foreground hover:text-foreground"
                                                >
                                                    Cerrar
                                                </button>
                                            </div>
                                            <pre className="max-h-96 overflow-auto p-3 font-mono text-[11px] leading-relaxed">
                                                {String(selectedRevision.diff || 'Sin diff disponible.')
                                                    .split('\n')
                                                    .map((line, i) => (
                                                        <div
                                                            key={i}
                                                            className={cn(
                                                                'px-1 whitespace-pre',
                                                                line.startsWith('+') && !line.startsWith('+++')
                                                                    ? 'bg-emerald-500/10 text-emerald-400'
                                                                    : line.startsWith('-') && !line.startsWith('---')
                                                                      ? 'bg-rose-500/10 text-rose-400'
                                                                      : line.startsWith('@@')
                                                                        ? 'text-cyan-400'
                                                                        : 'text-muted-foreground',
                                                            )}
                                                        >
                                                            {line || ' '}
                                                        </div>
                                                    ))}
                                            </pre>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </TabsContent>
                    </Tabs>
                </div>

                {headings.length >= 2 && (
                    <aside className="hidden lg:col-span-3 lg:block">
                        <Card className="sticky top-24">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-sm">
                                    <ListTree className="size-4 text-primary" />
                                    En este documento
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <nav aria-label="Tabla de contenidos" className="flex flex-col gap-1.5 text-xs">
                                    {headings.map((h) => (
                                        <a
                                            key={h.id}
                                            href={`#${h.id}`}
                                            className={cn(
                                                'truncate rounded px-2 py-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground',
                                                h.level === 1 && 'font-semibold text-foreground',
                                                h.level === 2 && 'pl-3',
                                                h.level === 3 && 'pl-6 text-[11px]',
                                            )}
                                        >
                                            {h.text}
                                        </a>
                                    ))}
                                </nav>
                            </CardContent>
                        </Card>
                    </aside>
                )}
            </div>

            <MoveFileDialog
                open={moveDialogOpen}
                onOpenChange={setMoveDialogOpen}
                proyectoSlug={proyecto.slug}
                archivo={documento.archivo}
                carpetas={carpetas}
                redirectToFile
            />
        </AppLayout>
    );
}
