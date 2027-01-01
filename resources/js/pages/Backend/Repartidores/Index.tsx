import { useForm } from '@inertiajs/react';
import { Pencil, PlusCircle, UserRound } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';

// ============================================================================
// ZONA DE REPARTIDORES - ADMIN DE REPARTIDORES (CRUD ligero + capacidad)
// ============================================================================

type VehiculoFoto = {
    path: string;
    url: string;
};

type VehiculoFlota = {
    id: number;
    placa: string | null;
    marca: string | null;
    modelo: string | null;
};

type Repartidor = {
    id: number;
    user_id: number;
    nombre: string | null;
    email: string | null;
    estado: string;
    radio_km: number;
    capacidad_max: number;
    comision_pct: number;
    pedidos_activos: number;
    lat: number | null;
    lng: number | null;
    last_position_at: string | null;
    usa_vehiculo_personal: boolean;
    vehiculo_tipo: string | null;
    vehiculo_marca: string | null;
    vehiculo_modelo: string | null;
    vehiculo_anio: number | null;
    vehiculo_color: string | null;
    vehiculo_patente: string | null;
    vehiculo_capacidad_carga: number | null;
    vehiculo_fotos: VehiculoFoto[];
    vehiculo: VehiculoFlota | null;
};

type Candidato = {
    id: number;
    name: string;
    email: string;
};

type Props = {
    owner_id: number;
    repartidores: Repartidor[];
    candidatos: Candidato[];
};

const estadoBadge: Record<string, { label: string; className: string }> = {
    disponible: {
        label: 'Disponible',
        className: 'bg-emerald-100 text-emerald-700',
    },
    ocupado: { label: 'Ocupado', className: 'bg-red-100 text-red-700' },
    offline: { label: 'Offline', className: 'bg-gray-100 text-gray-600' },
};

