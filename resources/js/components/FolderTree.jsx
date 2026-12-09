import React, { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronRight,
    FilePlus2,
    FileText,
    Folder,
    FolderOpen,
    FolderPen,
    FolderPlus,
    MoreHorizontal,
    Trash2,
} from 'lucide-react';
import { cn, route } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export function getDocumentFolder(doc) {
    if (doc?.carpeta) {
        return doc.carpeta;
    }

    const archivo = String(doc?.archivo || '');
    const lastSlash = archivo.lastIndexOf('/');

    return lastSlash !== -1 ? archivo.slice(0, lastSlash) : '';
}

export function buildFolderTree(carpetas = [], documentos = []) {
    const nodes = new Map();

    const ensureNode = (path) => {
        if (nodes.has(path)) {
            return nodes.get(path);
        }

        const lastSlash = path.lastIndexOf('/');
        const name = path === '' ? 'Raíz del proyecto' : lastSlash !== -1 ? path.slice(lastSlash + 1) : path;
        const parentPath = path === '' ? null : lastSlash !== -1 ? path.slice(0, lastSlash) : '';

        const node = {
            path,
            name,
            children: [],
            files: [],
            directCount: 0,
            totalCount: 0,
        };

        nodes.set(path, node);

        if (parentPath !== null) {
            const parent = ensureNode(parentPath);
            if (!parent.children.some((child) => child.path === path)) {
                parent.children.push(node);
            }
        }

        return node;
    };

    const root = ensureNode('');

    for (const folder of carpetas) {
        if (folder) {
            ensureNode(folder);
        }
    }

    for (const doc of documentos) {
        const folder = getDocumentFolder(doc);
        const node = ensureNode(folder);
        const archivo = String(doc?.archivo || '');
        const lastSlash = archivo.lastIndexOf('/');
        const baseName = lastSlash !== -1 ? archivo.slice(lastSlash + 1) : archivo;

        node.files.push({
            ...doc,
            baseName,
        });
        node.directCount += 1;
    }

    const finalize = (node) => {
        node.children.sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' }));
        node.files.sort((a, b) =>
            a.baseName.localeCompare(b.baseName, undefined, { numeric: true, sensitivity: 'base' }),
        );

        let total = node.directCount;
        for (const child of node.children) {
            total += finalize(child);
        }
        node.totalCount = total;

        return total;
    };

    finalize(root);

    return root;
}

function getAncestors(path) {
    if (!path) {
        return [''];
    }

    const parts = path.split('/');
    const result = [''];
    let acc = '';

    for (const part of parts) {
        acc = acc ? `${acc}/${part}` : part;
        result.push(acc);
    }

    return result;
}

const ARCHIVO_MIME = 'application/x-ssot-archivo';
const CARPETA_MIME = 'application/x-ssot-carpeta';

function InlineCreatorRow({ type, depth, error, onSubmit, onCancel }) {
    const [value, setValue] = useState('');
    const inputRef = useRef(null);

    useEffect(() => {
        requestAnimationFrame(() => {
            inputRef.current?.focus();
        });
    }, []);

    const handleKeyDown = (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (value.trim()) {
                onSubmit(value.trim());
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            onCancel();
        }
    };

    const handleBlur = () => {
        if (!value.trim()) {
            onCancel();
        }
    };

    return (
        <div style={{ paddingLeft: `${depth * 12 + 22}px` }} className="flex flex-col gap-1 py-1 pr-1">
            <div className="flex items-center gap-1.5 rounded-md border border-primary bg-background px-1.5 py-0.5 shadow-xs">
                {type === 'folder' ? (
                    <Folder className="size-3.5 shrink-0 text-amber-500/80" />
                ) : (
                    <FileText className="size-3.5 shrink-0 text-primary" />
                )}
                <input
                    ref={inputRef}
                    type="text"
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    onKeyDown={handleKeyDown}
                    onBlur={handleBlur}
                    placeholder={type === 'folder' ? 'nombre-carpeta' : 'documento.md'}
                    aria-label={type === 'folder' ? 'Nombre de nueva carpeta' : 'Nombre de nuevo archivo'}
                    className="w-full min-w-0 bg-transparent font-mono text-xs text-foreground outline-none placeholder:text-muted-foreground/70"
                />
            </div>
            {error && <p className="text-[11px] font-medium text-destructive">{error}</p>}
        </div>
    );
}

