import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardCopy, Copy, ListTree, Pencil, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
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

export default function ArchivoShow({ proyecto, documento }) {
    const [copiedUri, setCopiedUri] = useState(false);
    const [copiedRaw, setCopiedRaw] = useState(false);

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

    return (
        <AppLayout
            title={documento.archivo}
            breadcrumbs={[
                { label: 'Proyectos', href: route('proyectos.index') },
                { label: proyecto.nombre, href: route('proyectos.show', proyecto.slug) },
                { label: documento.archivo },
            ]}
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
        </AppLayout>
    );
}
