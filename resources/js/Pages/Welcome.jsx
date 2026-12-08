import React, { useEffect, useRef, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Bot,
    FileCode2,
    GitBranch,
    Layers,
    LayoutDashboard,
    Lock,
    LogIn,
    Moon,
    Radio,
    Search,
    ShieldCheck,
    Sparkles,
    Sun,
    Terminal,
    UserPlus,
} from 'lucide-react';
import { useTheme } from '@/lib/theme';
import { cn, route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

function Reveal({ children, className, delay = 0 }) {
    const ref = useRef(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        const el = ref.current;
        if (!el || typeof IntersectionObserver === 'undefined') {
            setVisible(true);
            return undefined;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setVisible(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.12 },
        );

        observer.observe(el);

        return () => observer.disconnect();
    }, []);

    return (
        <div
            ref={ref}
            style={visible && delay > 0 ? { animationDelay: `${delay}ms` } : undefined}
            className={cn(visible ? 'animate-fade-up' : 'opacity-0', className)}
        >
            {children}
        </div>
    );
}

const FEATURES = [
    {
        title: 'Contratos Multi-Repositorio',
        description:
            'Mantén alineados Backend API, Frontend Web, App Móvil y Cliente de Escritorio desde una sola Fuente de la Verdad.',
        icon: Layers,
        tone: 'bg-primary/14 text-primary ring-1 ring-primary/25',
    },
    {
        title: 'Primitivas MCP Nativas',
        description:
            'Expone herramientas de búsqueda, lectura y escritura junto con recursos ssot:// y prompts reutilizables vía HTTP/SSE.',
        icon: Bot,
        tone: 'bg-info/14 text-info ring-1 ring-info/25',
    },
    {
        title: 'Versionado Automático en Git',
        description:
            'Cada documento creado, actualizado o eliminado genera commits descriptivos y sincronización automática con tu repositorio privado.',
        icon: GitBranch,
        tone: 'bg-success/14 text-success ring-1 ring-success/25',
    },
    {
        title: 'Aislamiento y Roles Granulares',
        description:
            'Control de acceso basado en roles y membresías por proyecto: cada equipo accede únicamente a su documentación autorizada.',
        icon: ShieldCheck,
        tone: 'bg-warning/16 text-warning ring-1 ring-warning/30',
    },
    {
        title: 'Markdown Studio + Búsqueda Rápida',
        description:
            'Editor con vista dividida en tiempo real, tablas GFM, tabla de contenidos lateral e índice híbrido optimizado para consultas.',
        icon: Search,
        tone: 'bg-info/14 text-info ring-1 ring-info/25',
    },
    {
        title: 'Autenticación Bearer Sanctum',
        description:
            'Tokens individuales por cliente o repositorio con cifrado SHA-256 y revocación inmediata desde el Dashboard.',
        icon: Lock,
        tone: 'bg-destructive/12 text-destructive ring-1 ring-destructive/25',
    },
];

const CLIENTS = [
    { name: 'Cursor', config: '.cursor/mcp.json', badge: 'HTTP / SSE' },
    { name: 'Claude Code', config: '.mcp.json / CLI', badge: 'HTTP Transport' },
    { name: 'Google Antigravity', config: '.agents/mcp_config.json', badge: 'serverUrl' },
    { name: 'OpenAI Codex', config: '.codex/config.toml', badge: 'Bearer Env' },
];

const WORKFLOW_STEPS = [
    {
        step: '01',
        title: 'Crea el proyecto SSOT',
        description:
            'Define tu proyecto y genera los documentos fundacionales (arquitectura, contratos, modelos y reglas).',
        tag: 'inicializar-proyecto-ssot',
        tone: 'bg-primary/14 text-primary ring-1 ring-primary/25',
    },
    {
        step: '02',
        title: 'Backend publica cambios',
        description:
            'Al modificar endpoints o esquemas, el agente actualiza api-contratos.md directamente vía MCP o desde el editor.',
        tag: 'guardar-documento',
        tone: 'bg-info/14 text-info ring-1 ring-info/25',
    },
    {
        step: '03',
        title: 'Git + Índice al instante',
        description:
            'Cada cambio se versiona automáticamente con commit descriptivo y queda indexado para búsqueda rápida.',
        tag: 'Git Sync + FTS',
        tone: 'bg-success/14 text-success ring-1 ring-success/25',
    },
    {
        step: '04',
        title: 'Clientes sincronizados',
        description:
            'Frontend, App Móvil y Escritorio leen el contrato vigente antes de generar o adaptar código cliente.',
        tag: 'ssot://{proyecto}/{archivo}',
        tone: 'bg-warning/16 text-warning ring-1 ring-warning/30',
    },
];