function FolderNodeRow({
    proyectoSlug,
    node,
    depth,
    activePath,
    expanded,
    onToggleExpand,
    onSelect,
    canEdit,
    onRequestRename,
    onRequestDelete,
    onRequestInlineCreate,
    inlineCreate,
    inlineError,
    onSubmitInlineCreate,
    onCancelInlineCreate,
    onDropFile,
    onDropFolder,
}) {
    const [dragOver, setDragOver] = useState(false);
    const hasChildren = node.children.length > 0 || node.files.length > 0;
    const isInlineHere = inlineCreate && inlineCreate.parent === node.path;
    const isExpanded = expanded.has(node.path) || isInlineHere;
    const isActive = activePath === node.path;
    const isRoot = node.path === '';

    const handleDragStart = (e) => {
        if (!canEdit || isRoot) {
            return;
        }
        e.dataTransfer.setData(CARPETA_MIME, node.path);
        e.dataTransfer.effectAllowed = 'move';
    };

    const acceptsDrag = (e) => {
        if (!canEdit || (!onDropFile && !onDropFolder)) {
            return false;
        }
        const types = Array.from(e.dataTransfer?.types || []);
        return types.includes(ARCHIVO_MIME) || types.includes(CARPETA_MIME);
    };

    const handleDragOver = (e) => {
        if (!acceptsDrag(e)) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        if (!dragOver) {
            setDragOver(true);
        }
    };

    const handleDragLeave = () => {
        if (dragOver) {
            setDragOver(false);
        }
    };

    const handleDrop = (e) => {
        setDragOver(false);
        if (!canEdit) {
            return;
        }

        const archivo = e.dataTransfer?.getData(ARCHIVO_MIME);
        if (archivo && onDropFile) {
            e.preventDefault();
            onDropFile(archivo, node.path);
            return;
        }

        const carpetaOrigen = e.dataTransfer?.getData(CARPETA_MIME);
        if (carpetaOrigen && onDropFolder) {
            e.preventDefault();
            onDropFolder(carpetaOrigen, node.path);
        }
    };

    return (
        <div>
            <div
                draggable={Boolean(canEdit && !isRoot && onDropFolder)}
                onDragStart={handleDragStart}
                onDragOver={handleDragOver}
                onDragLeave={handleDragLeave}
                onDrop={handleDrop}
                style={{ paddingLeft: `${depth * 12 + 6}px` }}
                className={cn(
                    'group flex items-center gap-1 rounded-md py-1 pr-1 text-xs transition-colors',
                    isActive
                        ? 'bg-primary/10 font-medium text-primary'
                        : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground',
                    dragOver && 'bg-primary/10 ring-2 ring-primary',
                )}
            >
                {hasChildren ? (
                    <button
                        type="button"
                        onClick={(e) => {
                            e.stopPropagation();
                            onToggleExpand(node.path);
                        }}
                        className="flex size-4 shrink-0 cursor-pointer items-center justify-center rounded hover:bg-muted"
                        aria-label={isExpanded ? `Contraer ${node.name}` : `Expandir ${node.name}`}
                    >
                        {isExpanded ? <ChevronDown className="size-3" /> : <ChevronRight className="size-3" />}
                    </button>
                ) : (
                    <span className="size-4 shrink-0" />
                )}

                <button
                    type="button"
                    onClick={() => onSelect(node.path)}
                    className="flex min-w-0 flex-1 cursor-pointer items-center gap-1.5 py-0.5 text-left"
                >
                    {isExpanded && hasChildren ? (
                        <FolderOpen className={cn('size-3.5 shrink-0', isActive ? 'text-primary' : 'text-amber-500/80')} />
                    ) : (
                        <Folder className={cn('size-3.5 shrink-0', isActive ? 'text-primary' : 'text-amber-500/80')} />
                    )}
                    <span className={cn('truncate', !isRoot && 'font-mono')}>{node.name}</span>
                </button>

                <Badge variant="secondary" className="h-4 px-1.5 text-[10px] font-normal">
                    {node.totalCount}
                </Badge>

                {canEdit && (
                    <DropdownMenu modal={false}>
                        <DropdownMenuTrigger asChild>
                            <button
                                type="button"
                                onClick={(e) => e.stopPropagation()}
                                aria-label={`Acciones para ${node.name}`}
                                className="flex size-5 shrink-0 cursor-pointer items-center justify-center rounded opacity-70 transition-opacity hover:bg-muted sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100"
                            >
                                <MoreHorizontal className="size-3.5" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-48">
                            <DropdownMenuItem
                                onSelect={() => setTimeout(() => onRequestInlineCreate?.('file', node.path), 0)}
                            >
                                <FilePlus2 className="mr-2 size-3.5" />
                                Nuevo archivo aquí
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() => setTimeout(() => onRequestInlineCreate?.('folder', node.path), 0)}
                            >
                                <FolderPlus className="mr-2 size-3.5" />
                                Nueva subcarpeta
                            </DropdownMenuItem>
                            {!isRoot && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        onSelect={() => setTimeout(() => onRequestRename?.(node.path), 0)}
                                    >
                                        <FolderPen className="mr-2 size-3.5" />
                                        Renombrar / mover…
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        className="text-destructive focus:text-destructive"
                                        onSelect={() => setTimeout(() => onRequestDelete?.(node), 0)}
                                    >
                                        <Trash2 className="mr-2 size-3.5" />
                                        Eliminar carpeta…
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>

            {isExpanded && (
                <div className="mt-0.5 flex flex-col gap-0.5">
                    {isInlineHere && (
                        <InlineCreatorRow
                            type={inlineCreate.type}
                            depth={depth + 1}
                            error={inlineError}
                            onSubmit={onSubmitInlineCreate}
                            onCancel={onCancelInlineCreate}
                        />
                    )}

                    {node.children.map((child) => (
                        <FolderNodeRow
                            key={child.path}
                            proyectoSlug={proyectoSlug}
                            node={child}
                            depth={depth + 1}
                            activePath={activePath}
                            expanded={expanded}
                            onToggleExpand={onToggleExpand}
                            onSelect={onSelect}
                            canEdit={canEdit}
                            onRequestRename={onRequestRename}
                            onRequestDelete={onRequestDelete}
                            onRequestInlineCreate={onRequestInlineCreate}
                            inlineCreate={inlineCreate}
                            inlineError={inlineError}
                            onSubmitInlineCreate={onSubmitInlineCreate}
                            onCancelInlineCreate={onCancelInlineCreate}
                            onDropFile={onDropFile}
                            onDropFolder={onDropFolder}
                        />
                    ))}

                    {node.files.map((file) => (
                        <Link
                            key={file.archivo}
                            href={route('archivos.show', { proyecto: proyectoSlug, archivo: file.archivo })}
                            draggable={Boolean(canEdit && onDropFile)}
                            onDragStart={(e) => {
                                if (!canEdit) {
                                    return;
                                }
                                e.dataTransfer.setData(ARCHIVO_MIME, file.archivo);
                                e.dataTransfer.effectAllowed = 'move';
                            }}
                            style={{ paddingLeft: `${(depth + 1) * 12 + 22}px` }}
                            className="flex items-center gap-1.5 rounded-md py-1 pr-2 font-mono text-xs text-muted-foreground transition-colors hover:bg-muted/70 hover:text-foreground"
                        >
                            <FileText className="size-3.5 shrink-0 text-muted-foreground/80" />
                            <span className="truncate">{file.baseName}</span>
                        </Link>
                    ))}
                </div>
            )}
        </div>
    );
}

export default function FolderTree({
    proyectoSlug,
    tree,
    activePath = '',
    onSelect,
    canEdit = false,
    onRequestRename,
    onRequestDelete,
    onRequestInlineCreate,
    inlineCreate = null,
    inlineError = null,
    onSubmitInlineCreate,
    onCancelInlineCreate,
    onDropFile,
    onDropFolder,
}) {
    const [expanded, setExpanded] = useState(() => {
        const initial = new Set(getAncestors(activePath));
        for (const child of tree?.children || []) {
            initial.add(child.path);
        }
        return initial;
    });

    useEffect(() => {
        setExpanded((prev) => {
            const next = new Set(prev);
            for (const ancestor of getAncestors(activePath)) {
                next.add(ancestor);
            }
            if (inlineCreate?.parent !== undefined) {
                for (const ancestor of getAncestors(inlineCreate.parent)) {
                    next.add(ancestor);
                }
            }
            return next;
        });
    }, [activePath, inlineCreate]);

    const handleToggleExpand = (path) => {
        setExpanded((prev) => {
            const next = new Set(prev);
            if (next.has(path)) {
                next.delete(path);
            } else {
                next.add(path);
            }
            return next;
        });
    };

    if (!tree) {
        return null;
    }

    return (
        <nav aria-label="Árbol de carpetas" className="flex flex-col gap-0.5">
            <FolderNodeRow
                proyectoSlug={proyectoSlug}
                node={tree}
                depth={0}
                activePath={activePath}
                expanded={expanded}
                onToggleExpand={handleToggleExpand}
                onSelect={onSelect}
                canEdit={canEdit}
                onRequestRename={onRequestRename}
                onRequestDelete={onRequestDelete}
                onRequestInlineCreate={onRequestInlineCreate}
                inlineCreate={inlineCreate}
                inlineError={inlineError}
                onSubmitInlineCreate={onSubmitInlineCreate}
                onCancelInlineCreate={onCancelInlineCreate}
                onDropFile={onDropFile}
                onDropFolder={onDropFolder}
            />
        </nav>
    );
}
