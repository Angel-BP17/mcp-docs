import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Search, ShieldCheck, Trash2, User, UserPlus, Users, X } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDeleteDialog from '@/components/ConfirmDeleteDialog';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Avatar, AvatarFallback, getInitials } from '@/components/ui/avatar';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

export default function UsuariosIndex({ usuarios = [], filters = {}, rolesDisponibles = [] }) {
    const { auth } = usePage().props;
    const [buscar, setBuscar] = useState(filters.buscar || '');

    const roleLabel = (value) => rolesDisponibles.find((r) => r.value === value)?.label ?? value;

    const handleSearch = (e) => {
        e.preventDefault();
        router.get(route('usuarios.index'), { buscar: buscar || undefined }, { preserveState: true, replace: true });
    };

    const clearSearch = () => {
        setBuscar('');
        router.get(route('usuarios.index'), {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout
            title="Usuarios y Roles"
            subtitle="Control de acceso basado en roles mediante Spatie Laravel Permission"
            actions={
                <Button asChild size="sm">
                    <Link href={route('usuarios.create')}>
                        <UserPlus className="size-4" />
                        <span className="hidden sm:inline">Nuevo usuario</span>
                    </Link>
                </Button>
            }
        >
            <Head title="Usuarios" />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <form onSubmit={handleSearch} className="flex w-full max-w-md items-center gap-2">
                    <div className="relative grow">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <Input
                            aria-label="Buscar usuarios"
                            className="pr-8 pl-9"
                            placeholder="Buscar por nombre o correo..."
                            value={buscar}
                            onChange={(e) => setBuscar(e.target.value)}
                        />
                        {buscar && (
                            <button
                                type="button"
                                onClick={clearSearch}
                                aria-label="Limpiar búsqueda"
                                className="absolute top-2.5 right-2.5 text-muted-foreground hover:text-foreground cursor-pointer"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                    </div>
                    <Button type="submit" variant="outline">
                        Buscar
                    </Button>
                </form>

                <span className="text-xs text-muted-foreground">{usuarios.length} cuenta(s)</span>
            </div>

            <Card>
                <CardContent className="p-0">
                    {usuarios.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 py-14 text-center">
                            <Users className="size-8 text-muted-foreground" />
                            <p className="text-sm text-muted-foreground">No se encontraron usuarios.</p>
                            {filters.buscar && (
                                <Button type="button" variant="outline" size="sm" onClick={clearSearch}>
                                    Limpiar filtro
                                </Button>
                            )}
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Usuario</TableHead>
                                    <TableHead>Rol asignado</TableHead>
                                    <TableHead className="hidden md:table-cell">Tokens MCP</TableHead>
                                    <TableHead className="hidden lg:table-cell">Registrado</TableHead>
                                    <TableHead className="text-right">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {usuarios.map((usuario) => {
                                    const isSelf = auth?.user?.id === usuario.id;
                                    const isAdminRole = usuario.role === 'administrador';

                                    return (
                                        <TableRow key={usuario.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-3">
                                                    <Avatar className="size-9">
                                                        <AvatarFallback>{getInitials(usuario.name)}</AvatarFallback>
                                                    </Avatar>
                                                    <div className="flex flex-col gap-0.5">
                                                        <span className="flex items-center gap-1.5 font-medium text-foreground">
                                                            {usuario.name}
                                                            {isSelf && (
                                                                <Badge variant="outline" className="px-1.5 py-0 text-[10px]">
                                                                    Tú
                                                                </Badge>
                                                            )}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {usuario.email}
                                                        </span>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={isAdminRole ? 'default' : 'secondary'}>
                                                    {isAdminRole ? (
                                                        <ShieldCheck className="size-3" />
                                                    ) : (
                                                        <User className="size-3" />
                                                    )}
                                                    {roleLabel(usuario.role)}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                <Badge variant="outline">{usuario.tokens_count} activo(s)</Badge>
                                            </TableCell>
                                            <TableCell className="hidden text-xs text-muted-foreground lg:table-cell">
                                                {usuario.created_at
                                                    ? new Date(usuario.created_at).toLocaleDateString()
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        asChild
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Editar usuario ${usuario.name}`}
                                                        title="Editar usuario"
                                                    >
                                                        <Link href={route('usuarios.edit', usuario.id)}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    {!isSelf && (
                                                        <ConfirmDeleteDialog
                                                            title="¿Eliminar cuenta de usuario?"
                                                            description={`Se eliminará la cuenta de "${usuario.name}" y se revocarán sus ${usuario.tokens_count} token(s) MCP.`}
                                                            onConfirm={() =>
                                                                router.delete(route('usuarios.destroy', usuario.id))
                                                            }
                                                            trigger={
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label={`Eliminar usuario ${usuario.name}`}
                                                                    title="Eliminar usuario"
                                                                >
                                                                    <Trash2 className="size-4 text-destructive" />
                                                                </Button>
                                                            }
                                                        />
                                                    )}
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
        </AppLayout>
    );
}
