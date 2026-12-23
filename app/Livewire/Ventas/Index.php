<?php

namespace App\Livewire\Ventas;

use App\Enums\Currency;
use App\Helpers\SearchHelper;
use App\Http\Controllers\Backend\EntregaController;
use App\Http\Controllers\Backend\VentaController;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Cupon;
use App\Models\Producto;
use App\Models\Venta;
use App\Services\TelegramSalesAutomation;
use App\Traits\RecuerdaVistaListado;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Ventas')]
class Index extends Component
{
    use RecuerdaVistaListado, WithFileUploads, WithPagination;

    private const CLAVE_LISTADO = 'ventas';

    public string $busqueda = '';

    public string $estado = '';

    public string $cliente = '';

    public string $desde = '';

    public string $hasta = '';

    public string $periodo = 'mes';

    public string $orden = 'fecha';

    public string $direccion = 'desc';

    public bool $formOpen = false;

    #[Locked]
    public ?int $editando = null;

    #[Locked]
    public ?int $detalle = null;

    #[Locked]
    public ?int $ventaEntrega = null;

    public array $form = [];

    public array $envio = [];

    public $archivo = null;

    public string $mensaje = '';

    public function boot(): void
    {
        Gate::authorize('viewAny', Venta::class);
    }

    public function mount(): void
    {
        $draft = request()->query('borrador_bot');
        if (! is_string($draft) || ! preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $draft)) {
            return;
        }

        Gate::authorize('create', Venta::class);
        $user = auth()->user();
        $rows = Cache::get(TelegramSalesAutomation::draftKey($user->getOwnerId(), $user->id, $draft));
        if (! $rows) {
            $this->mensaje = 'El borrador expiró o no está disponible para tu usuario.';

            return;
        }