export default function Welcome() {
    const { auth } = usePage().props;
    const isAuthenticated = Boolean(auth?.user);
    const { dark, toggleTheme } = useTheme();

    return (
        <div className="relative flex min-h-screen flex-col bg-background text-foreground">
            <Head title="Fuente Única de la Verdad para Agentes IA" />

            <header className="sticky top-0 z-40 border-b border-border/80 bg-card/80 backdrop-blur-md">
                <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-8">
                    <Link href={route('home')} className="group flex items-center gap-3">
                        <div className="flex size-9 items-center justify-center rounded-xl bg-linear-to-br from-primary to-info text-primary-foreground shadow-xs transition-transform duration-300 group-hover:scale-105">
                            <FileCode2 className="size-5" />
                        </div>
                        <div className="flex flex-col">
                            <span className="text-sm font-bold tracking-tight text-foreground">SSOT MCP Docs</span>
                            <span className="hidden text-[11px] text-muted-foreground sm:block">
                                Single Source of Truth Server
                            </span>
                        </div>
                    </Link>

                    <nav aria-label="Navegación principal" className="hidden items-center gap-6 text-sm md:flex">
                        <a href="#capacidades" className="text-muted-foreground transition-colors hover:text-foreground">
                            Capacidades
                        </a>
                        <a href="#clientes" className="text-muted-foreground transition-colors hover:text-foreground">
                            Clientes IA
                        </a>
                        <a href="#flujo" className="text-muted-foreground transition-colors hover:text-foreground">
                            Flujo SSOT
                        </a>
                    </nav>

                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={toggleTheme}
                            aria-label={dark ? 'Activar modo claro' : 'Activar modo oscuro'}
                            title={dark ? 'Modo claro' : 'Modo oscuro'}
                        >
                            {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                        </Button>

                        {isAuthenticated ? (
                            <Button asChild size="sm">
                                <Link href={route('dashboard')}>
                                    <LayoutDashboard className="size-4" />
                                    Ir al Dashboard
                                </Link>
                            </Button>
                        ) : (
                            <div className="flex items-center gap-2">
                                <Button asChild size="sm" variant="ghost">
                                    <Link href={route('register')}>
                                        <UserPlus className="size-4" />
                                        Registrarse
                                    </Link>
                                </Button>
                                <Button asChild size="sm">
                                    <Link href={route('login')}>
                                        <LogIn className="size-4" />
                                        Iniciar sesión
                                    </Link>
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            </header>

            <main className="grow">
                <section className="relative overflow-hidden border-b border-border bg-dot-grid py-16 sm:py-24">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute top-1/3 left-1/2 size-[36rem] animate-float rounded-full bg-linear-to-tr from-primary/20 via-info/15 to-success/10 blur-3xl"
                    />

                    <div className="relative mx-auto grid max-w-7xl grid-cols-1 items-center gap-12 px-4 sm:px-8 lg:grid-cols-12">
                        <div className="flex flex-col items-start gap-6 lg:col-span-7">
                            <div className="animate-fade-up">
                                <Badge variant="outline" className="gap-2 bg-card/85 px-3 py-1 backdrop-blur-xs">
                                    <span className="relative flex size-2.5">
                                        <span className="absolute inline-flex size-full animate-ping rounded-full bg-success opacity-75" />
                                        <span className="relative inline-flex size-2.5 rounded-full bg-success" />
                                    </span>
                                    <span>Servidor MCP Remoto • Streamable HTTP / SSE</span>
                                </Badge>
                            </div>

                            <h1
                                style={{ animationDelay: '80ms' }}
                                className="animate-fade-up text-4xl font-extrabold tracking-tight text-foreground sm:text-5xl"
                            >
                                Tu{' '}
                                <span className="animate-gradient-x bg-linear-to-r from-primary via-info to-success bg-[length:200%_auto] bg-clip-text text-transparent">
                                    Fuente Única de la Verdad
                                </span>{' '}
                                para Agentes de IA
                            </h1>

                            <p
                                style={{ animationDelay: '160ms' }}
                                className="animate-fade-up max-w-2xl text-base leading-relaxed text-muted-foreground sm:text-lg"
                            >
                                Centraliza contratos de API, arquitectura, modelos de datos y reglas de negocio en
                                Markdown versionado. Conecta tus repositorios de Backend, Web, Móvil y Escritorio en
                                segundos sin desincronizaciones.
                            </p>

                            <div
                                style={{ animationDelay: '240ms' }}
                                className="animate-fade-up flex flex-wrap items-center gap-3"
                            >
                                <Button asChild size="lg" className="group">
                                    <Link href={isAuthenticated ? route('dashboard') : route('login')}>
                                        {isAuthenticated ? 'Abrir Panel de Control' : 'Acceder al Panel'}
                                        <ArrowRight className="size-4 transition-transform duration-200 group-hover:translate-x-1" />
                                    </Link>
                                </Button>
                                <Button asChild variant="outline" size="lg" className="bg-card/80 backdrop-blur-xs">
                                    <a href="#clientes">Ver clientes compatibles</a>
                                </Button>
                            </div>
                        </div>

                        <div style={{ animationDelay: '180ms' }} className="animate-fade-up lg:col-span-5">
                            <Card className="border-border/90 bg-card/95 shadow-xl backdrop-blur-sm transition-all duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-2xl">
                                <CardHeader className="border-b border-border pb-3">
                                    <div className="flex items-center justify-between">
                                        <span className="flex items-center gap-2 font-mono text-xs font-semibold text-foreground">
                                            <Terminal className="size-4 text-primary" />
                                            mcp-ssot-protocol
                                        </span>
                                        <Badge variant="success" className="gap-1.5">
                                            <Radio className="size-3 animate-pulse" />
                                            Conectado
                                        </Badge>
                                    </div>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-4 pt-5">
                                    <div className="flex flex-col gap-2 rounded-lg border border-border bg-muted/50 p-3 font-mono text-xs transition-colors hover:border-primary/30">
                                        <span className="text-muted-foreground">
                                            // 1. Backend actualiza contrato
                                        </span>
                                        <span className="text-primary">
                                            → guardar-documento(&quot;pagos&quot;, &quot;api-contratos.md&quot;)
                                        </span>
                                        <span className="text-success">
                                            ✓ Commit automático en Git + Índice actualizado
                                        </span>
                                    </div>

                                    <div className="flex flex-col gap-2 rounded-lg border border-border bg-muted/50 p-3 font-mono text-xs transition-colors hover:border-info/30">
                                        <span className="text-muted-foreground">
                                            // 2. Web &amp; Móvil consumen la verdad vigente
                                        </span>
                                        <span className="text-info">→ ssot://pagos/api-contratos.md</span>
                                        <span className="text-foreground">
                                            ✓ Cursor, Claude Code, Antigravity y Codex sincronizados
                                        </span>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </section>

                <section id="capacidades" className="mx-auto max-w-7xl scroll-mt-20 px-4 py-16 sm:px-8 sm:py-20">
                    <Reveal className="mb-10 flex flex-col gap-2">
                        <Badge variant="secondary" className="w-fit gap-1.5">
                            <Sparkles className="size-3.5 text-primary" />
                            Capacidades principales
                        </Badge>
                        <h2 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Diseñado para equipos multi-aplicación
                        </h2>
                        <p className="max-w-2xl text-sm text-muted-foreground sm:text-base">
                            Combina edición humana en la web con lectura y escritura autónoma desde tus IDEs y asistentes
                            de programación.
                        </p>
                    </Reveal>

                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {FEATURES.map((feat, idx) => {
                            const Icon = feat.icon;
                            return (
                                <Reveal key={feat.title} delay={idx * 70}>
                                    <Card className="group h-full transition-all duration-300 hover:-translate-y-1 hover:border-primary/45 hover:shadow-md">
                                        <CardHeader className="pb-2">
                                            <div
                                                className={cn(
                                                    'mb-2 flex size-10 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-110',
                                                    feat.tone,
                                                )}
                                            >
                                                <Icon className="size-5" />
                                            </div>
                                            <CardTitle className="text-base">{feat.title}</CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <CardDescription className="text-sm leading-relaxed">
                                                {feat.description}
                                            </CardDescription>
                                        </CardContent>
                                    </Card>
                                </Reveal>
                            );
                        })}
                    </div>
                </section>

                <section id="clientes" className="scroll-mt-20 border-y border-border bg-muted/35 py-16">
                    <div className="mx-auto max-w-7xl px-4 sm:px-8">
                        <Reveal className="mb-8 flex flex-col gap-2">
                            <h2 className="text-2xl font-bold tracking-tight text-foreground">
                                Conecta tus clientes IA favoritos
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Desde el Dashboard obtienes el snippet listo para copiar y pegar en cada repositorio.
                            </p>
                        </Reveal>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {CLIENTS.map((client, idx) => (
                                <Reveal key={client.name} delay={idx * 75}>
                                    <Card className="bg-card transition-all duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-sm">
                                        <CardContent className="flex flex-col gap-2 p-5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-semibold text-foreground">{client.name}</span>
                                                <Badge variant="outline">{client.badge}</Badge>
                                            </div>
                                            <code className="font-mono text-xs text-muted-foreground">
                                                {client.config}
                                            </code>
                                        </CardContent>
                                    </Card>
                                </Reveal>
                            ))}
                        </div>
                    </div>
                </section>

                <section id="flujo" className="mx-auto max-w-7xl scroll-mt-20 px-4 py-16 sm:px-8 sm:py-20">
                    <Reveal className="mb-10 flex flex-col gap-2">
                        <Badge variant="secondary" className="w-fit gap-1.5">
                            <GitBranch className="size-3.5 text-success" />
                            Ciclo de vida continuo
                        </Badge>
                        <h2 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Flujo SSOT de extremo a extremo
                        </h2>
                        <p className="max-w-2xl text-sm text-muted-foreground sm:text-base">
                            Así es como todos tus repositorios trabajan sobre la misma versión de la verdad sin copiar y
                            pegar documentación manualmente.
                        </p>
                    </Reveal>

                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        {WORKFLOW_STEPS.map((item, idx) => (
                            <Reveal key={item.step} delay={idx * 80}>
                                <Card className="group relative h-full transition-all duration-300 hover:-translate-y-1 hover:border-primary/45 hover:shadow-md">
                                    <CardHeader className="pb-2">
                                        <div className="mb-2 flex items-center justify-between gap-2">
                                            <span
                                                className={cn(
                                                    'inline-flex size-9 items-center justify-center rounded-xl font-mono text-xs font-bold transition-transform duration-300 group-hover:scale-110',
                                                    item.tone,
                                                )}
                                            >
                                                {item.step}
                                            </span>
                                            <code className="rounded bg-muted px-2 py-0.5 font-mono text-[11px] text-muted-foreground">
                                                {item.tag}
                                            </code>
                                        </div>
                                        <CardTitle className="text-base">{item.title}</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <CardDescription className="text-sm leading-relaxed">
                                            {item.description}
                                        </CardDescription>
                                    </CardContent>
                                </Card>
                            </Reveal>
                        ))}
                    </div>
                </section>

                <section className="mx-auto max-w-7xl px-4 pb-16 sm:px-8">
                    <Reveal>
                        <Card className="overflow-hidden border-primary/30 bg-linear-to-br from-primary/10 via-card to-info/10 transition-all duration-300 hover:border-primary/50 hover:shadow-lg">
                            <CardContent className="flex flex-col items-start justify-between gap-6 p-8 sm:flex-row sm:items-center">
                                <div className="flex flex-col gap-2">
                                    <h2 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                        ¿Listo para centralizar el contexto de tus proyectos?
                                    </h2>
                                    <p className="max-w-xl text-sm text-muted-foreground">
                                        Crea tu primer proyecto, emite un Bearer Token y sincroniza tus repositorios en
                                        menos de un minuto.
                                    </p>
                                </div>
                                <Button asChild size="lg" className="group shrink-0">
                                    <Link href={isAuthenticated ? route('dashboard') : route('login')}>
                                        {isAuthenticated ? 'Ir al Dashboard' : 'Iniciar sesión ahora'}
                                        <ArrowRight className="size-4 transition-transform duration-200 group-hover:translate-x-1" />
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    </Reveal>
                </section>
            </main>

            <footer className="border-t border-border bg-card py-6">
                <div className="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-4 text-xs text-muted-foreground sm:flex-row sm:px-8">
                    <div className="flex items-center gap-2">
                        <FileCode2 className="size-4 text-primary" />
                        <span className="font-medium text-foreground">SSOT MCP Docs Server</span>
                        <span>• Protocolo MCP sobre HTTP/SSE</span>
                    </div>
                    <div className="flex items-center gap-4">
                        <span className="font-mono">/mcp/ssot</span>
                        <Link
                            href={isAuthenticated ? route('dashboard') : route('login')}
                            className="font-medium text-primary hover:underline"
                        >
                            {isAuthenticated ? 'Dashboard' : 'Acceso al panel'}
                        </Link>
                    </div>
                </div>
            </footer>
        </div>
    );
}
