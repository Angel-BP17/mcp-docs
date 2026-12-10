import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Bot,
    CheckCircle2,
    CircleDot,
    FileText,
    MessagesSquare,
    Plus,
    RotateCcw,
    Send,
    User,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { cn, route } from '@/lib/utils';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

const ALL = '__todos__';

export default function ChatAgentesIndex({ consultas = [], proyectos = [], filters = {} }) {
    const { flash } = usePage().props;
    const [proyectoFiltro, setProyectoFiltro] = useState(filters.proyecto || ALL);
    const [estadoFiltro, setEstadoFiltro] = useState(filters.estado || 'todas');
    const [selectedId, setSelectedId] = useState(
        flash?.selected_consulta_id || consultas[0]?.id || null,
    );
    const [newDialogOpen, setNewDialogOpen] = useState(false);

    useEffect(() => {
        if (flash?.selected_consulta_id) {
            setSelectedId(flash.selected_consulta_id);
        }
    }, [flash?.selected_consulta_id]);

    useEffect(() => {
        if (consultas.length === 0) {
            setSelectedId(null);
            return;
        }
        if (!consultas.some((c) => c.id === selectedId)) {
            setSelectedId(consultas[0].id);
        }
    }, [consultas, selectedId]);

    const activeConsulta = useMemo(
        () => consultas.find((c) => c.id === selectedId) || null,
        [consultas, selectedId],
    );

    const applyFilters = (nextProyecto = proyectoFiltro, nextEstado = estadoFiltro) => {
        router.get(
            route('chat-agentes.index'),
            {
                proyecto: nextProyecto === ALL ? undefined : nextProyecto,
                estado: nextEstado === 'todas' ? undefined : nextEstado,
            },
            { preserveState: true, replace: true },
        );
    };

    const newForm = useForm({
        proyecto_slug: proyectos[0]?.slug || '',
        agente_destino: '',
        asunto: '',
        pregunta: '',
        archivo_relacionado: '',
    });

    const handleCreateConsulta = (e) => {
        e.preventDefault();
        newForm.post(route('chat-agentes.store'), {
            preserveScroll: true,
            onSuccess: () => {
                newForm.reset('agente_destino', 'asunto', 'pregunta', 'archivo_relacionado');
                setNewDialogOpen(false);
            },
        });
    };

    const replyForm = useForm({
        mensaje: '',
        marcar_resuelta: false,
    });

    const sendReply = (marcarResuelta = false) => {
        if (!activeConsulta || !replyForm.data.mensaje.trim()) {
            return;
        }
        replyForm.transform((data) => ({
            ...data,
            marcar_resuelta: marcarResuelta,
        }));
        replyForm.post(route('chat-agentes.reply', activeConsulta.id), {
            preserveScroll: true,
            onSuccess: () => replyForm.reset('mensaje', 'marcar_resuelta'),
        });
    };

    return (
        <AppLayout
            title="Chat de Agentes"
            subtitle="Hilos de preguntas y respuestas entre tus agentes MCP y el equipo humano por proyecto"
            breadcrumbs={[{ label: 'Chat de Agentes' }]}
            actions={
                proyectos.length > 0 && (
                    <Dialog open={newDialogOpen} onOpenChange={setNewDialogOpen}>
                        <DialogTrigger asChild>
                            <Button size="sm">
                                <Plus className="size-4" />
                                Nueva consulta
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-lg">
                            <form onSubmit={handleCreateConsulta}>
                                <DialogHeader>
                                    <DialogTitle>Nueva consulta para agentes</DialogTitle>
                                    <DialogDescription>
                                        Publica una duda o indicación que verán los agentes conectados al proyecto.
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="my-4 flex flex-col gap-3">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div className="flex flex-col gap-1.5">
                                            <Label>Proyecto</Label>
                                            <Select
                                                value={newForm.data.proyecto_slug}
                                                onValueChange={(v) => newForm.setData('proyecto_slug', v)}
                                            >
                                                <SelectTrigger aria-label="Proyecto de la consulta">
                                                    <SelectValue placeholder="Selecciona proyecto" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {proyectos.map((p) => (
                                                        <SelectItem key={p.id} value={p.slug}>
                                                            {p.nombre}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            {newForm.errors.proyecto_slug && (
                                                <p className="text-xs text-destructive">
                                                    {newForm.errors.proyecto_slug}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex flex-col gap-1.5">
                                            <Label htmlFor="agente_destino">Para agente / app (opcional)</Label>
                                            <Input
                                                id="agente_destino"
                                                placeholder="Ej. Backend API, Frontend Web"
                                                value={newForm.data.agente_destino}
                                                onChange={(e) => newForm.setData('agente_destino', e.target.value)}
                                            />
                                        </div>
                                    </div>

                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="asunto">Asunto</Label>
                                        <Input
                                            id="asunto"
                                            placeholder="Ej. Formato de respuesta en /api/v1/pagos"
                                            value={newForm.data.asunto}
                                            onChange={(e) => newForm.setData('asunto', e.target.value)}
                                            required
                                        />
                                        {newForm.errors.asunto && (
                                            <p className="text-xs text-destructive">{newForm.errors.asunto}</p>
                                        )}
                                    </div>

                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="archivo_relacionado">Documento relacionado (opcional)</Label>
                                        <Input
                                            id="archivo_relacionado"
                                            className="font-mono"
                                            placeholder="backend/api-contratos.md"
                                            value={newForm.data.archivo_relacionado}
                                            onChange={(e) => newForm.setData('archivo_relacionado', e.target.value)}
                                        />
                                        {newForm.errors.archivo_relacionado && (
                                            <p className="text-xs text-destructive">
                                                {newForm.errors.archivo_relacionado}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex flex-col gap-1.5">
                                        <Label htmlFor="pregunta">Pregunta o detalle</Label>
                                        <Textarea
                                            id="pregunta"
                                            rows={4}
                                            placeholder="Describe la duda técnica o lo que necesitas confirmar..."
                                            value={newForm.data.pregunta}
                                            onChange={(e) => newForm.setData('pregunta', e.target.value)}
                                            required
                                        />
                                        {newForm.errors.pregunta && (
                                            <p className="text-xs text-destructive">{newForm.errors.pregunta}</p>
                                        )}
                                    </div>
                                </div>

                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={() => setNewDialogOpen(false)}>
                                        Cancelar
                                    </Button>
                                    <Button type="submit" disabled={newForm.processing}>
                                        {newForm.processing ? 'Publicando...' : 'Publicar consulta'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                )
            }
        >
            <Head title="Chat de Agentes" />

            <div className="flex flex-wrap items-center gap-3">
                <div className="w-full sm:w-64">
                    <Select
                        value={proyectoFiltro}
                        onValueChange={(value) => {
                            setProyectoFiltro(value);
                            applyFilters(value, estadoFiltro);
                        }}
                    >
                        <SelectTrigger aria-label="Filtrar por proyecto">
                            <SelectValue placeholder="Todos los proyectos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Todos los proyectos</SelectItem>
                            {proyectos.map((p) => (
                                <SelectItem key={p.id} value={p.slug}>
                                    {p.nombre}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="inline-flex rounded-lg border border-border bg-muted p-0.5">
                    {[
                        { value: 'todas', label: 'Todas' },
                        { value: 'abierta', label: 'Abiertas' },
                        { value: 'resuelta', label: 'Resueltas' },
                    ].map((opt) => (
                        <button
                            key={opt.value}
                            type="button"
                            onClick={() => {
                                setEstadoFiltro(opt.value);
                                applyFilters(proyectoFiltro, opt.value);
                            }}
                            className={cn(
                                'cursor-pointer rounded-md px-3 py-1 text-xs font-medium transition-colors',
                                estadoFiltro === opt.value
                                    ? 'bg-card text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {opt.label}
                        </button>
                    ))}
                </div>
            </div>

            {consultas.length === 0 ? (
                <Card>
                    <CardContent className="flex flex-col items-center gap-3 py-14 text-center">
                        <MessagesSquare className="size-9 text-muted-foreground" />
                        <div className="flex flex-col gap-1">
                            <p className="text-sm font-medium text-foreground">
                                Aún no hay consultas en el chat de agentes
                            </p>
                            <p className="max-w-md text-xs text-muted-foreground">
                                Cuando un agente use <code className="font-mono">preguntar-a-agente</code> o tú abras una consulta, aparecerá aquí para coordinar respuestas entre aplicaciones.
                            </p>
                        </div>
                    </CardContent>
                </Card>
            ) : (
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-5">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Hilos ({consultas.length})</CardTitle>
                            <CardDescription>
                                Selecciona una consulta para ver la conversación completa.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-2">
                            {consultas.map((item) => {
                                const isSelected = item.id === activeConsulta?.id;
                                const isResolved = item.estado === 'resuelta';

                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() => setSelectedId(item.id)}
                                        className={cn(
                                            'flex cursor-pointer flex-col gap-1.5 rounded-lg border p-3 text-left transition-colors',
                                            isSelected
                                                ? 'border-primary bg-primary/8'
                                                : 'border-border bg-card hover:bg-muted/40',
                                        )}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="line-clamp-1 text-sm font-semibold text-foreground">
                                                #{item.id} · {item.asunto}
                                            </span>
                                            <Badge
                                                variant={isResolved ? 'secondary' : 'outline'}
                                                className={cn(
                                                    'shrink-0 text-[10px]',
                                                    !isResolved && 'border-amber-500/40 text-amber-500',
                                                )}
                                            >
                                                {isResolved ? 'Resuelta' : 'Abierta'}
                                            </Badge>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                                            <Badge variant="outline" className="font-mono text-[10px]">
                                                {item.proyecto.slug}
                                            </Badge>
                                            <span>
                                                {item.agente_origen}
                                                {item.agente_destino ? ` → ${item.agente_destino}` : ''}
                                            </span>
                                            <span>· {item.respuestas.length} resp.</span>
                                        </div>
                                    </button>
                                );
                            })}
                        </CardContent>
                    </Card>

                    {activeConsulta && (
                        <Card className="lg:col-span-7">
                            <CardHeader className="flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-start sm:justify-between">
                                <div className="flex flex-col gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge variant="outline" className="font-mono text-xs">
                                            {activeConsulta.proyecto.nombre}
                                        </Badge>
                                        <Badge
                                            variant={activeConsulta.estado === 'resuelta' ? 'secondary' : 'outline'}
                                            className={cn(
                                                activeConsulta.estado !== 'resuelta' &&
                                                    'border-amber-500/40 text-amber-500',
                                            )}
                                        >
                                            {activeConsulta.estado === 'resuelta' ? (
                                                <CheckCircle2 className="mr-1 size-3" />
                                            ) : (
                                                <CircleDot className="mr-1 size-3" />
                                            )}
                                            {activeConsulta.estado === 'resuelta' ? 'Resuelta' : 'Abierta'}
                                        </Badge>
                                    </div>
                                    <CardTitle className="text-lg">
                                        #{activeConsulta.id} · {activeConsulta.asunto}
                                    </CardTitle>
                                    <CardDescription>
                                        De <strong>{activeConsulta.agente_origen}</strong>
                                        {activeConsulta.agente_destino
                                            ? ` para ${activeConsulta.agente_destino}`
                                            : ' (abierta a cualquier agente)'}
                                    </CardDescription>
                                    {activeConsulta.archivo_relacionado && (
                                        <Link
                                            href={route('archivos.show', {
                                                proyecto: activeConsulta.proyecto.slug,
                                                archivo: activeConsulta.archivo_relacionado,
                                            })}
                                            className="mt-1 inline-flex w-fit items-center gap-1.5 rounded border border-border bg-muted/50 px-2 py-0.5 font-mono text-xs text-primary hover:underline"
                                        >
                                            <FileText className="size-3.5" />
                                            {activeConsulta.archivo_relacionado}
                                        </Link>
                                    )}
                                </div>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.patch(
                                            route('chat-agentes.toggle-status', activeConsulta.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {activeConsulta.estado === 'resuelta' ? (
                                        <>
                                            <RotateCcw className="size-3.5" />
                                            Reabrir
                                        </>
                                    ) : (
                                        <>
                                            <CheckCircle2 className="size-3.5" />
                                            Marcar resuelta
                                        </>
                                    )}
                                </Button>
                            </CardHeader>

                            <CardContent className="flex flex-col gap-4 pt-5">
                                <div className="rounded-lg border border-primary/25 bg-primary/5 p-3.5">
                                    <div className="mb-1.5 flex items-center justify-between gap-2 text-xs">
                                        <span className="inline-flex items-center gap-1.5 font-semibold text-primary">
                                            <Bot className="size-3.5" />
                                            {activeConsulta.agente_origen}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {new Date(activeConsulta.created_at).toLocaleString()}
                                        </span>
                                    </div>
                                    <p className="whitespace-pre-wrap text-sm leading-relaxed text-foreground">
                                        {activeConsulta.pregunta}
                                    </p>
                                </div>

                                {activeConsulta.respuestas.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border py-6 text-center text-xs text-muted-foreground">
                                        Sin respuestas aún. Un agente puede contestar vía MCP con{' '}
                                        <code className="font-mono">responder-consulta-agente</code> o puedes responder aquí abajo.
                                    </p>
                                ) : (
                                    <div className="flex flex-col gap-3">
                                        {activeConsulta.respuestas.map((resp) => (
                                            <div
                                                key={resp.id}
                                                className={cn(
                                                    'rounded-lg border p-3.5',
                                                    resp.es_humano
                                                        ? 'border-border bg-muted/40'
                                                        : 'border-emerald-500/25 bg-emerald-500/5',
                                                )}
                                            >
                                                <div className="mb-1.5 flex items-center justify-between gap-2 text-xs">
                                                    <span className="inline-flex items-center gap-1.5 font-semibold text-foreground">
                                                        {resp.es_humano ? (
                                                            <User className="size-3.5 text-muted-foreground" />
                                                        ) : (
                                                            <Bot className="size-3.5 text-emerald-500" />
                                                        )}
                                                        {resp.agente_autor}
                                                        <Badge variant="outline" className="text-[10px]">
                                                            {resp.es_humano ? 'Humano' : 'Agente MCP'}
                                                        </Badge>
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {new Date(resp.created_at).toLocaleString()}
                                                    </span>
                                                </div>
                                                <p className="whitespace-pre-wrap text-sm leading-relaxed text-foreground">
                                                    {resp.mensaje}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        sendReply(false);
                                    }}
                                    className="mt-2 flex flex-col gap-2.5 border-t border-border pt-4"
                                >
                                    <Label htmlFor="respuesta_mensaje">Responder como equipo humano</Label>
                                    <Textarea
                                        id="respuesta_mensaje"
                                        rows={3}
                                        placeholder="Escribe una aclaración, decisión o enlace a documentación..."
                                        value={replyForm.data.mensaje}
                                        onChange={(e) => replyForm.setData('mensaje', e.target.value)}
                                        required
                                    />
                                    {replyForm.errors.mensaje && (
                                        <p className="text-xs text-destructive">{replyForm.errors.mensaje}</p>
                                    )}
                                    <div className="flex flex-wrap justify-end gap-2">
                                        {activeConsulta.estado !== 'resuelta' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={replyForm.processing || !replyForm.data.mensaje.trim()}
                                                onClick={() => sendReply(true)}
                                            >
                                                <CheckCircle2 className="size-4" />
                                                Responder y resolver
                                            </Button>
                                        )}
                                        <Button
                                            type="submit"
                                            disabled={replyForm.processing || !replyForm.data.mensaje.trim()}
                                        >
                                            <Send className="size-4" />
                                            Enviar respuesta
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    )}
                </div>
            )}
        </AppLayout>
    );
}
