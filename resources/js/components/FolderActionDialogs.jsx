import React, { useEffect, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { route } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

const ROOT_SENTINEL = '__root__';
const NEW_SENTINEL = '__new__';

export function RenameFolderDialog({ open, onOpenChange, proyectoSlug, carpeta }) {
    const { data, setData, patch, processing, errors, clearErrors } = useForm({
        nuevo_nombre: carpeta || '',
    });

    useEffect(() => {
        if (open) {
            setData('nuevo_nombre', carpeta || '');
            clearErrors();
        }
    }, [open, carpeta]);

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!carpeta) {
            return;
        }
        patch(route('carpetas.update', { proyecto: proyectoSlug, carpeta }), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={handleSubmit}>
                    <DialogHeader>
                        <DialogTitle>Renombrar o mover carpeta</DialogTitle>
                        <DialogDescription>
                            Cambia el nombre o la ruta de <code className="font-mono">{carpeta}/</code> y todos sus documentos.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="my-4 flex flex-col gap-2">
                        <Label htmlFor="nuevo_nombre_carpeta">Nueva ruta de carpeta</Label>
                        <Input
                            id="nuevo_nombre_carpeta"
                            className="font-mono"
                            value={data.nuevo_nombre}
                            onChange={(e) => setData('nuevo_nombre', e.target.value)}
                            placeholder="backend/v2"
                            required
                            autoFocus
                        />
                        <p className="text-xs text-muted-foreground">
                            Usa <code className="font-mono">/</code> para anidar (ej. <code className="font-mono">backend/v2</code>). Se registrará como un único commit.
                        </p>
                        {errors.nuevo_nombre && (
                            <p className="text-xs font-medium text-destructive">{errors.nuevo_nombre}</p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Guardando...' : 'Mover carpeta'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function MoveFileDialog({
    open,
    onOpenChange,
    proyectoSlug,
    archivo,
    carpetas = [],
    redirectToFile = false,
}) {
    const { errors } = usePage().props;

    const currentFolder = (() => {
        const str = String(archivo || '');
        const idx = str.lastIndexOf('/');
        return idx !== -1 ? str.slice(0, idx) : '';
    })();

    const [choice, setChoice] = useState(currentFolder || ROOT_SENTINEL);
    const [newFolder, setNewFolder] = useState('');
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (open) {
            setChoice(currentFolder || ROOT_SENTINEL);
            setNewFolder('');
        }
    }, [open, archivo, currentFolder]);

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!archivo) {
            return;
        }

        const carpetaDestino =
            choice === ROOT_SENTINEL ? '' : choice === NEW_SENTINEL ? newFolder.trim() : choice;

        setProcessing(true);
        router.patch(
            route('archivos.move', { proyecto: proyectoSlug, archivo }),
            {
                carpeta_destino: carpetaDestino,
                ...(redirectToFile ? { redirect_to_file: true } : {}),
            },
            {
                preserveScroll: true,
                preserveState: !redirectToFile,
                onSuccess: () => onOpenChange(false),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={handleSubmit}>
                    <DialogHeader>
                        <DialogTitle>Mover archivo de carpeta</DialogTitle>
                        <DialogDescription>
                            Elige la carpeta destino para <code className="font-mono">{archivo}</code>.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="my-4 flex flex-col gap-3">
                        <div className="flex flex-col gap-1.5">
                            <Label>Carpeta destino</Label>
                            <Select value={choice} onValueChange={setChoice}>
                                <SelectTrigger aria-label="Carpeta destino">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ROOT_SENTINEL}>Raíz del proyecto</SelectItem>
                                    {carpetas.map((folder) => (
                                        <SelectItem key={folder} value={folder}>
                                            {folder}/
                                        </SelectItem>
                                    ))}
                                    <SelectItem value={NEW_SENTINEL}>+ Nueva carpeta…</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {choice === NEW_SENTINEL && (
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="move_new_folder">Nombre de la nueva carpeta</Label>
                                <Input
                                    id="move_new_folder"
                                    className="font-mono"
                                    placeholder="backend/autenticacion"
                                    value={newFolder}
                                    onChange={(e) => setNewFolder(e.target.value)}
                                    required
                                    autoFocus
                                />
                            </div>
                        )}

                        {errors?.carpeta_destino && (
                            <p className="text-xs font-medium text-destructive">{errors.carpeta_destino}</p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Moviendo...' : 'Mover archivo'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function NewFolderDialog({ open, onOpenChange, proyectoSlug, parent = '' }) {
    const [folderName, setFolderName] = useState('');

    useEffect(() => {
        if (open) {
            setFolderName('');
        }
    }, [open, parent]);

    const handleSubmit = (e) => {
        e.preventDefault();
        const cleaned = folderName.trim().replace(/^\/+|\/+$/g, '');
        if (!cleaned) {
            return;
        }
        const target = parent ? `${parent}/${cleaned}` : cleaned;
        onOpenChange(false);
        router.visit(route('archivos.create', { proyecto: proyectoSlug, carpeta: target }));
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={handleSubmit}>
                    <DialogHeader>
                        <DialogTitle>Nueva carpeta</DialogTitle>
                        <DialogDescription>
                            {parent ? (
                                <>
                                    Se creará dentro de <code className="font-mono">{parent}/</code>.
                                </>
                            ) : (
                                'Se creará en la raíz del proyecto.'
                            )}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="my-4 flex flex-col gap-2">
                        <Label htmlFor="new_folder_name">Nombre de la carpeta</Label>
                        <Input
                            id="new_folder_name"
                            className="font-mono"
                            placeholder="ej. backend o api/v2"
                            value={folderName}
                            onChange={(e) => setFolderName(e.target.value)}
                            required
                            autoFocus
                        />
                        <p className="text-xs text-muted-foreground">
                            La carpeta se creará al guardar su primer documento.
                        </p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancelar
                        </Button>
                        <Button type="submit">Continuar y crear archivo</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