        $this->abrirFormulario();
        $this->form['numero_factura'] = 'V-TG-'.$draft;
        $unmatched = [];
        foreach ($rows as $row) {
            $this->agregarProducto();
            $index = array_key_last($this->form['productos']);
            $this->form['productos'][$index]['cantidad'] = $row['cantidad'];
            $this->seleccionarProducto($index, (string) $row['producto_id']);
            if ($this->form['productos'][$index]['producto_id'] === '') {
                $unmatched[] = $row['texto'];
            }
        }
        $this->mensaje = 'Borrador de Telegram. Revisa los datos y guarda la venta para confirmarla.';
        if ($unmatched !== []) {
            $this->form['notas'] = 'Productos para identificar: '.implode(', ', $unmatched);
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['busqueda', 'estado', 'cliente', 'desde', 'hasta'], true)) {
            $this->resetPage();
        }

        if (preg_match('/^form\.productos\.(\d+)\.producto_id$/', $property, $matches)) {
            $index = (int) $matches[1];
            $this->seleccionarProducto($index, (string) ($this->form['productos'][$index]['producto_id'] ?? ''));
        }

        if (preg_match('/^form\.productos\.(\d+)\.(cantidad|precio_unitario)$/', $property, $matches)) {
            $index = (int) $matches[1];
            $producto = Producto::where('owner_id', auth()->user()->getOwnerId())
                ->find($this->form['productos'][$index]['producto_id'] ?? null);
            $decimales = $this->decimalesMoneda($this->form['currency'] ?? null);

            $this->form['productos'][$index][$matches[2]] = $matches[2] === 'cantidad'
                ? $this->normalizarCantidad($this->form['productos'][$index]['cantidad'] ?? 1, $producto)
                : $this->normalizarNumero($this->form['productos'][$index]['precio_unitario'] ?? 0, $decimales);
        }

        if ($property === 'form.valor_descuento' && ($this->form['tipo_descuento'] ?? 'monto') !== 'porcentaje') {
            $this->form['valor_descuento'] = $this->normalizarNumero(
                $this->form['valor_descuento'] ?? 0,
                $this->decimalesMoneda($this->form['currency'] ?? null),
            );
        }

        if ($property === 'form.currency') {
            $decimales = $this->decimalesMoneda($this->form['currency'] ?? null);
            foreach ($this->form['productos'] ?? [] as $index => $item) {
                $this->form['productos'][$index]['precio_unitario'] = $this->normalizarNumero($item['precio_unitario'] ?? 0, $decimales);
            }
            if (($this->form['tipo_descuento'] ?? 'monto') === 'monto') {
                $this->form['valor_descuento'] = $this->normalizarNumero($this->form['valor_descuento'] ?? 0, $decimales);
            }
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset('busqueda', 'estado', 'cliente', 'desde', 'hasta');
        $this->resetPage();
    }

    public function ordenar(string $campo): void
    {
        if (! in_array($campo, ['numero', 'fecha', 'estado', 'total'], true)) {
            return;
        }

        $this->direccion = $this->orden === $campo && $this->direccion === 'asc' ? 'desc' : 'asc';
        $this->orden = $campo;
        $this->resetPage();
    }

    public function ver(int $id): void
    {
        $this->detalle = $this->ventas()->findOrFail($id)->id;
    }

    public function cerrarDetalle(): void
    {
        $this->reset('detalle');
    }

    public function prepararEntrega(int $id): void
    {
        $this->autorizarEntrega();
        $venta = $this->ventasParaEntrega()->with('cliente')->findOrFail($id);
        $pedidoOrigen = $venta->pedidoOrigen();
        abort_if($venta->repartoRegistrado(), 409, 'El pedido ya está en reparto.');
        $entregaOrigen = $venta->entrega;
        $this->resetValidation();
        $this->ventaEntrega = $venta->id;
        $this->envio = [
            'cliente' => $venta->delivery_recipient_name
                ?: $pedidoOrigen?->nombre_cliente
                ?: $entregaOrigen?->cliente
                ?: $venta->cliente?->nombre,
            'direccion' => $venta->delivery_address
                ?: $pedidoOrigen?->direccion_cliente
                ?: $entregaOrigen?->direccion
                ?: collect([
                    $venta->cliente?->direccion,
                    $venta->cliente?->comuna,
                    $venta->cliente?->ciudad,
                    $venta->cliente?->region,
                ])->filter()->join(', '),
            'fecha_entrega' => now()->toDateString(),
            'estado_asignacion' => 'asignado',
            'ganancia_repartidor' => '',
            'repartidor_id' => '',
            'notas' => '',
        ];
    }

    public function cerrarEntrega(): void
    {
        $this->reset('ventaEntrega', 'envio');
        $this->resetValidation();
    }

    public function enviarEntrega(EntregaController $controller): void
    {
        $this->autorizarEntrega();
        $venta = $this->ventasParaEntrega()->findOrFail($this->ventaEntrega);
        abort_if($venta->repartoRegistrado(), 409, 'El pedido ya está en reparto.');
        $datos = $this->validate([
            'envio.cliente' => 'nullable|string|max:255',
            'envio.direccion' => 'required|string|max:1000',
            'envio.fecha_entrega' => 'required|date',
            'envio.estado_asignacion' => 'required|in:asignado,libre',
            'envio.ganancia_repartidor' => 'exclude_unless:envio.estado_asignacion,libre|required|integer|min:1|max:99999999',
            'envio.repartidor_id' => 'required_if:envio.estado_asignacion,asignado|nullable|integer',
            'envio.notas' => 'nullable|string|max:1000',
        ], [], ['envio.ganancia_repartidor' => 'pago al repartidor'])['envio'];

        if ($datos['estado_asignacion'] === 'asignado' && ! collect($controller->repartidoresDisponibles($venta->owner_id))->contains('id', (int) $datos['repartidor_id'])) {
            $this->addError('envio.repartidor_id', 'El repartidor seleccionado ya no está disponible.');

            return;
        }

        $controller->crearEntrega(Request::create('/entregas', 'POST', [
            ...$datos,
            'repartidor_id' => $datos['estado_asignacion'] === 'asignado' ? $datos['repartidor_id'] : null,
            'venta_id' => $venta->id,
            'estado' => 'pendiente',
        ]));
        $this->cerrarEntrega();
        $this->mensaje = 'Venta enviada a reparto.';
    }

    public function nueva(): void
    {
        Gate::authorize('create', Venta::class);
        $this->abrirFormulario();
        $this->agregarProducto();
    }

    public function editar(int $id): void
    {
        $venta = $this->ventas()->with(['detalleVentas.producto', 'almacenes'])->findOrFail($id);
        Gate::authorize('update', $venta);
        $this->abrirFormulario($venta);
    }

    public function cerrarFormulario(): void
    {
        $this->reset('formOpen', 'form', 'editando');
        $this->resetValidation();
    }

    public function agregarProducto(): void
    {
        $this->form['productos'][] = [
            'producto_id' => '',
            'cantidad' => 1,
            'precio_unitario' => 0,
            'cantidad_retornada' => null,
        ];
    }

    public function quitarProducto(int $index): void
    {
        unset($this->form['productos'][$index]);
    }

    public function seleccionarProducto(int $index, string $productoId): void
    {
        if (! $this->formOpen || ! isset($this->form['productos'][$index])) {
            return;
        }

        $producto = ctype_digit($productoId)
            ? Producto::where('owner_id', auth()->user()->getOwnerId())->find((int) $productoId)
            : null;
        $decimales = $this->decimalesMoneda($this->form['currency'] ?? null);
        $item = &$this->form['productos'][$index];
        if ((string) ($item['producto_id'] ?? '') !== $productoId) {
            $item['cantidad_retornada'] = null;
        }
        $item['producto_id'] = $producto ? (string) $producto->id : '';
        $item['precio_unitario'] = $this->normalizarNumero($producto?->precio_venta ?? 0, $decimales);
        $item['cantidad'] = $this->normalizarCantidad($item['cantidad'] ?? 1, $producto);
    }

    public function guardar(VentaController $controller): void
    {
        $venta = $this->editando === null ? null : $this->ventas()->findOrFail($this->editando);
        $venta ? Gate::authorize('update', $venta) : Gate::authorize('create', Venta::class);

        $datos = $this->form;
        if ($venta && ($datos['estado'] ?? null) === $venta->estado) {
            unset($datos['estado']);
        }
        $datos['cliente_id'] = ($datos['cliente_tipo'] ?? null) === 'generico'
            ? null
            : (($datos['cliente_id'] ?? null) ?: null);
        $decimales = $this->decimalesMoneda($datos['currency'] ?? null);
        $idsProductos = array_values(array_filter(array_map(
            fn (array $item): int => (int) ($item['producto_id'] ?? 0),
            $datos['productos'] ?? [],
        )));
        $productosForm = Producto::where('owner_id', auth()->user()->getOwnerId())
            ->whereIn('id', $idsProductos)
            ->get()
            ->keyBy('id');
        $datos['productos'] = array_map(function (array $item) use ($decimales, $productosForm): array {
            $producto = $productosForm->get((int) ($item['producto_id'] ?? 0));

            return [
                ...$item,
                'cantidad' => $this->normalizarCantidad($item['cantidad'] ?? 1, $producto),
                'precio_unitario' => $this->normalizarNumero($item['precio_unitario'] ?? 0, $decimales),
                'cantidad_retornada' => ($item['cantidad_retornada'] ?? '') === '' ? null : $item['cantidad_retornada'],
            ];
        }, array_values($datos['productos'] ?? []));
        if (array_key_exists('valor_descuento', $datos)) {
            $datos['valor_descuento'] = $this->normalizarNumero(
                $datos['valor_descuento'] ?? 0,
                ($datos['tipo_descuento'] ?? 'monto') === 'porcentaje' ? 2 : $decimales,
            );
        }
        $request = Request::create('/ventas', 'POST', $datos);

        if ($venta) {
            $controller->actualizarVenta($request, $venta);
        } else {
            $controller->crearVenta($request);
        }

        $this->cerrarFormulario();
        $this->mensaje = $venta ? 'Venta actualizada.' : 'Venta creada.';
        $this->resetPage();
    }

    public function cambiarEstado(int $id, string $estado, VentaController $controller): void
    {
        $venta = $this->ventas()->findOrFail($id);
        $controller->cambiarEstado(Request::create('/ventas', 'PATCH', ['estado' => $estado]), $venta);
        $this->mensaje = 'Estado actualizado.';
        $this->resetPage();
    }

    public function eliminar(int $id, VentaController $controller): void
    {
        $controller->eliminarVenta($this->ventas()->findOrFail($id));
        $this->reset('detalle');
        $this->mensaje = 'Venta eliminada.';
        $this->resetPage();
    }

    public function importar(VentaController $controller): void
    {
        Gate::authorize('ventas.ventas.import');
        $this->validate(['archivo' => 'required|file|mimes:csv,txt,xlsx,xls|max:12288']);
        $this->mensaje = $controller->importarVentas(Request::create('/ventas/import', 'POST', [], [], ['archivo' => $this->archivo]));
        $this->reset('archivo');
        $this->resetPage();
    }

    public function render(): View
    {
        $base = $this->ventas();
        $filtros = (clone $base)
            ->when($this->estado !== '', fn (Builder $query) => $query->where('estado', $this->estado))
            ->when(ctype_digit($this->cliente), fn (Builder $query) => $query->where('cliente_id', $this->cliente))
            ->when($this->fechaValida($this->desde), fn (Builder $query) => $query->whereDate('fecha', '>=', $this->desde))
            ->when($this->fechaValida($this->hasta), fn (Builder $query) => $query->whereDate('fecha', '<=', $this->hasta));
        $termino = trim($this->busqueda);
        if ($termino !== '') {
            $like = '%'.SearchHelper::escapeLike(mb_substr($termino, 0, 120)).'%';
            $filtros->where(fn (Builder $query) => $query->where('numero', 'like', $like)
                ->orWhere('notas', 'like', $like)
                ->orWhereHas('cliente', fn (Builder $cliente) => $cliente->where('nombre', 'like', $like)->orWhere('rut', 'like', $like)));
        }

        $orden = in_array($this->orden, ['numero', 'fecha', 'estado', 'total'], true) ? $this->orden : 'fecha';
        $owner = auth()->user()->getOwnerId();
        $clientes = Cliente::where('owner_id', $owner);
        if (auth()->user()->isCliente()) {
            $clientes->whereKey(auth()->user()->getClienteActual()?->id ?? 0);
        }

        $ventas = $filtros->with(['cliente:id,nombre,telefono', 'almacen:id,nombre'])
            ->with('entrega')
            ->orderBy($orden, $this->direccion === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->paginate(15);
        Venta::cargarPedidosOrigen($ventas->getCollection());
        $grupos = [
            'pagadas' => $ventas->getCollection()
                ->filter(fn (Venta $venta): bool => $venta->estado === 'pagada')
                ->values(),
            'no-pagadas' => $ventas->getCollection()
                ->filter(fn (Venta $venta): bool => $venta->estado !== 'pagada')
                ->values(),
        ];

        $productos = $this->formOpen ? Producto::where('owner_id', $owner)
            ->where(fn (Builder $query) => $query->where('activo', true)->orWhereIn('id', array_column($this->form['productos'] ?? [], 'producto_id')))
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'codigo', 'envase_retornable', 'envase_producto_id', 'medida_pesable', 'unidad_medida']) : collect();

        return view('livewire.ventas.index', [
            'ventas' => $ventas,
            'grupos' => $grupos,
            'resumen' => (clone $base)->selectRaw("COUNT(*) AS total, COUNT(CASE WHEN estado = 'pagada' THEN 1 END) AS pagadas, COUNT(CASE WHEN estado = 'pendiente' THEN 1 END) AS pendientes, COALESCE(SUM(CASE WHEN estado = 'pagada' THEN total ELSE 0 END), 0) AS ingresos")->first(),
            'metricas' => $this->metricasVentas($base),
            'clientes' => $clientes->where(fn (Builder $query) => $query->where('activo', true)->orWhere('id', (int) ($this->form['cliente_id'] ?? 0)))->orderBy('nombre')->get(['id', 'nombre']),
            'almacenes' => $this->formOpen ? Almacen::where('owner_id', $owner)
                ->where(fn (Builder $query) => $query->where('activo', true)->orWhereIn('id', $this->form['almacen_ids'] ?? []))->orderBy('nombre')->get(['id', 'nombre']) : collect(),
            'productos' => $productos,
            'totalFormulario' => $this->formOpen ? $this->calcularTotalFormulario($productos) : 0,
            'ventaDetalle' => $this->detalle === null ? null : $base->with(['cliente', 'almacen', 'detalleVentas.producto', 'almacenes', 'egresosMarketplace.sourceWarehouse'])->find($this->detalle),
            'repartidores' => $this->ventaEntrega === null ? [] : app(EntregaController::class)->repartidoresDisponibles($owner),
            'moneda' => Currency::fromCountry(auth()->user()->country ?? 'CL')->value,
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Ventas', 'href' => route('ventas.index')]],
        ]);
    }

    private function calcularTotalFormulario(Collection $productos): float
    {
        $catalogo = $productos->keyBy('id');
        $items = array_values(array_filter($this->form['productos'] ?? [],
            fn (array $item): bool => $catalogo->has((int) ($item['producto_id'] ?? 0))));
        $envasesIds = collect($items)->map(function (array $item) use ($catalogo): ?int {
            $producto = $catalogo->get((int) $item['producto_id']);

            return $producto->envase_retornable ? $producto->envase_producto_id : null;
        })->filter()->unique();
        $envases = $envasesIds->isEmpty() ? collect() : Producto::where('owner_id', auth()->user()->getOwnerId())
            ->whereIn('id', $envasesIds)->pluck('precio_venta', 'id');

        $subtotal = 0.0;
        foreach ($items as $item) {
            $producto = $catalogo->get((int) $item['producto_id']);
            $cantidad = (float) $item['cantidad'];
            $subtotal += round($cantidad * (float) $item['precio_unitario']);
            if ($producto->envase_retornable && ($this->editando !== null || $producto->envase_producto_id != $producto->id)) {
                $pendientes = max(0, $cantidad - (float) ($item['cantidad_retornada'] ?? 0));
                $subtotal += round($pendientes * (float) $envases->get($producto->envase_producto_id, 0));
            }
        }

        $valorDescuento = max(0, (float) ($this->form['valor_descuento'] ?? 0));
        $descuento = ($this->form['tipo_descuento'] ?? 'monto') === 'porcentaje'
            ? round($subtotal * $valorDescuento / 100)
            : round($valorDescuento);

        $codigo = trim((string) ($this->form['cupon_codigo'] ?? ''));
        if ($this->editando === null && $codigo !== '' && $items !== []) {
            $cupon = Cupon::where('codigo', $codigo)->active()->with('productos:id,nombre,precio_venta')->first();
            if ($cupon?->validar($subtotal, auth()->id())) {
                $descuento += $cupon->calcularDescuentoProductos($items);
            }
        }

        $base = max(0, $subtotal - round($descuento));

        return $base + (($this->form['incluye_iva'] ?? true) ? round($base * config('taxes.iva_rate')) : 0);
    }

    private function abrirFormulario(?Venta $venta = null): void
    {
        $this->resetValidation();
        $this->editando = $venta?->id;
        $currency = $venta?->currency ?? Currency::fromCountry(auth()->user()->country ?? 'CL')->value;
        $decimales = $this->decimalesMoneda($currency);
        $tipoDescuento = $venta?->tipo_descuento ?? 'monto';
        $this->form = [
            'numero_factura' => $venta?->numero ?? ('V-'.str()->ulid()),
            'cliente_id' => $venta?->cliente_id ?? '',
            'cliente_tipo' => 'existente',
            'cliente_nombre' => '',
            'cliente_rut' => '',
            'cliente_telefono' => '',
            'cliente_direccion' => '',
            'fecha' => $venta?->fecha?->toDateString() ?? now()->toDateString(),
            'estado' => $venta?->estado ?? 'pendiente',
            'metodo_pago' => $venta?->metodo_pago ?? 'efectivo',
            'tipo_documento' => $venta?->tipo_documento ?? 'boleta',
            'incluye_iva' => $venta ? (bool) $venta->incluye_iva : true,
            'tipo_descuento' => $tipoDescuento,
            'valor_descuento' => $this->normalizarNumero(
                $venta?->valor_descuento ?? 0,
                $tipoDescuento === 'porcentaje' ? 2 : $decimales,
            ),
            'cupon_codigo' => '',
            'notas' => $venta?->notas ?? '',
            'currency' => $currency,
            'almacen_ids' => $venta
                ? $venta->almacenes->pluck('id')->whenEmpty(fn (Collection $ids) => $ids->merge(array_filter([$venta->almacen_id])))->map(fn ($id) => (string) $id)->all()
                : [],
            'productos' => $venta?->detalleVentas->map(fn ($item) => [
                'producto_id' => $item->producto_id,
                'cantidad' => $this->normalizarCantidad($item->cantidad, $item->producto),
                'precio_unitario' => $this->normalizarNumero($item->precio_unitario, $decimales),
                'cantidad_retornada' => $item->cantidad_retornada,
            ])->all() ?? [],
        ];
        $this->formOpen = true;
    }

    private function decimalesMoneda(?string $currency): int
    {
        return Currency::tryFrom((string) $currency)?->decimals()
            ?? Currency::fromCountry(auth()->user()->country ?? 'CL')->decimals();
    }

    private function normalizarNumero(mixed $valor, int $decimales = 0): int|float
    {
        if ($decimales === 0) {
            // Para monedas sin decimales (CLP) se descartan los centavos en
            // lugar de redondear: 1599,98 debe quedar como 1599.
            return (int) ((float) $valor);
        }

        $redondeado = round((float) $valor, $decimales);

        return $redondeado == (int) $redondeado ? (int) $redondeado : $redondeado;
    }

    private function normalizarCantidad(mixed $valor, ?Producto $producto = null): int|float
    {
        $esPesable = $producto !== null
            && ($producto->medida_pesable || in_array($producto->unidad_medida, ['kg', 'lt'], true));
        $numero = (float) $valor;

        if (! $esPesable || $numero == (int) $numero) {
            return max(1, (int) $numero);
        }

        return round($numero, 3);
    }

    private function ventas(): Builder
    {
        $user = auth()->user();

        return Venta::where('owner_id', $user->getOwnerId())
            ->when($user->isCliente(), fn (Builder $query) => $query->where('cliente_id', $user->getClienteActual()?->id ?? 0));
    }

    private function ventasParaEntrega(): Builder
    {
        return $this->ventas()->whereIn('estado', Venta::ESTADOS_PARA_ENTREGA)->whereDoesntHave('entrega');
    }

    private function autorizarEntrega(): void
    {
        Gate::authorize('flota.entregas.viewAny');
        Gate::authorize('flota.entregas.create');
    }

    private function fechaValida(string $fecha): bool
    {
        $partes = explode('-', $fecha);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha) && checkdate((int) $partes[1], (int) $partes[2], (int) $partes[0]);
    }

    /**
     * Calcula las métricas actuales y la proyección de ventas para el periodo seleccionado.
     *
     * @return array{
     *     actuales: array<int, array{label: string, monto: float, cantidad: int, pagado: float}>,
     *     proyeccion: array<int, array{label: string, monto: float}>,
     *     resumen: array{
     *         monto_actual: float,
     *         cantidad_actual: int,
     *         ticket_promedio: float,
     *         pagado_actual: float,
     *         variacion_actual: ?float,
     *         proximo_monto: float,
     *         total_proyectado: float,
     *         variacion_proyectada: ?float
     *     }
     * }
     */
    private function metricasVentas(Builder $ventas): array
    {
        $hoy = CarbonImmutable::today();
        $cantidadActual = 6;
        $cantidadProyeccion = 3;

        $rangos = collect(range($cantidadActual - 1, 0))->map(fn (int $paso): array => $this->rangoPeriodo($hoy, $paso));

        $registros = (clone $ventas)
            ->whereBetween('fecha', [$rangos->first()['desde'], $rangos->last()['hasta']])
            ->selectRaw("DATE(fecha) AS dia, SUM(total) AS monto, COUNT(*) AS cantidad, SUM(CASE WHEN estado = 'pagada' THEN total ELSE 0 END) AS pagado")
            ->groupBy('dia')
            ->get()
            ->keyBy('dia');

        $actuales = $rangos->map(function (array $rango) use ($registros): array {
            $desde = $rango['desde']->toDateString();
            $hasta = $rango['hasta']->toDateString();
            $delRango = $registros->filter(fn ($registro, string $dia): bool => $dia >= $desde && $dia <= $hasta);

            return [
                'label' => $rango['label'],
                'monto' => (float) $delRango->sum('monto'),
                'cantidad' => (int) $delRango->sum('cantidad'),
                'pagado' => (float) $delRango->sum('pagado'),
            ];
        })->values();

        $proyeccion = collect($this->proyectarSerie($actuales->pluck('monto')->all(), $cantidadProyeccion))
            ->map(fn (float $monto, int $indice): array => [
                'label' => $this->etiquetaPeriodoFuturo($hoy, $indice + 1),
                'monto' => round($monto, 2),
            ])
            ->values();

        $ultimo = $actuales->last();
        $anterior = $actuales->count() > 1 ? $actuales->get($actuales->count() - 2) : null;
        $proximo = (float) ($proyeccion->first()['monto'] ?? 0);
        $montoUltimo = (float) ($ultimo['monto'] ?? 0);
        $cantidadUltimo = (int) ($ultimo['cantidad'] ?? 0);

        return [
            'actuales' => $actuales->all(),
            'proyeccion' => $proyeccion->all(),
            'resumen' => [
                'monto_actual' => $montoUltimo,
                'cantidad_actual' => $cantidadUltimo,
                'ticket_promedio' => $cantidadUltimo > 0 ? $montoUltimo / $cantidadUltimo : 0.0,
                'pagado_actual' => (float) ($ultimo['pagado'] ?? 0),
                'variacion_actual' => $this->variacionPorcentual((float) ($anterior['monto'] ?? 0), $montoUltimo),
                'proximo_monto' => $proximo,
                'total_proyectado' => (float) $proyeccion->sum('monto'),
                'variacion_proyectada' => $this->variacionPorcentual($montoUltimo, $proximo),
            ],
        ];
    }

    /**
     * @return array{desde: CarbonImmutable, hasta: CarbonImmutable, label: string}
     */
    private function rangoPeriodo(CarbonImmutable $hoy, int $paso): array
    {
        return match ($this->periodo) {
            'dia' => [
                'desde' => $hoy->subDays($paso)->startOfDay(),
                'hasta' => $hoy->subDays($paso)->endOfDay(),
                'label' => $hoy->subDays($paso)->format('d/m'),
            ],
            'semana' => [
                'desde' => $hoy->subWeeks($paso)->startOfWeek(),
                'hasta' => $hoy->subWeeks($paso)->endOfWeek(),
                'label' => $hoy->subWeeks($paso)->startOfWeek()->format('d/m'),
            ],
            default => [
                'desde' => $hoy->startOfMonth()->subMonths($paso)->startOfMonth(),
                'hasta' => $hoy->startOfMonth()->subMonths($paso)->endOfMonth(),
                'label' => $hoy->startOfMonth()->subMonths($paso)->format('m/Y'),
            ],
        };
    }

    private function etiquetaPeriodoFuturo(CarbonImmutable $hoy, int $paso): string
    {
        return match ($this->periodo) {
            'dia' => $hoy->addDays($paso)->format('d/m'),
            'semana' => $hoy->startOfWeek()->addWeeks($paso)->format('d/m'),
            default => $hoy->startOfMonth()->addMonths($paso)->format('m/Y'),
        };
    }

    /**
     * Proyecta los siguientes valores con regresión lineal simple sobre la serie histórica.
     *
     * @param  array<int, float>  $valores
     * @return array<int, float>
     */
    private function proyectarSerie(array $valores, int $pasos): array
    {
        $n = count($valores);
        $total = array_sum($valores);
        if ($n === 0 || $total <= 0) {
            return array_fill(0, $pasos, 0.0);
        }

        $xMedia = ($n - 1) / 2;
        $yMedia = $total / $n;
        $numerador = 0.0;
        $denominador = 0.0;
        foreach (array_values($valores) as $indice => $valor) {
            $numerador += ($indice - $xMedia) * ((float) $valor - $yMedia);
            $denominador += ($indice - $xMedia) ** 2;
        }
        $pendiente = $denominador > 0 ? $numerador / $denominador : 0.0;
        $intercepto = $yMedia - ($pendiente * $xMedia);

        $proyeccion = [];
        for ($paso = 1; $paso <= $pasos; $paso++) {
            $proyeccion[] = max(0.0, $intercepto + ($pendiente * (($n - 1) + $paso)));
        }

        return $proyeccion;
    }

    private function variacionPorcentual(float $anterior, float $actual): ?float
    {
        if ($anterior <= 0) {
            return null;
        }

        return (($actual - $anterior) / $anterior) * 100;
    }
}
