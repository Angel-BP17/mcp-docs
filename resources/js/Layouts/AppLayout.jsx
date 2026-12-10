import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Check,
    CheckCircle2,
    ChevronRight,
    Copy,
    FileCode2,
    FilePlus2,
    FileText,
    FolderKanban,
    GitBranch,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Menu,
    MessagesSquare,
    Moon,
    Radio,
    Sun,
    Users,
} from 'lucide-react';
import { cn, route } from '@/lib/utils';
import { useTheme } from '@/lib/theme';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Avatar, AvatarFallback, getInitials } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent } from '@/components/ui/sheet';

export default function AppLayout({ title, subtitle, breadcrumbs = [], actions, children }) {
    const { auth, flash, ssot_meta } = usePage().props;
    const user = auth?.user;

    const { dark, toggleTheme } = useTheme();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [copiedToken, setCopiedToken] = useState(false);

    const currentPath = typeof window !== 'undefined' ? window.location.pathname : '';
    const isNestedContextFile = /^\/proyectos\/[^/]+\/archivos\//.test(currentPath);

    const navItems = [
        {
            label: 'Dashboard',
            href: route('dashboard'),
            icon: LayoutDashboard,
            active: currentPath === '/dashboard',
        },
        {
            label: 'Proyectos SSOT',
            href: route('proyectos.index'),
            icon: FolderKanban,
            active: currentPath.startsWith('/proyectos') && !isNestedContextFile,
        },
        {
            label: 'Archivos del Contexto',
            href: route('archivos.index'),
            icon: FileText,
            active: currentPath.startsWith('/archivos') || isNestedContextFile,
        },
        {
            label: 'Tokens MCP',
            href: route('mcp-tokens.index'),
            icon: KeyRound,
            active: currentPath.startsWith('/tokens'),
        },
        {
            label: 'Chat de Agentes',
            href: route('chat-agentes.index'),
            icon: MessagesSquare,
            active: currentPath.startsWith('/chat-agentes'),
        },
        ...(user?.is_admin
            ? [
                  {
                      label: 'Usuarios y Roles',
                      href: route('usuarios.index'),
                      icon: Users,
                      active: currentPath.startsWith('/usuarios'),
                  },
              ]
            : []),
    ];

    const handleLogout = () => {
        router.post(route('logout'));
    };

    const copyNewToken = async () => {
        if (!flash?.new_token) {
            return;
        }
        await navigator.clipboard.writeText(flash.new_token);
        setCopiedToken(true);
        setTimeout(() => setCopiedToken(false), 2500);
    };

    const renderSidebarContent = () => (
        <div className="flex h-full flex-col justify-between gap-4">
            <div className="flex flex-col gap-6">
                <Link
                    href={route('dashboard')}
                    onClick={() => setMobileOpen(false)}
                    className="flex items-center gap-3 rounded-lg px-2 py-1 transition-opacity hover:opacity-90"
                >
                    <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs">
                        <FileCode2 className="size-5" />
                    </div>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-bold tracking-tight text-sidebar-foreground">
                            SSOT MCP Docs
                        </p>
                        <p className="flex items-center gap-1.5 truncate text-[11px] text-muted-foreground">
                            <span className="inline-block size-1.5 rounded-full bg-success" />
                            Protocolo HTTP / SSE
                        </p>
                    </div>
                </Link>

                <div className="flex flex-col gap-1">
                    <span className="px-3 pb-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        Espacio de Trabajo
                    </span>
                    <nav aria-label="Navegación principal" className="flex flex-col gap-1">
                        {navItems.map((item) => {
                            const Icon = item.icon;
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    onClick={() => setMobileOpen(false)}
                                    aria-current={item.active ? 'page' : undefined}
                                    className={cn(
                                        'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-all',
                                        item.active
                                            ? 'bg-primary text-primary-foreground shadow-xs'
                                            : 'text-muted-foreground hover:bg-sidebar-accent hover:text-sidebar-foreground',
                                    )}
                                >
                                    <Icon className="size-4 shrink-0" />
                                    <span className="truncate">{item.label}</span>
                                </Link>
                            );
                        })}
                    </nav>
                </div>
            </div>

            <div className="flex flex-col gap-3 border-t border-sidebar-border pt-4">
                <div className="flex flex-col gap-2 rounded-lg border border-sidebar-border bg-card/70 p-3 text-xs">
                    <div className="flex items-center justify-between">
                        <span className="flex items-center gap-1.5 font-medium text-muted-foreground">
                            <GitBranch className="size-3.5 text-primary" />
                            Rama {ssot_meta?.git_branch || 'main'}
                        </span>
                        <Badge variant={ssot_meta?.git_enabled ? 'success' : 'secondary'}>
                            {ssot_meta?.git_enabled ? 'Git Sync' : 'Local'}
                        </Badge>
                    </div>
                    <div className="flex items-center gap-1.5 truncate font-mono text-[11px] text-muted-foreground">
                        <Radio className="size-3 shrink-0 text-success" />
                        <span className="truncate">/mcp/ssot</span>
                    </div>
                </div>

                {user && (
                    <div className="flex items-center justify-between gap-2 rounded-lg border border-sidebar-border bg-card p-2.5">
                        <div className="flex min-w-0 items-center gap-2.5">
                            <Avatar className="size-8">
                                <AvatarFallback>{getInitials(user.name)}</AvatarFallback>
                            </Avatar>
                            <div className="min-w-0">
                                <p className="truncate text-xs font-semibold text-foreground">{user.name}</p>
                                <p className="truncate text-[11px] text-muted-foreground capitalize">
                                    {user.primary_role}
                                </p>
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8 shrink-0 text-muted-foreground hover:text-destructive"
                            onClick={handleLogout}
                            aria-label="Cerrar sesión"
                            title="Cerrar sesión"
                        >
                            <LogOut className="size-4" />
                        </Button>
                    </div>
                )}
            </div>
        </div>
    );

    return (
        <div className="flex min-h-screen bg-background">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground focus:shadow-md"
            >
                Saltar al contenido principal
            </a>

            <aside className="hidden w-64 shrink-0 border-r border-sidebar-border bg-sidebar p-4 lg:block">
                <div className="sticky top-4 h-[calc(100vh-2rem)]">{renderSidebarContent()}</div>
            </aside>

            <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                <SheetContent title="Navegación SSOT MCP">{renderSidebarContent()}</SheetContent>
            </Sheet>

            <div className="flex min-w-0 grow flex-col">
                <header className="sticky top-0 z-30 flex min-h-16 items-center justify-between gap-4 border-b border-border bg-card/85 px-4 py-2.5 backdrop-blur-md sm:px-8">
                    <div className="flex min-w-0 items-center gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="lg:hidden"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Abrir menú de navegación"
                        >
                            <Menu className="size-4" />
                        </Button>

                        <div className="min-w-0">
                            {breadcrumbs.length > 0 && (
                                <nav aria-label="Ruta de navegación" className="mb-0.5 hidden items-center gap-1 text-xs text-muted-foreground sm:flex">
                                    {breadcrumbs.map((crumb, idx) => (
                                        <React.Fragment key={`${crumb.label}-${idx}`}>
                                            {idx > 0 && <ChevronRight className="size-3 shrink-0 opacity-60" />}
                                            {crumb.href ? (
                                                <Link
                                                    href={crumb.href}
                                                    className="truncate transition-colors hover:text-foreground"
                                                >
                                                    {crumb.label}
                                                </Link>
                                            ) : (
                                                <span className="truncate font-medium text-foreground">
                                                    {crumb.label}
                                                </span>
                                            )}
                                        </React.Fragment>
                                    ))}
                                </nav>
                            )}
                            {title && (
                                <h1 className="truncate text-lg font-bold tracking-tight text-foreground">{title}</h1>
                            )}
                            {subtitle && breadcrumbs.length === 0 && (
                                <p className="hidden truncate text-xs text-muted-foreground sm:block">{subtitle}</p>
                            )}
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-2">
                        {actions}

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

                        {user && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label="Menú de cuenta de usuario"
                                        className="rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 cursor-pointer"
                                    >
                                        <Avatar className="size-8 transition-transform hover:scale-105">
                                            <AvatarFallback>{getInitials(user.name)}</AvatarFallback>
                                        </Avatar>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuLabel className="flex flex-col gap-0.5">
                                        <span className="truncate text-sm font-semibold text-foreground">
                                            {user.name}
                                        </span>
                                        <span className="truncate font-normal text-xs text-muted-foreground">
                                            {user.email}
                                        </span>
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link href={route('dashboard')}>
                                            <LayoutDashboard className="size-4" />
                                            Ir al Dashboard
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link href={route('archivos.create')}>
                                            <FilePlus2 className="size-4" />
                                            Nuevo archivo .md
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={toggleTheme}>
                                        {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                                        {dark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'}
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        onSelect={handleLogout}
                                        className="text-destructive focus:bg-destructive/10 focus:text-destructive"
                                    >
                                        <LogOut className="size-4" />
                                        Cerrar sesión
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </header>

                <main id="main-content" className="mx-auto flex w-full max-w-7xl grow flex-col gap-6 p-4 sm:p-8">
                    {flash?.success && (
                        <Alert variant="success">
                            <CheckCircle2 className="size-4" />
                            <AlertTitle>Operación exitosa</AlertTitle>
                            <AlertDescription>{flash.success}</AlertDescription>
                        </Alert>
                    )}

                    {flash?.error && (
                        <Alert variant="destructive">
                            <AlertCircle className="size-4" />
                            <AlertTitle>Atención</AlertTitle>
                            <AlertDescription>{flash.error}</AlertDescription>
                        </Alert>
                    )}

                    {flash?.new_token && (
                        <Alert variant="info" className="border-primary/40 bg-primary/8">
                            <KeyRound className="size-4 text-primary" />
                            <AlertTitle className="text-primary">Nuevo Bearer Token MCP generado</AlertTitle>
                            <AlertDescription className="mt-2 flex flex-col gap-2">
                                <span className="text-xs text-muted-foreground">
                                    Copia este token ahora para Cursor o Claude Code. Por seguridad no se volverá a
                                    mostrar tras cambiar de página:
                                </span>
                                <div className="flex flex-wrap items-center gap-2">
                                    <code className="rounded-md border border-border bg-card px-3 py-1.5 font-mono text-xs font-semibold break-all text-foreground">
                                        {flash.new_token}
                                    </code>
                                    <Button type="button" size="sm" variant="outline" onClick={copyNewToken}>
                                        {copiedToken ? <Check className="size-3.5 text-success" /> : <Copy className="size-3.5" />}
                                        {copiedToken ? 'Token copiado' : 'Copiar Token'}
                                    </Button>
                                </div>
                            </AlertDescription>
                        </Alert>
                    )}

                    {children}
                </main>
            </div>
        </div>
    );
}
