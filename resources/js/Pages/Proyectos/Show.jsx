import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    ChevronRight,
    Copy,
    Eye,
    FilePlus2,
    FileText,
    Folder,
    FolderInput,
    FolderPlus,
    GripVertical,
    Pencil,
    Trash2,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import FolderTree, { buildFolderTree, getDocumentFolder } from '@/components/FolderTree';
import { MoveFileDialog, RenameFolderDialog } from '@/components/FolderActionDialogs';
import { cn, route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';

const ARCHIVO_MIME = 'application/x-ssot-archivo';
const CARPETA_MIME = 'application/x-ssot-carpeta';

function parseStackChips(stack = '') {
    return String(stack || '')
        .split(/[,;|]+/)
        .map((s) => s.trim())
        .filter(Boolean);
}

export default function ProyectoShow({ proyecto, documentos = [], carpetas = [], carpeta_activa = '' }) {
    const [copiedUri, setCopiedUri] = useState(null);
    const [activeFolder, setActiveFolder] = useState(carpeta_activa || '');
    const [folderToRename, setFolderToRename] = useState(null);
    const [folderToDelete, setFolderToDelete] = useState(null);
    const [fileToMove, setFileToMove] = useState(null);
    const [inlineCreate, setInlineCreate] = useState(null);
    const [inlineError, setInlineError] = useState(null);
    const [dragOverSubfolder, setDragOverSubfolder] = useState(null);

    const canEdit = Boolean(proyecto.puede_editar);
    const chips = parseStackChips(proyecto.stack);

    useEffect(() => {
        setActiveFolder(carpeta_activa || '');
    }, [carpeta_activa]);

    useEffect(() => {
        if (!activeFolder) {
            return;
        }
        if (carpetas.includes(activeFolder)) {
            return;
        }
        let candidate = activeFolder;
        while (candidate.includes('/')) {
            candidate = candidate.slice(0, candidate.lastIndexOf('/'));
            if (carpetas.includes(candidate)) {
                setActiveFolder(candidate);
                return;
            }
        }
        setActiveFolder('');
    }, [carpetas, activeFolder]);

    const tree = useMemo(() => buildFolderTree(carpetas, documentos), [carpetas, documentos]);

    const activeNode = useMemo(() => {
        if (!activeFolder) {
            return tree;
        }
        let current = tree;
        for (const segment of activeFolder.split('/')) {
            const match = current?.children?.find((child) => child.name === segment);
            if (!match) {
                return tree;
            }
            current = match;
        }
        return current;
    }, [tree, activeFolder]);

    const directDocuments = useMemo(
        () => documentos.filter((doc) => getDocumentFolder(doc) === activeFolder),
        [documentos, activeFolder],
    );

    const breadcrumbs = useMemo(() => {
        const crumbs = [{ label: 'Raíz', path: '' }];
        if (!activeFolder) {
            return crumbs;
        }
        let acc = '';
        for (const part of activeFolder.split('/')) {
            acc = acc ? `${acc}/${part}` : part;
            crumbs.push({ label: part, path: acc });
        }
        return crumbs;
    }, [activeFolder]);

    const createFileHref = route('archivos.create', {
        proyecto: proyecto.slug,
        ...(activeFolder ? { carpeta: activeFolder } : {}),
    });

    const copyText = async (text) => {
        await navigator.clipboard.writeText(text);
        setCopiedUri(text);
        setTimeout(() => setCopiedUri(null), 1800);
    };

    const startInlineCreate = (type, parent = activeFolder) => {
        setInlineError(null);
        setInlineCreate({ type, parent });
    };

    const handleInlineCreateSubmit = (rawName) => {
        if (!inlineCreate) {
            return;
        }
        const cleaned = rawName.trim().replace(/^\/+|\/+$/g, '');
        if (!cleaned) {
            setInlineCreate(null);
            return;
        }

        const fullPath = inlineCreate.parent ? `${inlineCreate.parent}/${cleaned}` : cleaned;

        if (inlineCreate.type === 'folder') {
            router.post(
                route('carpetas.store', proyecto.slug),
                { nombre: fullPath },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setInlineError(null);
                        setInlineCreate(null);
                    },
                    onError: (errs) => {
                        setInlineError(errs.nombre || 'No se pudo crear la carpeta.');
                    },
                },
            );
            return;
        }

        const baseName = cleaned.includes('/') ? cleaned.slice(cleaned.lastIndexOf('/') + 1) : cleaned;
        const heading = baseName.replace(/\.md$/i, '').replace(/[-_]+/g, ' ');

        router.post(
            route('archivos.store'),
            {
                proyecto_slug: proyecto.slug,
                archivo: fullPath,
                contenido: `# ${heading}\n\n`,
                modo: 'reemplazar',
            },
            {
                onSuccess: () => {
                    setInlineError(null);
                    setInlineCreate(null);
                },
                onError: (errs) => {
                    setInlineError(errs.archivo || 'No se pudo crear el archivo.');
                },
            },
        );
    };

    const handleDropFile = (archivo, destino) => {
        const idx = String(archivo).lastIndexOf('/');
        const currentFolder = idx !== -1 ? String(archivo).slice(0, idx) : '';
        if (currentFolder === destino) {
            return;
        }
        router.patch(
            route('archivos.move', { proyecto: proyecto.slug, archivo }),
            { carpeta_destino: destino },
            { preserveScroll: true, preserveState: true },
        );
    };

    const handleDropFolder = (src, destino) => {
        if (!src || destino === src || `${destino}/`.startsWith(`${src}/`)) {
            return;
        }
        const srcIdx = src.lastIndexOf('/');
        const parentOfSrc = srcIdx !== -1 ? src.slice(0, srcIdx) : '';
        if (parentOfSrc === destino) {
            return;
        }
        const basename = srcIdx !== -1 ? src.slice(srcIdx + 1) : src;
        const nuevoNombre = destino ? `${destino}/${basename}` : basename;

        router.patch(
            route('carpetas.update', { proyecto: proyecto.slug, carpeta: src }),
            { nuevo_nombre: nuevoNombre },
            { preserveScroll: true },
        );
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
                        <Link href={createFileHref}>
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
                        {!canEdit && documentos.length === 0 && carpetas.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border py-12 text-center">
                                <FileText className="size-8 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">
                                    Este proyecto aún no tiene archivos Markdown.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-4 md:grid-cols-[14rem_minmax(0,1fr)]">
                                <aside className="flex flex-col gap-2 rounded-lg border border-border bg-muted/25 p-2.5">
                                    <div className="flex items-center justify-between px-1">
                                        <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Explorador
                                        </span>
                                        {canEdit && (
                                            <div className="flex items-center gap-0.5">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-6"
                                                    onClick={() => startInlineCreate('file', activeFolder)}
                                                    title="Nuevo archivo aquí (estilo VS Code)"
                                                    aria-label="Nuevo archivo aquí"
                                                >
                                                    <FilePlus2 className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-6"
                                                    onClick={() => startInlineCreate('folder', activeFolder)}
                                                    title="Nueva carpeta aquí"
                                                    aria-label="Nueva carpeta aquí"
                                                >
                                                    <FolderPlus className="size-3.5" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>

                                    <FolderTree
                                        proyectoSlug={proyecto.slug}
                                        tree={tree}
                                        activePath={activeFolder}
                                        onSelect={setActiveFolder}
                                        canEdit={canEdit}
                                        onRequestRename={(path) => setFolderToRename(path)}
                                        onRequestDelete={(node) => setFolderToDelete(node)}
                                        onRequestInlineCreate={(type, path) => startInlineCreate(type, path)}
                                        inlineCreate={inlineCreate}
                                        inlineError={inlineError}
                                        onSubmitInlineCreate={handleInlineCreateSubmit}
                                        onCancelInlineCreate={() => {
                                            setInlineError(null);
                                            setInlineCreate(null);
                                        }}
                                        onDropFile={handleDropFile}
                                        onDropFolder={handleDropFolder}
                                    />

                                    {canEdit && (
                                        <p className="border-t border-border/60 pt-2 text-[11px] leading-snug text-muted-foreground">
                                            Usa los iconos arriba para crear al instante o arrastra archivos/carpetas para moverlos.
                                        </p>
                                    )}
                                </aside>

                                <div className="flex min-w-0 flex-col gap-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2">
                                        <nav aria-label="Ruta de carpeta" className="flex flex-wrap items-center gap-1 text-xs">
                                            {breadcrumbs.map((crumb, idx) => (
                                                <React.Fragment key={crumb.path || '__root__'}>
                                                    {idx > 0 && <ChevronRight className="size-3.5 text-muted-foreground" />}
                                                    <button
                                                        type="button"
                                                        onClick={() => setActiveFolder(crumb.path)}
                                                        className={
                                                            crumb.path === activeFolder
                                                                ? 'cursor-pointer rounded px-1.5 py-0.5 font-mono font-semibold text-primary'
                                                                : 'cursor-pointer rounded px-1.5 py-0.5 font-mono text-muted-foreground hover:bg-muted hover:text-foreground'
                                                        }
                                                    >
                                                        {crumb.label}
                                                    </button>
                                                </React.Fragment>
                                            ))}
                                        </nav>

                                        {canEdit && (
                                            <Button asChild variant="outline" size="sm" className="h-7 text-xs">
                                                <Link href={createFileHref}>
                                                    <FilePlus2 className="size-3.5" />
                                                    Nuevo archivo aquí
                                                </Link>
                                            </Button>
                                        )}
                                    </div>

                                    {activeNode.children.length > 0 && (
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            {activeNode.children.map((subfolder) => (
                                                <button
                                                    key={subfolder.path}
                                                    type="button"
                                                    draggable={canEdit}
                                                    onDragStart={(e) => {
                                                        if (!canEdit) {
                                                            return;
                                                        }
                                                        e.dataTransfer.setData(CARPETA_MIME, subfolder.path);
                                                        e.dataTransfer.effectAllowed = 'move';
                                                    }}
                                                    onDragOver={(e) => {
                                                        if (!canEdit) {
                                                            return;
                                                        }
                                                        const types = Array.from(e.dataTransfer?.types || []);
                                                        if (types.includes(ARCHIVO_MIME) || types.includes(CARPETA_MIME)) {
                                                            e.preventDefault();
                                                            e.dataTransfer.dropEffect = 'move';
                                                            if (dragOverSubfolder !== subfolder.path) {
                                                                setDragOverSubfolder(subfolder.path);
                                                            }
                                                        }
                                                    }}
                                                    onDragLeave={() => {
                                                        if (dragOverSubfolder === subfolder.path) {
                                                            setDragOverSubfolder(null);
                                                        }
                                                    }}
                                                    onDrop={(e) => {
                                                        setDragOverSubfolder(null);
                                                        if (!canEdit) {
                                                            return;
                                                        }
                                                        const archivo = e.dataTransfer?.getData(ARCHIVO_MIME);
                                                        if (archivo) {
                                                            e.preventDefault();
                                                            handleDropFile(archivo, subfolder.path);
                                                            return;
                                                        }
                                                        const carpetaOrigen = e.dataTransfer?.getData(CARPETA_MIME);
                                                        if (carpetaOrigen) {
                                                            e.preventDefault();
                                                            handleDropFolder(carpetaOrigen, subfolder.path);
                                                        }
                                                    }}
                                                    onClick={() => setActiveFolder(subfolder.path)}
                                                    className={cn(
                                                        'flex cursor-pointer items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2 text-left transition-colors hover:border-primary/40 hover:bg-muted/40',
                                                        dragOverSubfolder === subfolder.path &&
                                                            'bg-primary/10 ring-2 ring-primary',
                                                    )}
                                                >
                                                    <div className="flex min-w-0 items-center gap-2">
                                                        <Folder className="size-4 shrink-0 text-amber-500/80" />
                                                        <span className="truncate font-mono text-xs font-medium text-foreground">
                                                            {subfolder.name}/
                                                        </span>
                                                    </div>
                                                    <Badge variant="secondary" className="text-[11px]">
                                                        {subfolder.totalCount}
                                                    </Badge>
                                                </button>
                                            ))}
                                        </div>
                                    )}

                                    {directDocuments.length === 0 && activeNode.children.length === 0 ? (
                                        <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border py-10 text-center">
                                            <FileText className="size-7 text-muted-foreground" />
                                            <p className="text-xs text-muted-foreground">
                                                Esta carpeta no contiene documentos directos.
                                            </p>
                                            {canEdit && (
                                                <Button asChild size="sm">
                                                    <Link href={createFileHref}>Nuevo archivo aquí</Link>
                                                </Button>
                                            )}
                                        </div>
                                    ) : (
                                        directDocuments.length > 0 && (
                                            <div className="overflow-hidden rounded-lg border border-border">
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
                                                        {directDocuments.map((doc) => {
                                                            const params = { proyecto: proyecto.slug, archivo: doc.archivo };
                                                            const displayName = String(doc.archivo).includes('/')
                                                                ? String(doc.archivo).slice(
                                                                      String(doc.archivo).lastIndexOf('/') + 1,
                                                                  )
                                                                : doc.archivo;

                                                            return (
                                                                <TableRow
                                                                    key={doc.archivo}
                                                                    draggable={canEdit}
                                                                    onDragStart={(e) => {
                                                                        if (!canEdit) {
                                                                            return;
                                                                        }
                                                                        e.dataTransfer.setData(ARCHIVO_MIME, doc.archivo);
                                                                        e.dataTransfer.effectAllowed = 'move';
                                                                    }}
                                                                >
                                                                    <TableCell>
                                                                        <div className="flex items-start gap-1.5">
                                                                            {canEdit && (
                                                                                <GripVertical
                                                                                    className="mt-0.5 size-4 shrink-0 cursor-grab text-muted-foreground/60"
                                                                                    aria-hidden="true"
                                                                                />
                                                                            )}
                                                                            <div className="flex flex-col items-start gap-0.5">
                                                                                <Link
                                                                                    href={route('archivos.show', params)}
                                                                                    className="font-medium text-foreground transition-colors hover:text-primary"
                                                                                >
                                                                                    {displayName}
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
                                                                            {canEdit && (
                                                                                <Button
                                                                                    type="button"
                                                                                    variant="ghost"
                                                                                    size="icon"
                                                                                    aria-label={`Mover ${doc.archivo}`}
                                                                                    title="Mover a otra carpeta"
                                                                                    onClick={() => setFileToMove(doc.archivo)}
                                                                                >
                                                                                    <FolderInput className="size-4" />
                                                                                </Button>
                                                                            )}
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
                                            </div>
                                        )
                                    )}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            <RenameFolderDialog
                open={Boolean(folderToRename)}
                onOpenChange={(open) => {
                    if (!open) {
                        setFolderToRename(null);
                    }
                }}
                proyectoSlug={proyecto.slug}
                carpeta={folderToRename}
            />

            <MoveFileDialog
                open={Boolean(fileToMove)}
                onOpenChange={(open) => {
                    if (!open) {
                        setFileToMove(null);
                    }
                }}
                proyectoSlug={proyecto.slug}
                archivo={fileToMove}
                carpetas={carpetas}
            />

            <AlertDialog
                open={Boolean(folderToDelete)}
                onOpenChange={(open) => {
                    if (!open) {
                        setFolderToDelete(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>¿Eliminar carpeta y su contenido?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Se eliminará permanentemente la carpeta{' '}
                            <code className="font-mono">{folderToDelete?.path}/</code> junto con{' '}
                            <strong>{folderToDelete?.totalCount ?? 0} archivo(s)</strong> Markdown y se registrará en Git.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancelar</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={() => {
                                if (!folderToDelete) {
                                    return;
                                }
                                const target = folderToDelete.path;
                                setFolderToDelete(null);
                                router.delete(
                                    route('carpetas.destroy', {
                                        proyecto: proyecto.slug,
                                        carpeta: target,
                                    }),
                                );
                            }}
                        >
                            Eliminar carpeta
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}
