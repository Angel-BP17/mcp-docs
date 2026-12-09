import React, { useMemo, useRef, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Code2,
    Columns2,
    Eye,
    FileCode2,
    Heading2,
    ListChecks,
    PenLine,
    Redo2,
    Save,
    Sparkles,
    Table2,
    Undo2,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import MarkdownPreview from '@/components/MarkdownPreview';
import { cn, route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const SSOT_TEMPLATES = [
    {
        label: 'Plantilla: Contratos de API REST',
        filename: 'api-contratos.md',
        content: `# Contratos de API\n\n## Convenciones Generales\n- **Base URL:** \`/api/v1\`\n- **Autenticación:** \`Authorization: Bearer <token>\`\n- **Content-Type:** \`application/json\`\n\n## Catálogo de Endpoints\n\n| Método | Ruta | Descripción | Auth |\n| :--- | :--- | :--- | :---: |\n| \`GET\` | \`/api/v1/recurso\` | Lista paginada de registros | Sí |\n| \`POST\` | \`/api/v1/recurso\` | Crea un nuevo registro | Sí |\n\n### \`POST /api/v1/recurso\`\n\n\`\`\`json\n{\n  "nombre": "Ejemplo",\n  "activo": true\n}\n\`\`\`\n`,
    },
    {
        label: 'Plantilla: Modelos de Datos',
        filename: 'modelos-datos.md',
        content: `# Modelos de Datos\n\n## Entidad Principal\n\n| Campo | Tipo | Nulable | Descripción |\n| :--- | :--- | :---: | :--- |\n| \`id\` | \`uuid\` | No | Identificador único |\n| \`estado\` | \`enum\` | No | \`pendiente\`, \`activo\`, \`archivado\` |\n| \`created_at\` | \`iso8601\` | No | Fecha de creación UTC |\n`,
    },
    {
        label: 'Plantilla: Arquitectura Multi-App',
        filename: 'arquitectura.md',
        content: `# Arquitectura del Sistema\n\n## Topología de Aplicaciones\n- **Backend API:** Servicio central y reglas de dominio\n- **Frontend Web:** Panel SPA / SSR\n- **App Móvil:** Cliente iOS y Android\n\n## Decisiones Clave (ADR)\n1. Todo cambio de contrato se publica primero en este repositorio SSOT.\n`,
    },
    {
        label: 'Plantilla: Reglas de Negocio',
        filename: 'reglas-negocio.md',
        content: `# Reglas de Negocio\n\n## Invariantes del Dominio\n- [x] Validar permisos de rol antes de mutaciones críticas\n- [ ] Garantizar idempotencia en operaciones financieras\n\n> Ningún cliente debe asumir estados no documentados en este archivo.\n`,
    },
];

const ROOT_SENTINEL = '__root__';
const NEW_SENTINEL = '__new__';

function composePath(folder, file) {
    const cleanFolder = String(folder || '').trim().replace(/^\/+|\/+$/g, '');
    const cleanFile = String(file || '').trim().replace(/^\/+/, '');
    if (!cleanFile) {
        return '';
    }
    return cleanFolder ? `${cleanFolder}/${cleanFile}` : cleanFile;
}

function FieldError({ message }) {
    return message ? <p className="text-xs font-medium text-destructive">{message}</p> : null;
}

export default function ArchivoForm({
    modoEdicion = false,
    proyectos = [],
    proyectoSeleccionado = '',
    carpetaSeleccionada = '',
    carpetasPorProyecto = {},
    volverUrl = null,
    documento = null,
}) {
    const textareaRef = useRef(null);
    const [viewMode, setViewMode] = useState('split');

    const initialFolder = useMemo(() => {
        if (modoEdicion && documento?.archivo) {
            const raw = String(documento.archivo);
            const idx = raw.lastIndexOf('/');
            return idx !== -1 ? raw.slice(0, idx) : '';
        }
        return carpetaSeleccionada || '';
    }, []);

    const initialFileName = useMemo(() => {
        if (modoEdicion && documento?.archivo) {
            const raw = String(documento.archivo);
            const idx = raw.lastIndexOf('/');
            return idx !== -1 ? raw.slice(idx + 1) : raw;
        }
        return '';
    }, []);

    const [folderChoice, setFolderChoice] = useState(initialFolder || ROOT_SENTINEL);
    const [newFolder, setNewFolder] = useState('');
    const [fileName, setFileName] = useState(initialFileName);

    const initialContent = documento?.contenido ?? '# Título del documento\n\n';

    const { data, setData, post, put, processing, errors } = useForm({
        proyecto_slug: proyectoSeleccionado,
        archivo: documento?.archivo ?? '',
        nuevo_archivo: documento?.archivo ?? '',
        contenido: initialContent,
        modo: 'reemplazar',
        mensaje_commit: '',
    });

    const availableFolders = useMemo(() => {
        const list = carpetasPorProyecto[data.proyecto_slug] ?? [];
        if (
            carpetaSeleccionada &&
            data.proyecto_slug === proyectoSeleccionado &&
            !list.includes(carpetaSeleccionada)
        ) {
            return [...list, carpetaSeleccionada].sort((a, b) =>
                a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }),
            );
        }
        return list;
    }, [carpetasPorProyecto, data.proyecto_slug, carpetaSeleccionada, proyectoSeleccionado]);

    const resolvedFolder =
        folderChoice === ROOT_SENTINEL ? '' : folderChoice === NEW_SENTINEL ? newFolder : folderChoice;

    const targetField = modoEdicion ? 'nuevo_archivo' : 'archivo';

    const handleProjectChange = (nextSlug) => {
        const nextFolders = carpetasPorProyecto[nextSlug] ?? [];
        let nextChoice = folderChoice;
        let nextResolvedFolder = resolvedFolder;

        if (
            nextChoice !== ROOT_SENTINEL &&
            nextChoice !== NEW_SENTINEL &&
            !nextFolders.includes(nextChoice)
        ) {
            nextChoice = ROOT_SENTINEL;
            nextResolvedFolder = '';
            setFolderChoice(ROOT_SENTINEL);
        }

        setData((prev) => ({
            ...prev,
            proyecto_slug: nextSlug,
            [targetField]: composePath(nextResolvedFolder, fileName),
        }));
    };

    const handleFolderChoiceChange = (nextChoice) => {
        setFolderChoice(nextChoice);
        const nextFolder =
            nextChoice === ROOT_SENTINEL ? '' : nextChoice === NEW_SENTINEL ? newFolder : nextChoice;
        setData(targetField, composePath(nextFolder, fileName));
    };

    const handleNewFolderChange = (nextVal) => {
        setNewFolder(nextVal);
        setData(targetField, composePath(nextVal, fileName));
    };

    const handleFileNameChange = (nextVal) => {
        setFileName(nextVal);
        setData(targetField, composePath(resolvedFolder, nextVal));
    };

    const historyRef = useRef([
        { value: initialContent, selectionStart: 0, selectionEnd: 0 },
    ]);
    const historyIndexRef = useRef(0);
    const lastTypedAtRef = useRef(0);
    const [historyState, setHistoryState] = useState({ canUndo: false, canRedo: false });

    const syncHistoryState = () => {
        setHistoryState({
            canUndo: historyIndexRef.current > 0,
            canRedo: historyIndexRef.current < historyRef.current.length - 1,
        });
    };

    const pushHistory = (value, selectionStart, selectionEnd, { immediate = false } = {}) => {
        const now = Date.now();
        const currentEntry = historyRef.current[historyIndexRef.current];

        if (currentEntry && currentEntry.value === value) {
            return;
        }

        const base = historyRef.current.slice(0, historyIndexRef.current + 1);
        const shouldCoalesce = !immediate && base.length > 1 && now - lastTypedAtRef.current < 500;

        if (shouldCoalesce) {
            base[base.length - 1] = { value, selectionStart, selectionEnd };
        } else {
            base.push({ value, selectionStart, selectionEnd });
            if (base.length > 200) {
                base.shift();
            }
        }

        historyRef.current = base;
        historyIndexRef.current = base.length - 1;
        lastTypedAtRef.current = immediate ? 0 : now;
        syncHistoryState();
    };

    const applyHistoryEntry = (entry) => {
        setData('contenido', entry.value);
        syncHistoryState();

        requestAnimationFrame(() => {
            const el = textareaRef.current;
            if (el) {
                el.focus();
                el.setSelectionRange(entry.selectionStart, entry.selectionEnd);
            }
        });
    };

    const handleUndo = () => {
        if (historyIndexRef.current <= 0) {
            return;
        }
        historyIndexRef.current -= 1;
        lastTypedAtRef.current = 0;
        applyHistoryEntry(historyRef.current[historyIndexRef.current]);
    };

    const handleRedo = () => {
        if (historyIndexRef.current >= historyRef.current.length - 1) {
            return;
        }
        historyIndexRef.current += 1;
        lastTypedAtRef.current = 0;
        applyHistoryEntry(historyRef.current[historyIndexRef.current]);
    };

    const handleEditorChange = (e) => {
        const nextValue = e.target.value;
        const start = e.target.selectionStart ?? nextValue.length;
        const end = e.target.selectionEnd ?? nextValue.length;
        setData('contenido', nextValue);
        pushHistory(nextValue, start, end);
    };

    const handleEditorKeyDown = (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.altKey) {
            return;
        }

        const key = e.key.toLowerCase();

        if (key === 'z' && !e.shiftKey) {
            e.preventDefault();
            handleUndo();
            return;
        }

        if ((key === 'z' && e.shiftKey) || (key === 'y' && !e.shiftKey)) {
            e.preventDefault();
            handleRedo();
        }
    };

    const currentFilename = (modoEdicion ? data.nuevo_archivo : data.archivo) || 'documento.md';
    const normalizedFilename = currentFilename.endsWith('.md') ? currentFilename : `${currentFilename}.md`;
    const previewUri = `ssot://${data.proyecto_slug || 'proyecto'}/${normalizedFilename}`;

    const metrics = useMemo(() => {
        const text = String(data.contenido || '');
        const lines = text === '' ? 0 : text.split('\n').length;
        const words = text.trim() === '' ? 0 : text.trim().split(/\s+/).length;
        const bytes = new TextEncoder().encode(text).length;
        const kb = (bytes / 1024).toFixed(2);
        return { lines, words, kb };
    }, [data.contenido]);

    const insertSnippet = (snippet) => {
        const el = textareaRef.current;
        const current = String(data.contenido || '');

        if (!el) {
            const next = `${current}\n${snippet}`;
            setData('contenido', next);
            pushHistory(next, next.length, next.length, { immediate: true });
            return;
        }

        const start = el.selectionStart ?? current.length;
        const end = el.selectionEnd ?? current.length;
        const next = `${current.slice(0, start)}${snippet}${current.slice(end)}`;
        const cursor = start + snippet.length;
        setData('contenido', next);
        pushHistory(next, cursor, cursor, { immediate: true });

        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(cursor, cursor);
        });
    };

    const applyTemplate = (tpl) => {
        const nextFileName = !modoEdicion && !fileName ? tpl.filename : fileName;

        if (!modoEdicion && !fileName) {
            setFileName(tpl.filename);
        }

        setData((prev) => ({
            ...prev,
            ...(modoEdicion || fileName ? {} : { archivo: composePath(resolvedFolder, nextFileName) }),
            contenido: tpl.content,
        }));
        pushHistory(tpl.content, tpl.content.length, tpl.content.length, { immediate: true });
    };

    const backHref = modoEdicion
        ? route('archivos.show', { proyecto: proyectoSeleccionado, archivo: documento.archivo })
        : volverUrl || route('archivos.index');

    const breadcrumbs = modoEdicion
        ? [
              { label: 'Proyectos', href: route('proyectos.index') },
              { label: proyectoSeleccionado, href: route('proyectos.show', proyectoSeleccionado) },
              {
                  label: documento.archivo,
                  href: route('archivos.show', { proyecto: proyectoSeleccionado, archivo: documento.archivo }),
              },
              { label: 'Editar' },
          ]
        : [{ label: 'Archivos del Contexto', href: route('archivos.index') }, { label: 'Nuevo archivo' }];

    const handleSubmit = (e) => {
        e.preventDefault();
        if (modoEdicion) {
            put(route('archivos.update', { proyecto: proyectoSeleccionado, archivo: documento.archivo }));
        } else {
            post(route('archivos.store'));
        }
    };

    return (
        <AppLayout
            title={modoEdicion ? `Editar ${documento.archivo}` : 'Nuevo archivo del contexto'}
            subtitle="Cada guardado ejecuta validación de seguridad y sincronización con Git"
            breadcrumbs={breadcrumbs}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={backHref}>
                        <ArrowLeft className="size-4" />
                        Volver
                    </Link>
                </Button>
            }
        >
            <Head title={modoEdicion ? `Editar ${documento.archivo}` : 'Nuevo archivo'} />

            {proyectos.length === 0 && !modoEdicion ? (
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                        <FileCode2 className="size-8 text-muted-foreground" />
                        <p className="text-sm text-muted-foreground">
                            Primero debes registrar un proyecto para alojar archivos de contexto.
                        </p>
                        <Button asChild size="sm">
                            <Link href={route('proyectos.create')}>Crear proyecto</Link>
                        </Button>
                    </CardContent>
                </Card>
            ) : (
                <form onSubmit={handleSubmit}>
                    <Card>
                        <CardHeader className="flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex flex-col gap-1">
                                <CardTitle>Markdown Studio SSOT</CardTitle>
                                <code className="font-mono text-xs text-primary">{previewUri}</code>
                            </div>

                            <div className="flex flex-wrap items-center gap-1.5">
                                <div
                                    role="group"
                                    aria-label="Modo de visualización del editor"
                                    className="inline-flex rounded-lg border border-border bg-muted p-0.5"
                                >
                                    <button
                                        type="button"
                                        onClick={() => setViewMode('editor')}
                                        className={cn(
                                            'inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                            viewMode === 'editor'
                                                ? 'bg-card text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <PenLine className="size-3.5" />
                                        Editor
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setViewMode('split')}
                                        className={cn(
                                            'hidden cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition-colors lg:inline-flex',
                                            viewMode === 'split'
                                                ? 'bg-card text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <Columns2 className="size-3.5" />
                                        Dividido
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setViewMode('preview')}
                                        className={cn(
                                            'inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                            viewMode === 'preview'
                                                ? 'bg-card text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <Eye className="size-3.5" />
                                        Vista previa
                                    </button>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="flex flex-col gap-5 pt-5">
                            <div
                                className={cn(
                                    'grid grid-cols-1 gap-4 md:grid-cols-2',
                                    modoEdicion ? 'xl:grid-cols-4' : 'xl:grid-cols-3',
                                )}
                            >
                                <div className="flex flex-col gap-1.5">
                                    <Label>Proyecto destino</Label>
                                    <Select
                                        value={data.proyecto_slug}
                                        onValueChange={handleProjectChange}
                                        disabled={modoEdicion}
                                    >
                                        <SelectTrigger aria-label="Proyecto destino">
                                            <SelectValue placeholder="Selecciona un proyecto" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {proyectos.map((p) => (
                                                <SelectItem key={p.id} value={p.slug}>
                                                    {p.nombre}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <FieldError message={errors.proyecto_slug} />
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label>Carpeta</Label>
                                    <Select value={folderChoice} onValueChange={handleFolderChoiceChange}>
                                        <SelectTrigger aria-label="Carpeta">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={ROOT_SENTINEL}>Raíz del proyecto</SelectItem>
                                            {availableFolders.map((folder) => (
                                                <SelectItem key={folder} value={folder}>
                                                    {folder}/
                                                </SelectItem>
                                            ))}
                                            <SelectItem value={NEW_SENTINEL}>+ Nueva carpeta…</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    {folderChoice === NEW_SENTINEL && (
                                        <Input
                                            aria-label="Nueva carpeta"
                                            className="font-mono"
                                            placeholder="backend/autenticacion"
                                            value={newFolder}
                                            onChange={(e) => handleNewFolderChange(e.target.value)}
                                        />
                                    )}
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="archivo">Nombre del archivo (.md)</Label>
                                    <Input
                                        id="archivo"
                                        className="font-mono"
                                        placeholder="api-contratos.md"
                                        value={fileName}
                                        onChange={(e) => handleFileNameChange(e.target.value)}
                                        required
                                    />
                                    <p className="truncate font-mono text-[11px] text-muted-foreground">
                                        Ruta final: {composePath(resolvedFolder, fileName || 'documento.md')}
                                    </p>
                                    <FieldError message={modoEdicion ? errors.nuevo_archivo : errors.archivo} />
                                </div>

                                {modoEdicion && (
                                    <div className="flex flex-col gap-1.5">
                                        <Label>Modo de escritura</Label>
                                        <Select value={data.modo} onValueChange={(value) => setData('modo', value)}>
                                            <SelectTrigger aria-label="Modo de escritura">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="reemplazar">Reemplazar contenido</SelectItem>
                                                <SelectItem value="anexar">Anexar al final</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <FieldError message={errors.modo} />
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/45 px-3 py-2">
                                <div className="flex flex-wrap items-center gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleUndo}
                                        disabled={!historyState.canUndo}
                                        title="Deshacer (Ctrl+Z)"
                                        aria-label="Deshacer"
                                    >
                                        <Undo2 className="size-3.5" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleRedo}
                                        disabled={!historyState.canRedo}
                                        title="Rehacer (Ctrl+Y)"
                                        aria-label="Rehacer"
                                    >
                                        <Redo2 className="size-3.5" />
                                    </Button>
                                    <span className="mx-1 h-4 w-px bg-border" aria-hidden="true" />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => insertSnippet('\n## Nueva Sección\n\n')}
                                    >
                                        <Heading2 className="size-3.5" />
                                        Sección
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            insertSnippet(
                                                '\n| Campo | Tipo | Requerido | Descripción |\n| :--- | :--- | :---: | :--- |\n| `id` | `string` | Sí | Identificador |\n',
                                            )
                                        }
                                    >
                                        <Table2 className="size-3.5" />
                                        Tabla GFM
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            insertSnippet(
                                                '\n### `POST /api/v1/endpoint`\n\n```json\n{\n  "ejemplo": true\n}\n```\n',
                                            )
                                        }
                                    >
                                        <Code2 className="size-3.5" />
                                        Endpoint
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => insertSnippet('\n- [ ] Regla o criterio de aceptación\n')}
                                    >
                                        <ListChecks className="size-3.5" />
                                        Checklist
                                    </Button>
                                </div>

                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button type="button" variant="outline" size="sm">
                                            <Sparkles className="size-3.5 text-primary" />
                                            Cargar plantilla SSOT
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-64">
                                        <DropdownMenuLabel>Estructuras recomendadas</DropdownMenuLabel>
                                        <DropdownMenuSeparator />
                                        {SSOT_TEMPLATES.map((tpl) => (
                                            <DropdownMenuItem key={tpl.filename} onSelect={() => applyTemplate(tpl)}>
                                                {tpl.label}
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>

                            <div
                                className={cn(
                                    'grid grid-cols-1 gap-4',
                                    viewMode === 'split' && 'lg:grid-cols-2',
                                )}
                            >
                                {(viewMode === 'editor' || viewMode === 'split') && (
                                    <div className="flex flex-col gap-1.5">
                                        <span className="text-xs font-medium text-muted-foreground">
                                            Fuente Markdown
                                        </span>
                                        <Textarea
                                            ref={textareaRef}
                                            aria-label="Contenido Markdown"
                                            className="min-h-[28rem] resize-y font-mono text-xs leading-relaxed"
                                            value={data.contenido}
                                            onChange={handleEditorChange}
                                            onKeyDown={handleEditorKeyDown}
                                            spellCheck={false}
                                        />
                                    </div>
                                )}

                                {(viewMode === 'preview' || viewMode === 'split') && (
                                    <div
                                        className={cn(
                                            'flex flex-col gap-1.5',
                                            viewMode === 'split' && 'hidden lg:flex',
                                        )}
                                    >
                                        <span className="text-xs font-medium text-muted-foreground">
                                            Previsualización en vivo
                                        </span>
                                        <div className="h-full min-h-[28rem] max-h-[42rem] overflow-y-auto rounded-md border border-border bg-background/60 p-5">
                                            <MarkdownPreview content={data.contenido} />
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                <FieldError message={errors.contenido} />
                                <div className="ml-auto flex items-center gap-2">
                                    <Badge variant="outline">{metrics.lines} líneas</Badge>
                                    <Badge variant="outline">{metrics.words} palabras</Badge>
                                    <Badge variant="secondary">{metrics.kb} KB</Badge>
                                </div>
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="mensaje_commit">Mensaje descriptivo para el commit Git (opcional)</Label>
                                <Input
                                    id="mensaje_commit"
                                    placeholder="Ej. documentar contrato de autenticación y códigos 422"
                                    value={data.mensaje_commit}
                                    onChange={(e) => setData('mensaje_commit', e.target.value)}
                                />
                                <FieldError message={errors.mensaje_commit} />
                            </div>
                        </CardContent>

                        <CardFooter className="flex items-center justify-between border-t border-border pt-4">
                            <span className="text-xs text-muted-foreground">
                                Los agentes IA verán este cambio inmediatamente vía MCP.
                            </span>
                            <Button type="submit" disabled={processing}>
                                <Save className="size-4" />
                                {processing ? 'Sincronizando...' : 'Guardar en SSOT'}
                            </Button>
                        </CardFooter>
                    </Card>
                </form>
            )}
        </AppLayout>
    );
}
