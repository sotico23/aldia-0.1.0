<?php

namespace App\Imports;

use App\Models\Almacen;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Support\EmpleadoContact;
use App\Support\RepartidorVehicleData;
use App\Support\RepartidorVehiclePhotos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class EmpleadosImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void
    {
        $ownerId = Auth::user()->getOwnerId();
        $defaultCountry = EmpleadoContact::defaultCountryCode(Auth::user());

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $email = $row['email'] ?? null;
            $nombre = $row['nombre'] ?? null;

            if (empty($nombre) && empty($id) && empty($email)) {
                continue;
            }

            // Resolve Almacen by code or name
            $almacenId = null;
            $codigoAlmacen = $row['codigo_almacen'] ?? $row['almacen'] ?? null;
            if (! empty($codigoAlmacen)) {
                $almacen = Almacen::where('owner_id', $ownerId)
                    ->where(function ($q) use ($codigoAlmacen) {
                        $q->where('codigo', $codigoAlmacen)
                            ->orWhere('nombre', $codigoAlmacen);
                    })->first();
                $almacenId = $almacen?->id;
            }

            // Map variables, taking care of potential accent/space variations in keys
            $rut = $row['rut'] ?? null;
            $telefono = $row['telefono'] ?? null;
            $telefonoPais = $row['telefono_pais'] ?? null;
            $telefonoNumero = $row['telefono_numero'] ?? null;
            $cargo = $row['cargo'] ?? null;
            $departamento = $row['departamento'] ?? null;

            $salario = isset($row['salario']) && is_numeric($row['salario']) ? $row['salario'] : null;
            $sueldoLiquido = isset($row['sueldo_liquido_pactado']) && is_numeric($row['sueldo_liquido_pactado'])
                ? $row['sueldo_liquido_pactado']
                : ($row['sueldo_liquido'] ?? null);

            $estado = $row['estado'] ?? 'Activo';
            $fechaContratacion = ! empty($row['fecha_contratacion']) ? $row['fecha_contratacion'] : null;
            $fechaNacimiento = ! empty($row['fecha_nacimiento']) ? $row['fecha_nacimiento'] : null;

            $nacionalidad = $row['nacionalidad'] ?? null;
            $nacionalidadCodigo = $row['nacionalidad_codigo'] ?? null;
            $estadoCivil = $row['estado_civil'] ?? $row['estado_civil'] ?? null;
            $direccion = $row['direccion'] ?? $row['direccion'] ?? null;
            $comuna = $row['comuna'] ?? null;

            $afp = $row['afp'] ?? null;
            $sistemaSalud = $row['sistema_salud'] ?? $row['sistema_salud'] ?? null;
            $isapreNombre = $row['isapre_nombre'] ?? $row['isapre_nombre'] ?? null;

            $bancoNombre = $row['banco_nombre'] ?? $row['banco'] ?? null;
            $bancoTipoCuenta = $row['banco_tipo_cuenta'] ?? $row['tipo_cuenta'] ?? null;
            $bancoNumeroCuenta = $row['banco_numero_cuenta'] ?? $row['cuenta_bancaria'] ?? $row['numero_cuenta'] ?? null;

            $horaEntrada = $row['hora_entrada'] ?? null;
            $horaSalida = $row['hora_salida'] ?? null;
            $notas = $row['notas'] ?? null;

            $contactoInput = [];

            if (filled($nacionalidadCodigo)) {
                $contactoInput['nacionalidad_codigo'] = $nacionalidadCodigo;
            }

            if (filled($nacionalidad)) {
                $contactoInput['nacionalidad'] = $nacionalidad;
            }

            if (filled($telefonoNumero)) {
                $contactoInput['telefono_pais'] = $telefonoPais;
                $contactoInput['telefono_numero'] = $telefonoNumero;
            } elseif (filled($telefono)) {
                $contactoInput['telefono'] = $telefono;
            }

            $contacto = EmpleadoContact::normalize($contactoInput, $defaultCountry);
            $camposContacto = [];

            foreach (['nacionalidad', 'nacionalidad_codigo', 'telefono', 'telefono_pais', 'telefono_numero'] as $campo) {
                $camposContacto[$campo] = $contacto[$campo] ?? null;
            }

            $match = [];
            if ($id) {
                $match = ['id' => $id, 'creator_id' => $ownerId];
            } elseif ($email) {
                $match = ['email' => $email, 'creator_id' => $ownerId];
            } else {
                $match = ['nombre' => $nombre, 'apellido' => $row['apellido'] ?? '', 'creator_id' => $ownerId];
            }

            $empleado = Empleado::updateOrCreate(
                $match,
                array_merge([
                    'creator_id' => $ownerId,
                    'owner_id' => $ownerId,
                    'almacen_id' => $almacenId,
                    'nombre' => $nombre ?? ($id ? Empleado::find($id)?->nombre : 'Sin Nombre'),
                    'apellido' => $row['apellido'] ?? '',
                    'email' => $email ?? ($id ? Empleado::find($id)?->email : ''),
                    'rut' => $rut,
                    'cargo' => $cargo,
                    'departamento' => $departamento,
                    'salario' => $salario,
                    'sueldo_liquido_pactado' => $sueldoLiquido,
                    'estado' => $estado,
                    'fecha_contratacion' => $fechaContratacion,
                    'fecha_nacimiento' => $fechaNacimiento,
                    'estado_civil' => $estadoCivil,
                    'direccion' => $direccion,
                    'comuna' => $comuna,
                    'afp' => $afp,
                    'sistema_salud' => $sistemaSalud,
                    'isapre_nombre' => $isapreNombre,
                    'banco_nombre' => $bancoNombre,
                    'banco_tipo_cuenta' => $bancoTipoCuenta,
                    'banco_numero_cuenta' => $bancoNumeroCuenta,
                    'hora_entrada' => $horaEntrada,
                    'hora_salida' => $horaSalida,
                    'notas' => $notas,
                ], $camposContacto)
            );

            $this->actualizarVehiculoRepartidor($empleado, $row);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function actualizarVehiculoRepartidor(Empleado $empleado, array $row): void
    {
        $repartidor = $empleado->user?->repartidor;

        if (! $repartidor instanceof Repartidor) {
            return;
        }

        $datos = [];

        foreach (RepartidorVehicleData::FIELDS as $campo) {
            if (array_key_exists($campo, $row)) {
                $datos[$campo] = $row[$campo];
            }
        }

        $datos = RepartidorVehicleData::payload($datos);

        if (array_key_exists('usa_vehiculo_personal', $row)) {
            $usaVehiculoPersonal = RepartidorVehicleData::parseBoolean($row['usa_vehiculo_personal']);

            if ($usaVehiculoPersonal !== null) {
                $datos['usa_vehiculo_personal'] = $usaVehiculoPersonal;
            }
        }

        $capacidad = $row['capacidad_max'] ?? $row['capacidad_max_pedidos'] ?? null;

        if (is_numeric($capacidad)) {
            $datos['capacidad_max'] = max(1, (int) $capacidad);
        }

        if (array_key_exists('vehiculo_fotos', $row)) {
            $datos['vehiculo_fotos'] = $this->parsearFotos($row['vehiculo_fotos']);
        }

        if ($datos === []) {
            return;
        }

        $usaPersonal = $datos['usa_vehiculo_personal'] ?? (bool) $repartidor->usa_vehiculo_personal;
        $fotosAnteriores = is_array($repartidor->vehiculo_fotos) ? $repartidor->vehiculo_fotos : [];
        $fotosEnviadas = array_key_exists('vehiculo_fotos', $datos);
        $fotosFinales = $usaPersonal && $fotosEnviadas ? $datos['vehiculo_fotos'] : [];

        if ($fotosEnviadas || ! $usaPersonal) {
            foreach ($fotosAnteriores as $fotoAnterior) {
                if (! in_array($fotoAnterior, $fotosFinales, true)) {
                    RepartidorVehiclePhotos::delete([$fotoAnterior]);
                }
            }
        }

        if (! $usaPersonal) {
            $datos = array_merge(
                RepartidorVehicleData::emptyPayload(),
                ['capacidad_max' => $datos['capacidad_max'] ?? $repartidor->capacidad_max],
                ['usa_vehiculo_personal' => false, 'vehiculo_fotos' => []],
            );
        }

        $repartidor->fill($datos)->save();
    }

    /**
     * @return list<string>
     */
    private function parsearFotos(mixed $valor): array
    {
        if (is_array($valor)) {
            return array_values(array_filter($valor, fn (mixed $foto): bool => is_string($foto) && trim($foto) !== ''));
        }

        if ($valor === null || trim((string) $valor) === '') {
            return [];
        }

        $decoded = json_decode((string) $valor, true);

        if (is_array($decoded)) {
            return array_values(array_filter($decoded, fn (mixed $foto): bool => is_string($foto) && trim($foto) !== ''));
        }

        return array_values(array_filter(
            array_map('trim', explode(',', (string) $valor)),
            fn (string $foto): bool => $foto !== '',
        ));
    }
}
