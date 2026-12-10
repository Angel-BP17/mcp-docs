import React, { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Check,
    Copy,
    KeyRound,
    Plus,
    ShieldCheck,
    Sparkles,
    Terminal,
    Trash2,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { route } from '@/lib/utils';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

export default function TokensIndex({ tokens = [] }) {
    const { flash, ssot_meta } = usePage().props;
    const endpoint = ssot_meta?.mcp_endpoint || 'http://localhost:8000/mcp/ssot';
    const freshToken = flash?.new_token || null;

    const [copiedKey, setCopiedKey] = useState(null);
    const [includeLiveToken, setIncludeLiveToken] = useState(Boolean(freshToken));

    const tokenForm = useForm({
        name: '',
        aplicacion: '',
    });

    const handleCreateToken = (e) => {
        e.preventDefault();
        tokenForm.post(route('mcp-tokens.store'), {
            preserveScroll: true,
            onSuccess: () => {
                tokenForm.reset('name', 'aplicacion');
                setIncludeLiveToken(true);
            },
        });
    };

    const copyText = async (text, key) => {
        await navigator.clipboard.writeText(text);
        setCopiedKey(key);
        setTimeout(() => setCopiedKey(null), 2200);
    };

    const ideGuides = useMemo(() => {
        const hasLiveToken = Boolean(includeLiveToken && freshToken);
        const rawToken = hasLiveToken ? freshToken : 'TU_TOKEN_MCP_AQUI';
        const envCursorToken = hasLiveToken ? freshToken : '${env:SSOT_MCP_TOKEN}';

        const antigravityConfig = JSON.stringify(
            {
                mcpServers: {
                    'mcp-docs': {
                        url: endpoint,
                        headers: {
                            Authorization: `Bearer ${rawToken}`,
                        },
                    },
                },
            },
            null,
            2,
        );

        const antigravityPrompt = `Configura este proyecto para conectarse y usar automáticamente el servidor MCP "mcp-docs" como Fuente Única de la Verdad (SSOT):

1. En mi archivo global ~/.gemini/config/mcp_config.json (sin borrar los servidores existentes), agrega el servidor "mcp-docs" con:
   - url: ${endpoint}
   - headers: { "Authorization": "Bearer ${rawToken}" }

2. En el archivo AGENTS.md de la raíz del proyecto (créalo si no existe, sin borrar reglas previas), agrega una sección "Documentación SSOT (MCP)" que indique:
   - Antes de planificar o implementar cambios en arquitectura, modelos, APIs o flujos principales, consulta primero los documentos del proyecto en el servidor MCP "mcp-docs" (respetando la organización por subcarpetas como backend/, frontend/, etc.).
   - Si necesitas saber qué cambió recientemente en un contrato o documento, revisa su historial y diffs con \`historial-documento\`.
   - Al finalizar cambios relevantes, actualiza o crea el archivo Markdown correspondiente con \`guardar-documento\` (incluyendo un \`mensaje_commit\` descriptivo) manteniendo la documentación sincronizada.
   - Si tienes dudas sobre cómo funciona otra aplicación del proyecto, envía una consulta con \`preguntar-a-agente\` y revisa dudas pendientes con \`listar-consultas-agentes\`.

3. Crea la skill .agents/skills/ssot-mcp/SKILL.md con instrucciones claras para aprovechar todas las capacidades de "mcp-docs":
   - Descubrimiento: usar \`listar-proyectos-y-docs\` y \`buscar-en-docs\` respetando la estructura de subcarpetas (\`carpeta/archivo.md\`) antes de crear documentos duplicados.
   - Lectura: usar \`leer-documento\` (o \`ssot://{proyecto}/{archivo}\`) sobre los archivos relevantes.
   - Comunicación entre agentes: usar \`listar-consultas-agentes\` al iniciar tareas para ver dudas abiertas de otras apps, \`preguntar-a-agente\` cuando falte contexto de otro repositorio y \`responder-consulta-agente\` para contestar y resolver hilos.
   - Auditoría de cambios y reversión: usar \`historial-documento\` (para listar commits o inspeccionar el diff de un commit concreto) y \`restaurar-documento\` si hace falta revertir un documento a una versión anterior.
   - Escritura organizada: usar \`guardar-documento\` (modo \`reemplazar\` o \`anexar\`, con \`mensaje_commit\`), ubicando nuevos documentos en la subcarpeta adecuada por capa o dominio.`;

        const cursorConfig = JSON.stringify(
            {
                mcpServers: {
                    'mcp-docs': {
                        url: endpoint,
                        headers: {
                            Authorization: `Bearer ${envCursorToken}`,
                        },
                    },
                },
            },
            null,
            2,
        );

        const claudeJson = JSON.stringify(
            {
                mcpServers: {
                    'mcp-docs': {
                        type: 'http',
                        url: endpoint,
                        headers: {
                            Authorization: `Bearer ${rawToken}`,
                        },
                    },
                },
            },
            null,
            2,
        );

        const claudeCli = `claude mcp add --transport http mcp-docs ${endpoint} \\\n  --header "Authorization: Bearer ${rawToken}"`;

        const vscodeConfig = JSON.stringify(
            {
                servers: {
                    'mcp-docs': {
                        type: 'http',
                        url: endpoint,
                        headers: {
                            Authorization: `Bearer ${rawToken}`,
                        },
                    },
                },
            },
            null,
            2,
        );

        const windsurfConfig = JSON.stringify(
            {
                mcpServers: {
                    'mcp-docs': {
                        serverUrl: endpoint,
                        headers: {
                            Authorization: `Bearer ${rawToken}`,
                        },
                    },
                },
            },
            null,
            2,
        );

        const codexConfig = hasLiveToken
            ? `[mcp_servers.mcp_docs]\nurl = "${endpoint}"\n\n[mcp_servers.mcp_docs.http_headers]\n"Authorization" = "Bearer ${freshToken}"`
            : `[mcp_servers.mcp_docs]\nurl = "${endpoint}"\nbearer_token_env_var = "SSOT_MCP_TOKEN"`;

        return [
            {
                key: 'antigravity',
                name: 'Antigravity',
                badge: 'Streamable HTTP',
                file: '~/.gemini/config/mcp_config.json',
                steps: [
                    'Emite un Token MCP arriba y activa la casilla para incluirlo en el bloque (o cópialo manualmente).',
                    'Abre tu archivo global ~/.gemini/config/mcp_config.json (en Windows: C:\\Users\\<TuUsuario>\\.gemini\\config\\mcp_config.json).',
                    'Pega la configuración bajo mcpServers y guarda el archivo.',
                    'Abre una nueva conversación en Antigravity para que descubra automáticamente las herramientas.',
                ],
                code: antigravityConfig,
                prompt: antigravityPrompt,
            },
            {
                key: 'cursor',
                name: 'Cursor',
                badge: 'MCP JSON',
                file: '.cursor/mcp.json',
                steps: [
                    'Crea o abre .cursor/mcp.json en la raíz de tu proyecto (o ~/.cursor/mcp.json para uso global).',
                    'Pega el bloque JSON y define la variable SSOT_MCP_TOKEN o incluye el token directo.',
                    'Ve a Cursor Settings → Features → MCP y pulsa Refresh para verificar el estado en verde.',
                ],
                code: cursorConfig,
            },
            {
                key: 'claude',
                name: 'Claude Code',
                badge: 'HTTP / CLI',
                file: 'Terminal o .mcp.json',
                steps: [
                    'Ejecuta el comando de terminal en la carpeta de tu proyecto para registrarlo al instante.',
                    'Si prefieres compartir la estructura con tu equipo sin exponer tu token, usa .mcp.json en la raíz del repo.',
                    'Ejecuta /mcp dentro de Claude Code para confirmar que mcp-docs aparece conectado.',
                ],
                code: `${claudeCli}\n\n# Alternativa en .mcp.json:\n${claudeJson}`,
            },
            {
                key: 'vscode',
                name: 'VS Code',
                badge: 'Copilot MCP',
                file: '.vscode/mcp.json',
                steps: [
                    'Crea el archivo .vscode/mcp.json dentro de tu workspace (o agrégalo en tu configuración de usuario).',
                    'Asegúrate de usar la clave raíz "servers" con "type": "http".',
                    'Haz clic en "Start" sobre el servidor en el archivo o abre el panel de herramientas del chat de Copilot.',
                ],
                code: vscodeConfig,
            },
            {
                key: 'windsurf',
                name: 'Windsurf',
                badge: 'MCP Config',
                file: '~/.codeium/windsurf/mcp_config.json',
                steps: [
                    'Abre Cascade → MCP Servers → View raw config (~/.codeium/windsurf/mcp_config.json).',
                    'Agrega la entrada "mcp-docs" bajo mcpServers usando serverUrl y el header Authorization.',
                    'Guarda y recarga los servidores MCP desde el botón Refresh de Cascade.',
                ],
                code: windsurfConfig,
            },
            {
                key: 'codex',
                name: 'Codex CLI',
                badge: 'TOML',
                file: '.codex/config.toml',
                steps: [
                    'Abre ~/.codex/config.toml o .codex/config.toml en tu proyecto.',
                    'Agrega la sección [mcp_servers.mcp_docs] con la URL remota y tu token (o bearer_token_env_var).',
                    'Reinicia Codex CLI para que cargue las herramientas del servidor.',
                ],
                code: codexConfig,
            },
        ];
    }, [endpoint, freshToken, includeLiveToken]);

    return (
        <AppLayout
            title="Tokens MCP"
            subtitle="Emite credenciales Bearer Sanctum y conecta tus agentes e IDEs al servidor SSOT."
            breadcrumbs={[{ label: 'Tokens MCP' }]}
        >
            <Head title="Tokens MCP" />

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
                <div className="flex flex-col gap-6 xl:col-span-5">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2">
                                <KeyRound className="size-4 text-primary" />
                                Emitir nuevo Token MCP
                            </CardTitle>
                            <CardDescription>
                                Crea un token distinto por IDE o repositorio para poder revocarlo de forma granular.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <form onSubmit={handleCreateToken} className="flex flex-col gap-3">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="token_name">Nombre identificador</Label>
                                    <Input
                                        id="token_name"
                                        placeholder="Ej. antigravity-pc, cursor-backend..."
                                        value={tokenForm.data.name}
                                        onChange={(e) => tokenForm.setData('name', e.target.value)}
                                        required
                                    />
                                    {tokenForm.errors.name && (
                                        <p className="text-xs font-medium text-destructive">{tokenForm.errors.name}</p>
                                    )}
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="token_aplicacion">Aplicación / Rol del agente (opcional)</Label>
                                    <div className="flex gap-2">
                                        <Input
                                            id="token_aplicacion"
                                            placeholder="Ej. Backend API, Frontend Web, App Móvil..."
                                            value={tokenForm.data.aplicacion}
                                            onChange={(e) => tokenForm.setData('aplicacion', e.target.value)}
                                        />
                                        <Button type="submit" disabled={tokenForm.processing}>
                                            <Plus className="size-4" />
                                            Emitir
                                        </Button>
                                    </div>
                                    <p className="text-[11px] text-muted-foreground">
                                        Se usará como identidad estable del agente en el Chat de Agentes aunque rotes el token.
                                    </p>
                                    {tokenForm.errors.aplicacion && (
                                        <p className="text-xs font-medium text-destructive">
                                            {tokenForm.errors.aplicacion}
                                        </p>
                                    )}
                                </div>
                            </form>

                            {freshToken && (
                                <Alert className="border-primary/40 bg-primary/8">
                                    <ShieldCheck className="size-4 text-primary" />
                                    <AlertTitle>Token recién emitido (guárdalo ahora)</AlertTitle>
                                    <AlertDescription className="mt-2 flex flex-col gap-2">
                                        <div className="flex items-center justify-between gap-2 rounded-md border border-border bg-card px-2.5 py-1.5">
                                            <code className="truncate font-mono text-xs text-foreground">
                                                {freshToken}
                                            </code>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => copyText(freshToken, 'fresh-token')}
                                            >
                                                {copiedKey === 'fresh-token' ? (
                                                    <Check className="size-3.5 text-success" />
                                                ) : (
                                                    <Copy className="size-3.5" />
                                                )}
                                                {copiedKey === 'fresh-token' ? 'Copiado' : 'Copiar'}
                                            </Button>
                                        </div>
                                        <label className="flex cursor-pointer items-center gap-2 text-xs text-foreground select-none">
                                            <input
                                                type="checkbox"
                                                className="size-3.5 accent-primary"
                                                checked={includeLiveToken}
                                                onChange={(e) => setIncludeLiveToken(e.target.checked)}
                                            />
                                            <span>Incluir este token automáticamente en los snippets de cada IDE</span>
                                        </label>
                                    </AlertDescription>
                                </Alert>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center justify-between gap-2">
                                <span>Tokens activos</span>
                                <Badge variant="secondary">{tokens.length}</Badge>
                            </CardTitle>
                            <CardDescription>
                                Cada token hereda tus permisos sobre proyectos propios y compartidos.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {tokens.length === 0 ? (
                                <div className="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                                    Aún no has emitido ningún token MCP desde tu cuenta.
                                </div>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Nombre</TableHead>
                                            <TableHead>Último uso</TableHead>
                                            <TableHead className="text-right">Acción</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {tokens.map((token) => (
                                            <TableRow key={token.id}>
                                                <TableCell>
                                                    <div className="flex flex-col gap-0.5">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-medium text-foreground">
                                                                {token.name}
                                                            </span>
                                                            {token.aplicacion && (
                                                                <Badge variant="outline" className="text-[10px]">
                                                                    {token.aplicacion}
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        {token.created_at && (
                                                            <span className="text-[11px] text-muted-foreground">
                                                                Creado: {new Date(token.created_at).toLocaleDateString()}
                                                            </span>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {token.last_used_at
                                                        ? new Date(token.last_used_at).toLocaleDateString()
                                                        : 'Sin uso'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <ConfirmDeleteDialog
                                                        title="¿Revocar token MCP?"
                                                        description={`Los agentes o IDEs que utilicen el token "${token.name}" perderán acceso inmediatamente.`}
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
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="xl:col-span-7">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2">
                            <BookOpen className="size-4 text-primary" />
                            Cómo conectar cada IDE o Agente IA
                        </CardTitle>
                        <CardDescription>
                            Selecciona tu editor para ver los pasos exactos y la configuración lista para copiar.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <div className="flex items-center justify-between gap-2 rounded-lg border border-border bg-muted/50 px-3 py-2">
                            <div className="flex min-w-0 items-center gap-2">
                                <Terminal className="size-4 shrink-0 text-primary" />
                                <code className="truncate font-mono text-xs font-semibold text-foreground">
                                    {endpoint}
                                </code>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => copyText(endpoint, 'endpoint')}
                            >
                                {copiedKey === 'endpoint' ? (
                                    <Check className="size-3.5 text-success" />
                                ) : (
                                    <Copy className="size-3.5" />
                                )}
                                {copiedKey === 'endpoint' ? 'Copiada' : 'Copiar URL'}
                            </Button>
                        </div>

                        <Tabs defaultValue="antigravity">
                            <TabsList className="flex h-auto w-full flex-wrap justify-start gap-1 p-1">
                                {ideGuides.map((guide) => (
                                    <TabsTrigger key={guide.key} value={guide.key} className="text-xs">
                                        {guide.name}
                                    </TabsTrigger>
                                ))}
                            </TabsList>

                            {ideGuides.map((guide) => (
                                <TabsContent key={guide.key} value={guide.key} className="mt-4 flex flex-col gap-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border/80 bg-muted/30 px-3.5 py-2.5">
                                        <div className="flex items-center gap-2">
                                            <span className="text-sm font-semibold text-foreground">{guide.name}</span>
                                            <Badge variant="outline" className="text-[11px]">
                                                {guide.badge}
                                            </Badge>
                                        </div>
                                        <code className="font-mono text-xs text-muted-foreground">{guide.file}</code>
                                    </div>

                                    <ol className="list-decimal space-y-1.5 pl-5 text-xs leading-relaxed text-muted-foreground">
                                        {guide.steps.map((step, index) => (
                                            <li key={index}>{step}</li>
                                        ))}
                                    </ol>

                                    <div className="overflow-hidden rounded-lg border border-border bg-muted/45">
                                        <div className="flex items-center justify-between border-b border-border bg-muted/80 px-3 py-1.5">
                                            <span className="font-mono text-[11px] text-muted-foreground">
                                                {guide.file}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => copyText(guide.code, `code-${guide.key}`)}
                                                className="inline-flex cursor-pointer items-center gap-1 rounded px-2 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-card hover:text-foreground"
                                            >
                                                {copiedKey === `code-${guide.key}` ? (
                                                    <Check className="size-3 text-success" />
                                                ) : (
                                                    <Copy className="size-3" />
                                                )}
                                                {copiedKey === `code-${guide.key}` ? 'Copiado' : 'Copiar configuración'}
                                            </button>
                                        </div>
                                        <pre className="overflow-x-auto p-3 font-mono text-[11px] leading-relaxed text-foreground">
                                            <code>{guide.code}</code>
                                        </pre>
                                    </div>

                                    {guide.prompt && (
                                        <div className="overflow-hidden rounded-lg border border-primary/30 bg-primary/5">
                                            <div className="flex items-center justify-between border-b border-primary/20 bg-primary/10 px-3 py-1.5">
                                                <span className="flex items-center gap-1.5 text-[11px] font-medium text-primary">
                                                    <Sparkles className="size-3.5" />
                                                    Prompt listo para que el agente lo configure por ti
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => copyText(guide.prompt, `prompt-${guide.key}`)}
                                                    className="inline-flex cursor-pointer items-center gap-1 rounded px-2 py-0.5 text-[11px] font-medium text-primary transition-colors hover:bg-primary/15"
                                                >
                                                    {copiedKey === `prompt-${guide.key}` ? (
                                                        <Check className="size-3 text-success" />
                                                    ) : (
                                                        <Copy className="size-3" />
                                                    )}
                                                    {copiedKey === `prompt-${guide.key}` ? 'Copiado' : 'Copiar prompt'}
                                                </button>
                                            </div>
                                            <pre className="overflow-x-auto whitespace-pre-wrap p-3 font-mono text-[11px] leading-relaxed text-foreground">
                                                <code>{guide.prompt}</code>
                                            </pre>
                                        </div>
                                    )}
                                </TabsContent>
                            ))}
                        </Tabs>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
