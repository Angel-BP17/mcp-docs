import React, { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    Check,
    Copy,
    ExternalLink,
    FilePlus2,
    FileText,
    FolderKanban,
    FolderPlus,
    HardDrive,
    KeyRound,
    Pencil,
    Plus,
    Terminal,
    Trash2,
    Users,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { cn, route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

function formatBytes(bytes) {
    if (!bytes || bytes < 1024) {
        return `${bytes || 0} B`;
    }
    if (bytes < 1048576) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / 1048576).toFixed(2)} MB`;
}

export default function Dashboard({ stats, recent_documents = [], tokens = [] }) {
    const { auth, flash, ssot_meta } = usePage().props;
    const isAdmin = Boolean(auth?.user?.is_admin);
    const endpoint = ssot_meta?.mcp_endpoint || 'http://localhost:8000/mcp/ssot';
    const freshToken = flash?.new_token || null;

    const [copiedEndpoint, setCopiedEndpoint] = useState(false);
    const [copiedSnippet, setCopiedSnippet] = useState(null);
    const [includeLiveToken, setIncludeLiveToken] = useState(false);

    const tokenForm = useForm({
        name: '',
    });

    const handleCreateToken = (e) => {
        e.preventDefault();
        tokenForm.post(route('mcp-tokens.store'), {
            preserveScroll: true,
            onSuccess: () => tokenForm.reset('name'),
        });
    };

    const copyText = async (text, setter, value = true) => {
        await navigator.clipboard.writeText(text);
        setter(value);
        setTimeout(() => setter(value === true ? false : null), 2200);
    };

    const snippets = useMemo(() => {
        const hasLiveToken = Boolean(includeLiveToken && freshToken);
        const cursorToken = hasLiveToken ? freshToken : '${env:SSOT_MCP_TOKEN}';
        const claudeToken = hasLiveToken ? freshToken : '${SSOT_MCP_TOKEN}';
        const antigravityToken = hasLiveToken ? freshToken : '${SSOT_MCP_TOKEN}';

        const codexSnippet = hasLiveToken
            ? `[mcp_servers.ssot_docs]\nurl = "${endpoint}"\n\n[mcp_servers.ssot_docs.http_headers]\n"Authorization" = "Bearer ${freshToken}"`
            : `[mcp_servers.ssot_docs]\nurl = "${endpoint}"\nbearer_token_env_var = "SSOT_MCP_TOKEN"`;

        return {
            cursor: JSON.stringify(
                {
                    mcpServers: {
                        'ssot-docs': {
                            url: endpoint,
                            headers: {
                                Authorization: `Bearer ${cursorToken}`,
                            },
                        },
                    },
                },
                null,
                2,
            ),
            claudeJson: JSON.stringify(
                {
                    mcpServers: {
                        'ssot-docs': {
                            type: 'http',
                            url: endpoint,
                            headers: {
                                Authorization: `Bearer ${claudeToken}`,
                            },
                        },
                    },
                },
                null,
                2,
            ),
            claudeCli: `claude mcp add --transport http ssot-docs ${endpoint} \\\n  --header "Authorization: Bearer ${claudeToken}"`,
            antigravity: JSON.stringify(
                {
                    mcpServers: {
                        'ssot-docs': {
                            serverUrl: endpoint,
                            headers: {
                                Authorization: `Bearer ${antigravityToken}`,
                            },
                        },
                    },
                },
                null,
                2,
            ),
            codex: codexSnippet,
        };
    }, [endpoint, freshToken, includeLiveToken]);

    const kpis = [
        {
            label: 'Proyectos SSOT',
            value: stats?.total_proyectos ?? 0,
            hint: 'Espacios de documentación activos',
            icon: FolderKanban,
            href: route('proyectos.index'),
            tone: 'bg-primary/14 text-primary ring-1 ring-primary/25',
            hoverBorder: 'group-hover:border-primary/50',
        },
        {
            label: 'Archivos del Contexto',
            value: stats?.total_archivos ?? 0,
            hint: 'Expuestos vía recurso ssot://',
            icon: FileText,
            href: route('archivos.index'),
            tone: 'bg-info/14 text-info ring-1 ring-info/25',
            hoverBorder: 'group-hover:border-info/50',
        },
        {
            label: 'Volumen Documental',
            value: formatBytes(stats?.tamano_total_bytes ?? 0),
            hint: ssot_meta?.git_enabled
                ? `Git Sync activo (${ssot_meta?.git_branch || 'main'})`
                : 'Almacenamiento local persistente',
            icon: HardDrive,
            href: route('archivos.index'),
            tone: 'bg-success/14 text-success ring-1 ring-success/25',
            hoverBorder: 'group-hover:border-success/50',
        },
        isAdmin
            ? {
                  label: 'Usuarios del Sistema',
                  value: stats?.total_usuarios ?? 0,
                  hint: 'Gestionar usuarios y roles',
                  icon: Users,
                  href: route('usuarios.index'),
                  tone: 'bg-warning/16 text-warning ring-1 ring-warning/30',
                  hoverBorder: 'group-hover:border-warning/50',
              }
            : {
                  label: 'Mis Tokens MCP',
                  value: tokens.length,
                  hint: 'Activos para Cursor, Claude, Antigravity o Codex',
                  icon: KeyRound,
                  href: null,
                  tone: 'bg-warning/16 text-warning ring-1 ring-warning/30',
                  hoverBorder: '',
              },
    ];

    return (
        <AppLayout
            title="Dashboard SSOT"
            subtitle="Centro de control del servidor MCP remoto y documentación Markdown multi-aplicación"
            actions={
                <div className="flex items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('proyectos.create')}>
                            <FolderPlus className="size-4" />
                            <span className="hidden sm:inline">Nuevo Proyecto</span>
                        </Link>
                    </Button>
                    <Button asChild size="sm">
                        <Link href={route('archivos.create')}>
                            <FilePlus2 className="size-4" />
                            <span className="hidden sm:inline">Nuevo Archivo .md</span>
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title="Dashboard" />

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {kpis.map((kpi) => {
                    const Icon = kpi.icon;
                    const cardInner = (
                        <Card
                            className={cn(
                                'h-full transition-all',
                                kpi.href && `group-hover:shadow-sm ${kpi.hoverBorder}`,
                            )}
                        >
                            <CardContent className="flex flex-col justify-between gap-3 p-5">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex flex-col gap-1">
                                        <span className="text-xs font-medium text-muted-foreground">{kpi.label}</span>
                                        <span className="text-2xl font-bold tracking-tight text-foreground">
                                            {kpi.value}
                                        </span>
                                    </div>
                                    <div
                                        className={cn(
                                            'flex size-10 shrink-0 items-center justify-center rounded-xl',
                                            kpi.tone,
                                        )}
                                    >
                                        <Icon className="size-5" />
                                    </div>
                                </div>
                                <div className="flex items-center justify-between text-xs text-muted-foreground">
                                    <span className="truncate">{kpi.hint}</span>
                                    {kpi.href && (
                                        <ArrowUpRight className="size-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100 text-primary" />
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    );

                    return kpi.href ? (
                        <Link key={kpi.label} href={kpi.href} className="group block">
                            {cardInner}
                        </Link>
                    ) : (
                        <div key={kpi.label}>{cardInner}</div>
                    );
                })}
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <Card className="lg:col-span-7">
                    <CardHeader className="flex flex-row items-center justify-between gap-2">
                        <div>
                            <CardTitle>Archivos del Contexto Recientes</CardTitle>
                            <CardDescription>
                                Últimos documentos Markdown creados o actualizados desde la web o vía agentes IA.
                            </CardDescription>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link href={route('archivos.index')}>Ver todos</Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {recent_documents.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border py-12 text-center">
                                <FileText className="size-8 text-muted-foreground" />
                                <div className="flex flex-col gap-1">
                                    <p className="text-sm font-medium text-foreground">Aún no hay documentos Markdown</p>
                                    <p className="text-xs text-muted-foreground">
                                        Crea un proyecto con plantillas base para inicializar tu Fuente de la Verdad.
                                    </p>
                                </div>
                                <Button asChild size="sm">
                                    <Link href={route('proyectos.create')}>Crear primer proyecto</Link>
                                </Button>
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Documento / URI MCP</TableHead>
                                        <TableHead className="hidden sm:table-cell">Tamaño</TableHead>
                                        <TableHead className="text-right">Acciones</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recent_documents.map((doc) => {
                                        const params = { proyecto: doc.proyecto, archivo: doc.archivo };
                                        return (
                                            <TableRow key={doc.ruta_relativa}>
                                                <TableCell>
                                                    <div className="flex flex-col gap-0.5">
                                                        <Link
                                                            href={route('archivos.show', params)}
                                                            className="font-medium text-foreground transition-colors hover:text-primary"
                                                        >
                                                            {doc.archivo}
                                                        </Link>
                                                        <span className="font-mono text-xs text-muted-foreground">
                                                            {doc.uri_recurso}
                                                        </span>
                                                    </div>
                                                </TableCell>
                                                <TableCell className="hidden sm:table-cell">
                                                    <Badge variant="outline">{doc.tamano_legible}</Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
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
                                                        <Button asChild variant="ghost" size="sm">
                                                            <Link href={route('archivos.show', params)}>
                                                                Abrir
                                                                <ExternalLink className="size-3.5" />
                                                            </Link>
                                                        </Button>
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

                <div className="flex flex-col gap-6 lg:col-span-5">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2">
                                <Terminal className="size-4 text-primary" />
                                Conectar Cliente IA (MCP)
                            </CardTitle>
                            <CardDescription>
                                Copia la configuración lista para tus repositorios Backend, Web o Móvil.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <div className="flex items-center justify-between gap-2 rounded-lg border border-border bg-muted/50 px-3 py-2">
                                <code className="truncate font-mono text-xs font-semibold text-foreground">
                                    {endpoint}
                                </code>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => copyText(endpoint, setCopiedEndpoint)}
                                >
                                    {copiedEndpoint ? (
                                        <Check className="size-3.5 text-success" />
                                    ) : (
                                        <Copy className="size-3.5" />
                                    )}
                                    {copiedEndpoint ? 'Copiada' : 'URL'}
                                </Button>
                            </div>

                            {freshToken && (
                                <label className="flex cursor-pointer items-center gap-2 rounded-lg border border-primary/30 bg-primary/8 px-3 py-2 text-xs text-foreground select-none">
                                    <input
                                        type="checkbox"
                                        className="size-3.5 accent-primary"
                                        checked={includeLiveToken}
                                        onChange={(e) => setIncludeLiveToken(e.target.checked)}
                                    />
                                    <span>Incluir el token recién emitido en el snippet a copiar</span>
                                </label>
                            )}

                            <Tabs defaultValue="cursor">
                                <TabsList className="flex h-auto w-full flex-wrap justify-start gap-1 p-1">
                                    <TabsTrigger value="cursor" className="text-xs">
                                        Cursor
                                    </TabsTrigger>
                                    <TabsTrigger value="claude-json" className="text-xs">
                                        Claude JSON
                                    </TabsTrigger>
                                    <TabsTrigger value="claude-cli" className="text-xs">
                                        Claude CLI
                                    </TabsTrigger>
                                    <TabsTrigger value="antigravity" className="text-xs">
                                        Antigravity
                                    </TabsTrigger>
                                    <TabsTrigger value="codex" className="text-xs">
                                        Codex
                                    </TabsTrigger>
                                </TabsList>

                                {[
                                    { key: 'cursor', file: '.cursor/mcp.json', code: snippets.cursor },
                                    { key: 'claude-json', file: '.mcp.json', code: snippets.claudeJson },
                                    { key: 'claude-cli', file: 'Terminal', code: snippets.claudeCli },
                                    {
                                        key: 'antigravity',
                                        file: '.agents/mcp_config.json',
                                        code: snippets.antigravity,
                                    },
                                    { key: 'codex', file: '.codex/config.toml', code: snippets.codex },
                                ].map((tab) => (
                                    <TabsContent key={tab.key} value={tab.key}>
                                        <div className="overflow-hidden rounded-lg border border-border bg-muted/45">
                                            <div className="flex items-center justify-between border-b border-border bg-muted/80 px-3 py-1.5">
                                                <span className="font-mono text-[11px] text-muted-foreground">
                                                    {tab.file}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => copyText(tab.code, setCopiedSnippet, tab.key)}
                                                    className="inline-flex cursor-pointer items-center gap-1 rounded px-2 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-card hover:text-foreground"
                                                >
                                                    {copiedSnippet === tab.key ? (
                                                        <Check className="size-3 text-success" />
                                                    ) : (
                                                        <Copy className="size-3" />
                                                    )}
                                                    {copiedSnippet === tab.key ? 'Copiado' : 'Copiar'}
                                                </button>
                                            </div>
                                            <pre className="overflow-x-auto p-3 font-mono text-[11px] leading-relaxed text-foreground">
                                                <code>{tab.code}</code>
                                            </pre>
                                        </div>
                                    </TabsContent>
                                ))}
                            </Tabs>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2 pb-3">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <KeyRound className="size-4 text-primary" />
                                    Tokens Bearer Sanctum ({tokens.length})
                                </CardTitle>
                                <CardDescription>
                                    Emite un token distinto por repositorio o dispositivo para revocación granular.
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href={route('mcp-tokens.index')}>Guía por IDE</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <form onSubmit={handleCreateToken} className="flex flex-col gap-2">
                                <Label htmlFor="token_name" className="sr-only">
                                    Nombre del nuevo token MCP
                                </Label>
                                <div className="flex gap-2">
                                    <Input
                                        id="token_name"
                                        placeholder="Ej. cursor-frontend, claude-api..."
                                        value={tokenForm.data.name}
                                        onChange={(e) => tokenForm.setData('name', e.target.value)}
                                        required
                                    />
                                    <Button type="submit" disabled={tokenForm.processing}>
                                        <Plus className="size-4" />
                                        Emitir
                                    </Button>
                                </div>
                                {tokenForm.errors.name && (
                                    <p className="text-xs font-medium text-destructive">{tokenForm.errors.name}</p>
                                )}
                            </form>

                            {tokens.length === 0 ? (
                                <p className="rounded-lg border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                                    Aún no has emitido tokens MCP desde tu cuenta.
                                </p>
                            ) : (
                                <div className="flex flex-col gap-2">
                                    {tokens.map((token) => (
                                        <div
                                            key={token.id}
                                            className="flex items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {token.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {token.last_used_at
                                                        ? `Último uso: ${new Date(token.last_used_at).toLocaleDateString()}`
                                                        : 'Sin uso registrado aún'}
                                                </p>
                                            </div>
                                            <ConfirmDeleteDialog
                                                title="¿Revocar token MCP?"
                                                description={`Los clientes IA que utilicen el token "${token.name}" perderán acceso inmediatamente.`}
                                                confirmLabel="Revocar token"
                                                onConfirm={() =>
                                                    router.delete(route('mcp-tokens.destroy', token.id), {
                                                        preserveScroll: true,
                                                    })
                                                }
                                                trigger={
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Revocar token ${token.name}`}
                                                        title="Revocar token"
                                                    >
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </Button>
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
