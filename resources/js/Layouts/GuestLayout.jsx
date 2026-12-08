import React from 'react';
import { FileCode2, Moon, Radio, Sun } from 'lucide-react';
import { useTheme } from '@/lib/theme';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';

export default function GuestLayout({ children }) {
    const { dark, toggleTheme } = useTheme();

    return (
        <div className="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-background bg-dot-grid p-4">
            <div
                aria-hidden="true"
                className="pointer-events-none absolute top-1/4 left-1/2 size-[28rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-linear-to-tr from-primary/20 via-info/15 to-success/10 blur-3xl"
            />

            <div className="absolute top-4 right-4 z-10">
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
            </div>

            <div className="relative z-10 mb-6 flex flex-col items-center gap-3 text-center">
                <Badge variant="outline" className="gap-1.5 bg-card/85 px-3 py-1 backdrop-blur-xs">
                    <Radio className="size-3 text-success" />
                    <span>MCP Streamable HTTP / SSE • Sanctum</span>
                </Badge>

                <div className="flex size-12 items-center justify-center rounded-2xl bg-linear-to-br from-primary to-info text-primary-foreground shadow-md">
                    <FileCode2 className="size-6" />
                </div>

                <div className="flex flex-col gap-1">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground">SSOT MCP Docs Server</h1>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        Fuente Única de la Verdad en Markdown para ecosistemas Backend, Web, Móvil y Escritorio
                    </p>
                </div>
            </div>

            <div className="relative z-10 w-full max-w-md">{children}</div>
        </div>
    );
}