const formatoFecha = (fecha: string | null): string =>
    fecha
        ? new Date(fecha).toLocaleString('es-CL', {
              day: '2-digit',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

const formVacio = {
    mode: 'existing' as 'existing' | 'new',
    user_id: '',
    name: '',
    email: '',
    password: '',
    telefono: '',
    rut: '',
    estado: 'disponible',
    radio_km: '10',
    capacidad_max: '5',
    comision_pct: '80',
    usa_vehiculo_personal: false,
    vehiculo_tipo: '',
    vehiculo_marca: '',
    vehiculo_modelo: '',
    vehiculo_anio: '',
    vehiculo_color: '',
    vehiculo_patente: '',
    vehiculo_capacidad_carga: '',
    fotos_vehiculo: [] as File[],
    vehiculo_fotos_eliminadas: [] as string[],
};

export default function RepartidoresIndex({ repartidores, candidatos }: Props) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [fotosExistentes, setFotosExistentes] = useState<VehiculoFoto[]>(
        [],
    );

    const { data, setData, post, put, reset, processing, errors } =
        useForm(formVacio);

    const abrirNueva = () => {
        reset();
        setFotosExistentes([]);
        setModalOpen(true);
    };

    const abrirEditar = (repartidor: Repartidor) => {
        setData({
            mode: 'existing',
            user_id: String(repartidor.user_id),
            name: '',
            email: '',
            password: '',
            telefono: '',
            rut: '',
            estado: repartidor.estado,
            radio_km: repartidor.radio_km.toFixed(2),
            capacidad_max: String(repartidor.capacidad_max),
            comision_pct: String(repartidor.comision_pct ?? 80),
            usa_vehiculo_personal: Boolean(repartidor.usa_vehiculo_personal),
            vehiculo_tipo: repartidor.vehiculo_tipo ?? '',
            vehiculo_marca: repartidor.vehiculo_marca ?? '',
            vehiculo_modelo: repartidor.vehiculo_modelo ?? '',
            vehiculo_anio: repartidor.vehiculo_anio
                ? String(repartidor.vehiculo_anio)
                : '',
            vehiculo_color: repartidor.vehiculo_color ?? '',
            vehiculo_patente: repartidor.vehiculo_patente ?? '',
            vehiculo_capacidad_carga:
                repartidor.vehiculo_capacidad_carga !== null
                    ? String(repartidor.vehiculo_capacidad_carga)
                    : '',
            fotos_vehiculo: [],
            vehiculo_fotos_eliminadas: [],
        });
        setFotosExistentes(repartidor.vehiculo_fotos ?? []);
        setEditingId(repartidor.id);
        setModalOpen(true);
    };

    const quitarFotoExistente = (path: string) => {
        setFotosExistentes((actuales) =>
            actuales.filter((foto) => foto.path !== path),
        );
        setData(
            'vehiculo_fotos_eliminadas',
            Array.from(new Set([...data.vehiculo_fotos_eliminadas, path])),
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            forceFormData: data.fotos_vehiculo.length > 0,
            onSuccess: () => {
                setModalOpen(false);
                setEditingId(null);
                setFotosExistentes([]);
            },
        };

        if (editingId) {
            put(`/repartidores/${editingId}`, options);
        } else {
            post('/repartidores', options);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[{ title: 'Repartidores', href: '/repartidores' }]}
        >
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-foreground">
                            Repartidores
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Gestiona a los conductores, su radio de cobertura y
                            capacidad de repartos
                        </p>
                    </div>
                    <Button
                        onClick={abrirNueva}
                        disabled={candidatos.length === 0}
                    >
                        <PlusCircle className="mr-2 h-4 w-4" />
                        Nuevo repartidor
                    </Button>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Total
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-bold">
                                {repartidores.length}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Disponibles
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-bold text-emerald-500">
                                {
                                    repartidores.filter(
                                        (r) => r.estado === 'disponible',
                                    ).length
                                }
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">
                                Candidatos sin vincular
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-2xl font-bold">
                                {candidatos.length}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Lista de repartidores</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Repartidor</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Vehículo</TableHead>
                                    <TableHead>Radio</TableHead>
                                    <TableHead>Capacidad</TableHead>
                                    <TableHead>Comisión</TableHead>
                                    <TableHead>Última posición</TableHead>
                                    <TableHead>Actualización</TableHead>
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {repartidores.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={9}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            Aún no hay repartidores. Crea el
                                            primero con el botón «Nuevo
                                            repartidor».
                                        </TableCell>
                                    </TableRow>
                                )}
                                {repartidores.map((repartidor) => {
                                    const badge = estadoBadge[
                                        repartidor.estado
                                    ] ?? {
                                        label: repartidor.estado,
                                        className: 'bg-gray-100 text-gray-600',
                                    };
                                    const posicion =
                                        repartidor.lat !== null &&
                                        repartidor.lng !== null
                                            ? `${repartidor.lat.toFixed(4)}, ${repartidor.lng.toFixed(4)}`
                                            : '—';

                                    return (
                                        <TableRow key={repartidor.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-3">
                                                    <div className="flex size-9 items-center justify-center rounded-full bg-muted">
                                                        <UserRound className="size-4 text-muted-foreground" />
                                                    </div>
                                                    <div>
                                                        <p className="font-medium">
                                                            {repartidor.nombre ??
                                                                'Sin nombre'}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {repartidor.email}
                                                        </p>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    className={badge.className}
                                                >
                                                    {badge.label}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {repartidor.usa_vehiculo_personal
                                                    ? [
                                                          repartidor.vehiculo_tipo,
                                                          [
                                                              repartidor.vehiculo_marca,
                                                              repartidor.vehiculo_modelo,
                                                          ]
                                                              .filter(Boolean)
                                                              .join(' '),
                                                          repartidor.vehiculo_patente,
                                                      ]
                                                          .filter(Boolean)
                                                          .join(' · ') ||
                                                      'Vehículo personal'
                                                    : repartidor.vehiculo
                                                      ? [
                                                            repartidor.vehiculo
                                                                .placa,
                                                            repartidor.vehiculo
                                                                .marca,
                                                            repartidor.vehiculo
                                                                .modelo,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')
                                                      : 'Sin asignar'}
                                            </TableCell>
                                            <TableCell>
                                                {repartidor.radio_km.toFixed(1)}{' '}
                                                km
                                            </TableCell>
                                            <TableCell>
                                                {repartidor.pedidos_activos}/
                                                {repartidor.capacidad_max}
                                            </TableCell>
                                            <TableCell>
                                                {Number(
                                                    repartidor.comision_pct ??
                                                        80,
                                                )}
                                                %
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {posicion}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatoFecha(
                                                    repartidor.last_position_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        abrirEditar(repartidor)
                                                    }
                                                >
                                                    <Pencil className="mr-1 h-4 w-4" />
                                                    Editar
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {editingId
                                ? 'Editar repartidor'
                                : 'Nuevo repartidor'}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        {!editingId && (
                            <>
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        type="button"
                                        variant={
                                            data.mode === 'existing'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            setData({
                                                ...data,
                                                mode: 'existing',
                                                user_id: '',
                                            })
                                        }
                                    >
                                        Usuario existente
                                    </Button>
                                    <Button
                                        type="button"
                                        variant={
                                            data.mode === 'new'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            setData({
                                                ...data,
                                                mode: 'new',
                                                user_id: '',
                                            })
                                        }
                                    >
                                        Crear nuevo
                                    </Button>
                                </div>

                                {data.mode === 'existing' ? (
                                    <div className="space-y-2">
                                        <Label htmlFor="user_id">Usuario</Label>
                                        <Select
                                            value={data.user_id}
                                            onValueChange={(value) =>
                                                setData('user_id', value)
                                            }
                                        >
                                            <SelectTrigger id="user_id">
                                                <SelectValue placeholder="Selecciona un usuario" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {candidatos.map((candidato) => (
                                                    <SelectItem
                                                        key={candidato.id}
                                                        value={String(
                                                            candidato.id,
                                                        )}
                                                    >
                                                        {candidato.name} —{' '}
                                                        {candidato.email}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {errors.user_id && (
                                            <p className="text-sm text-red-600">
                                                {errors.user_id}
                                            </p>
                                        )}
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        <div className="space-y-2">
                                            <Label htmlFor="name">
                                                Nombre completo *
                                            </Label>
                                            <Input
                                                id="name"
                                                value={data.name}
                                                onChange={(e) =>
                                                    setData(
                                                        'name',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Ej: Juan Pérez"
                                            />
                                            {errors.name && (
                                                <p className="text-sm text-red-600">
                                                    {errors.name}
                                                </p>
                                            )}
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="email">
                                                Correo electrónico *
                                            </Label>
                                            <Input
                                                id="email"
                                                type="email"
                                                value={data.email}
                                                onChange={(e) =>
                                                    setData(
                                                        'email',
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="repartidor@empresa.cl"
                                            />
                                            {errors.email && (
                                                <p className="text-sm text-red-600">
                                                    {errors.email}
                                                </p>
                                            )}
                                        </div>
                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="password">
                                                    Contraseña
                                                </Label>
                                                <Input
                                                    id="password"
                                                    type="password"
                                                    value={data.password}
                                                    onChange={(e) =>
                                                        setData(
                                                            'password',
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Se genera si se deja vacío"
                                                />
                                                {errors.password && (
                                                    <p className="text-sm text-red-600">
                                                        {errors.password}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="space-y-2">
                                                <Label htmlFor="telefono">
                                                    Teléfono
                                                </Label>
                                                <Input
                                                    id="telefono"
                                                    value={data.telefono}
                                                    onChange={(e) =>
                                                        setData(
                                                            'telefono',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="rut">RUT</Label>
                                            <Input
                                                id="rut"
                                                value={data.rut}
                                                onChange={(e) =>
                                                    setData(
                                                        'rut',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <p className="rounded-md border border-emerald-200 bg-emerald-50 p-2 text-xs text-emerald-800">
                                            El rol <strong>Repartidor</strong> y
                                            la empresa se asignan
                                            automáticamente.
                                        </p>
                                    </div>
                                )}
                            </>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="estado">Estado</Label>
                            <Select
                                value={data.estado}
                                onValueChange={(value) =>
                                    setData('estado', value)
                                }
                            >
                                <SelectTrigger id="estado">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="disponible">
                                        Disponible
                                    </SelectItem>
                                    <SelectItem value="ocupado">
                                        Ocupado
                                    </SelectItem>
                                    <SelectItem value="offline">
                                        Offline
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            {errors.estado && (
                                <p className="text-sm text-red-600">
                                    {errors.estado}
                                </p>
                            )}
                        </div>

                        <div className="space-y-3 rounded-lg border border-slate-200 p-3">
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <input
                                    type="checkbox"
                                    checked={data.usa_vehiculo_personal}
                                    onChange={(e) => {
                                        setData(
                                            'usa_vehiculo_personal',
                                            e.target.checked,
                                        );
                                        if (!e.target.checked) {
                                            setData(
                                                'fotos_vehiculo',
                                                [],
                                            );
                                        }
                                    }}
                                />
                                Usa vehículo personal
                            </label>

                            {data.usa_vehiculo_personal && (
                                <div className="space-y-3">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_tipo">
                                                Tipo de vehículo
                                            </Label>
                                            <Select
                                                value={data.vehiculo_tipo}
                                                onValueChange={(value) =>
                                                    setData(
                                                        'vehiculo_tipo',
                                                        value,
                                                    )
                                                }
                                            >
                                                <SelectTrigger id="vehiculo_tipo">
                                                    <SelectValue placeholder="Seleccionar" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="bicicleta">
                                                        Bicicleta
                                                    </SelectItem>
                                                    <SelectItem value="moto">
                                                        Moto
                                                    </SelectItem>
                                                    <SelectItem value="auto">
                                                        Auto
                                                    </SelectItem>
                                                    <SelectItem value="camioneta">
                                                        Camioneta
                                                    </SelectItem>
                                                    <SelectItem value="pie">
                                                        A pie
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                            {errors.vehiculo_tipo && (
                                                <p className="text-sm text-red-600">
                                                    {errors.vehiculo_tipo}
                                                </p>
                                            )}
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_patente">
                                                Patente / Placa
                                            </Label>
                                            <Input
                                                id="vehiculo_patente"
                                                value={data.vehiculo_patente}
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_patente',
                                                        e.target.value.toUpperCase(),
                                                    )
                                                }
                                                maxLength={20}
                                                placeholder="Ej: AB123CD"
                                            />
                                            {errors.vehiculo_patente && (
                                                <p className="text-sm text-red-600">
                                                    {errors.vehiculo_patente}
                                                </p>
                                            )}
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_marca">
                                                Marca
                                            </Label>
                                            <Input
                                                id="vehiculo_marca"
                                                value={data.vehiculo_marca}
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_marca',
                                                        e.target.value,
                                                    )
                                                }
                                                maxLength={100}
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_modelo">
                                                Modelo
                                            </Label>
                                            <Input
                                                id="vehiculo_modelo"
                                                value={data.vehiculo_modelo}
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_modelo',
                                                        e.target.value,
                                                    )
                                                }
                                                maxLength={100}
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_anio">
                                                Año
                                            </Label>
                                            <Input
                                                id="vehiculo_anio"
                                                type="number"
                                                min="1980"
                                                max={
                                                    new Date().getFullYear() + 1
                                                }
                                                value={data.vehiculo_anio}
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_anio',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {errors.vehiculo_anio && (
                                                <p className="text-sm text-red-600">
                                                    {errors.vehiculo_anio}
                                                </p>
                                            )}
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_color">
                                                Color
                                            </Label>
                                            <Input
                                                id="vehiculo_color"
                                                value={data.vehiculo_color}
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_color',
                                                        e.target.value,
                                                    )
                                                }
                                                maxLength={50}
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="vehiculo_capacidad_carga">
                                                Capacidad de carga (kg)
                                            </Label>
                                            <Input
                                                id="vehiculo_capacidad_carga"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={
                                                    data.vehiculo_capacidad_carga
                                                }
                                                onChange={(e) =>
                                                    setData(
                                                        'vehiculo_capacidad_carga',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {errors.vehiculo_capacidad_carga && (
                                                <p className="text-sm text-red-600">
                                                    {
                                                        errors.vehiculo_capacidad_carga
                                                    }
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    {fotosExistentes.length > 0 && (
                                        <div className="space-y-2">
                                            <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                Fotos guardadas
                                            </p>
                                            <div className="grid grid-cols-3 gap-2">
                                                {fotosExistentes.map(
                                                    (foto) => (
                                                        <div
                                                            key={foto.path}
                                                            className="overflow-hidden rounded-md border"
                                                        >
                                                            <img
                                                                src={foto.url}
                                                                alt="Foto del vehículo"
                                                                className="h-20 w-full object-cover"
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="w-full rounded-none text-xs text-red-600"
                                                                onClick={() =>
                                                                    quitarFotoExistente(
                                                                        foto.path,
                                                                    )
                                                                }
                                                            >
                                                                Quitar
                                                            </Button>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="fotos_vehiculo">
                                            Agregar fotos del vehículo
                                        </Label>
                                        <Input
                                            id="fotos_vehiculo"
                                            type="file"
                                            accept="image/*"
                                            multiple
                                            onChange={(e) => {
                                                const archivos = Array.from(
                                                    e.target.files ?? [],
                                                ).slice(0, 5);
                                                setData(
                                                    'fotos_vehiculo',
                                                    archivos,
                                                );
                                            }}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Hasta 5 imágenes, máximo 4 MB cada
                                            una.
                                        </p>
                                        {errors.fotos_vehiculo && (
                                            <p className="text-sm text-red-600">
                                                {errors.fotos_vehiculo}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="radio_km">
                                    Radio de cobertura (km)
                                </Label>
                                <Input
                                    id="radio_km"
                                    type="number"
                                    step="0.1"
                                    min="0.1"
                                    max="500"
                                    value={data.radio_km}
                                    onChange={(e) =>
                                        setData('radio_km', e.target.value)
                                    }
                                />
                                {errors.radio_km && (
                                    <p className="text-sm text-red-600">
                                        {errors.radio_km}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="capacidad_max">
                                    Capacidad máxima
                                </Label>
                                <Input
                                    id="capacidad_max"
                                    type="number"
                                    min="1"
                                    max="999"
                                    value={data.capacidad_max}
                                    onChange={(e) =>
                                        setData('capacidad_max', e.target.value)
                                    }
                                />
                                {errors.capacidad_max && (
                                    <p className="text-sm text-red-600">
                                        {errors.capacidad_max}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="comision_pct">
                                    Comisión del repartidor (%)
                                </Label>
                                <Input
                                    id="comision_pct"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    value={data.comision_pct}
                                    onChange={(e) =>
                                        setData('comision_pct', e.target.value)
                                    }
                                />
                                {errors.comision_pct && (
                                    <p className="text-sm text-red-600">
                                        {errors.comision_pct}
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setModalOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    (!editingId &&
                                        (data.mode === 'existing'
                                            ? !data.user_id
                                            : !data.name.trim() ||
                                              !data.email.trim()))
                                }
                            >
                                {processing
                                    ? 'Guardando...'
                                    : editingId
                                      ? 'Guardar cambios'
                                      : 'Crear repartidor'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
