const today = new Date().toISOString().slice(0, 10);
const countryFixtures = [
    { id: 1, code: 'CL', name: 'Chile', currency_code: 'CLP', currency_symbol: '$', currency_decimals: 0, locale: 'es-CL', timezone: 'America/Santiago', phone_code: '+56', tax_name: 'IVA', tax_rate: '19.00', fiscal_id_label: 'RUT', fiscal_id_pattern: null, date_format: 'DD/MM/YYYY', is_active: false },
    { id: 2, code: 'PE', name: 'Perú', currency_code: 'PEN', currency_symbol: 'S/', currency_decimals: 2, locale: 'es-PE', timezone: 'America/Lima', phone_code: '+51', tax_name: 'IGV', tax_rate: '18.00', fiscal_id_label: 'RUC', fiscal_id_pattern: null, date_format: 'DD/MM/YYYY', is_active: true },
];
const dateTime = `${today}T09:00:00`;
const marketplaceOrder = {
    id: 28,
    numero_pedido: 'PED-20261206-6PFZR',
    estado: 'confirmado',
    subtotal: 54989,
    impuesto: 0,
    total: 54989,
    user_id: 101,
    nombre_cliente: 'Comprador con un nombre largo',
    direccion_cliente: 'Dirección de prueba con un nombre largo',
    created_at: dateTime,
    items: [{
        id: 1, nombre_producto: 'Producto extra largo para comprobar el ancho del nombre',
        precio_unitario: 54989, subtotal: 54989, cantidad: 1,
    }],
};
const almacen = { id: 1, nombre: 'Almacén principal de pruebas' };
const cliente = { id: 1, nombre: 'Cliente de prueba', name: 'Cliente de prueba', rut: null, direccion: null, comuna: null, ciudad: null, region: null };
const producto = {
    id: 1, codigo: 'PRUEBA-001', nombre: 'Producto de prueba para pantallas pequeñas',
    descripcion: 'Producto sintético para las pruebas de interfaz.',
    precio_venta: 14990, precio_con_variantes: 14990, stock: 25, stock_minimo: 2,
    total_stock: 25, unidad_medida: 'unidad', peso_base: 1, contenido_por_unidad: 1,
    medida_pesable: false, imagen: null, tiene_variantes: false, skus: [],
    inventarios: [{ almacen_id: 1, almacen_nombre: almacen.nombre, cantidad: 25, cantidad_minima: 2 }],
};
const paginate = (data) => ({
    data,
    total: data.length,
    current_page: 1,
    last_page: 1,
    per_page: 20,
    from: data.length ? 1 : null,
    to: data.length || null,
    links: [
        { label: '&laquo; Anterior', url: null, active: false },
        { label: '1', url: '#', active: true },
        { label: 'Siguiente &raquo;', url: null, active: false },
    ],
    meta: { total: data.length, current_page: 1, last_page: 1, per_page: 20, from: 1, to: data.length },
});
const prospecto = {
    id: 1, nombre: 'Prospecto de prueba', rut: null, email: 'prospecto@example.test',
    telefono: null, empresa: 'Empresa de prueba', giro: null, cargo: null,
    direccion: null, comuna: null, region: null, descripcion: null,
    fuente: 'web', estado: 'nuevo', prioridad: 'media', valor_estimado: 250000,
    fecha_seguimiento: null, notas: null,
};

export default [
    {
        path: '/entregas', component: 'Backend/Entregas/Index',
        ready: '!!document.querySelector(\'[role="tablist"]\')',
        props: {
            entregas: paginate([]), vehiculos: [], conductores: [], repartidores: [], clientes: [], ventas: [],
            stats: { kg: 0, litros: 0, unidades: 0 }, filters: {}, grupos_trabajo: [], delivery_rates: [],
            pool_offers: paginate([{ id: 78, numero: 'PED-20261219-VWM8R', venta: 'V-01MA3JXDTH2J399TECDC0GBR5M', cliente: 'Cliente de prueba con nombre largo', direccion: 'Avenida Central 123, Quilicura', publicada: dateTime, estado: 'En espera', editable: true, pago: 1111109, reenvios: 1, items: [] }]),
            delivery_history: paginate([
                { id: 79, pedido_number: 'PED-79', cliente: 'Cliente de prueba', direccion: 'Dirección de entrega de prueba', driver_name: 'Repartidor de prueba', accepted_at: `${today}T12:00:00Z`, picked_up_at: `${today}T12:10:00Z`, delivered_at: `${today}T12:30:00Z`, has_photo: true },
                { id: 67, pedido_number: null, cliente: 'Registro antiguo', direccion: null, driver_name: null, accepted_at: null, picked_up_at: null, delivered_at: null, has_photo: false },
            ]),
        },
    },
    {path: '/configuracion-web', component: 'Backend/ConfiguracionWeb/Index', roles: ['Master'], props: {settings: {id: 1, app_name: 'RedCliente', app_logo: null, theme_preset: 'emerald'}, countries: countryFixtures}, countryManagement: true, setup: "[...document.querySelectorAll('button')].find(button => button.innerText.trim().endsWith('Países'))?.click()"},
    {
        path: '/usuarios-roles',
        component: 'Backend/UsuarioRol/Index',
        roles: ['Master'],
        props: {
            usuarios: [], roles: [], permisos: [], usuariosRoles: [],
            grouped_permissions_by_resource: {},
            is_master: true, user_level: 0,
            publicProfiles: [{
                id: 1, title: 'TiendaConNombreLargoSinEspaciosDePrueba',
                slug: 'tienda-con-un-slug-inusualmente-largo-para-probar-el-espacio-disponible',
                user: { name: 'Dueño de prueba' }, is_verified: false, is_official: false,
            }],
        },
    },
    {path: '/repartidor-solicitudes-review', component: 'Backend/ConfiguracionWeb/RepartidorSolicitudes', roles: ['Master'], props: {}},
    {path: '/paises', component: 'Backend/Paises/Index', props: {countries: countryFixtures}, countryManagement: true},
    {
        path: '/inventarios',
        component: 'Backend/Inventarios/Index',
        props: {
            inventarios: paginate([{
                id: 1, codigo: producto.codigo, nombre: producto.nombre,
                categoria: 'Categoría de prueba', total_stock: 25, stock_minimo: 2,
                avg_daily_sales: 1, days_remaining: 25, status: 'optimal', imagen: null,
                inventarios: [{ almacen: almacen.nombre, cantidad: 25, cantidad_minima: 2, ubicacion: 'Pasillo A' }],
                projection: [{ name: 'Hoy', stock: 25 }, { name: 'Mañana', stock: 24 }],
            }]),
            productos: [producto], almacenes: [almacen], filters: {},
            stockPorBodega: [{ nombre: almacen.nombre, stock: 25 }],
            productosStockBajo: [], productosTopStock: [{ nombre: producto.nombre, stock: 25 }],
            ventasPorFecha: [{ fecha: today, ventas: 10000 }], ventasPorAlmacen: [],
        },
    },
    {
        path: '/prospectos',
        component: 'Backend/Prospectos/Index',
        props: { prospectos: paginate([prospecto]), filters: {} },
    },
    {
        path: '/oportunidades',
        component: 'Backend/Oportunidades/Index',
        props: {
            oportunidades: paginate([{
                id: 1, nombre: 'Oportunidad de prueba', cliente_id: 1, cliente,
                valor: 250000, etapa: 'prospeccion', probabilidad: 20,
                fecha_cierre_estimada: null, descripcion: null,
            }]),
            clientes: [cliente], filters: {},
        },
    },
    {
        path: '/cotizaciones',
        component: 'Backend/Cotizaciones/Index',
        props: {
            cotizaciones: paginate([{
                id: 1, numero: 'COT-000001', cliente_id: cliente.id, cliente,
                fecha: today, fecha_validez: today, subtotal: 14990, impuesto: 2848,
                total: 17838, estado: 'borrador',
                notas: 'Nota de prueba con un texto suficientemente largo para comprobar el ajuste en m��vil.',
                detalles: [{
                    producto_id: producto.id,
                    descripcion: producto.nombre,
                    cantidad: 1, precio: 14990,
                }],
                condiciones: 'Condiciones de pago: 50% al aprobar, 50% contra entrega.',
                iva_personalizado: 19, descuento_tipo: null, descuento_monto: 0,
            }]),
            clientes: [cliente],
            productos: [producto],
            filters: {},
        },
    },
    {
        path: '/pos',
        component: 'Backend/Pos/Index',
        ready: '!!document.querySelector(\'input[placeholder="Buscar producto o escanear..."]\')',
        props: {
            productos: Array.from({ length: 60 }, (_, index) => ({ ...producto, id: index + 1, codigo: `PRUEBA-${index + 1}`, nombre: `Producto de prueba ${index + 1}` })),
            clientes: [cliente], almacenes: [almacen], empleados: [], empleado_id: null,
            puede_seleccionar_cajero: false, cajero_actual: { id: null, nombre: 'Cajero de prueba' },
            promociones: [], delivery_rates: [], iva_tasa: 0.19,
        },
    },
    {
        path: '/appointments/calendar',
        component: 'appointments/Calendar',
        props: {
            appointments: [{
                id: 1, title: 'Cita de prueba', start_time: dateTime,
                end_time: `${today}T10:00:00`, status: 'pendiente',
                client: cliente, producto, notes: 'Cita sintética',
            }],
            services: [producto], clients: [cliente], googleConnected: false,
            googleAuthUrl: null, googleConnectedEmail: null, googleCalendarId: null,
            monthlyStats: { total: 1, completadas: 0, canceladas: 0, ingresos: 14990, pendientes: 1, tasaCompletitud: 0 },
            appointmentsByDayMonth: [{ date: new Date().getDate(), total: 1 }],
            statusDistributionMonth: [{ name: 'Pendiente', value: 1, color: '#f59e0b' }],
            monthServices: [{ name: 'Servicio de prueba', value: 1 }],
            providerWorkload: [],
        },
    },
    {
        path: '/call-center',
        component: 'Backend/CallCenter/Index',
        props: {
            llamadas: paginate([{
                id: 1, user_id: 1, cliente_id: 1, prospecto_id: null,
                tipo: 'saliente', numero_telefono: '+56912345678', estado: 'completada',
                duracion: 120, fecha: dateTime, notas: null, cliente, gestiones: [],
            }]),
            contactos: [{ id: 1, nombre: cliente.nombre, telefono: '+56912345678', tipo: 'cliente' }],
            stats: { total_llamadas: 1, llamadas_hoy: 1, gestiones_hoy: 1, promedio_duracion: 120 },
            filters: {}, programaciones: [],
        },
    },
    {
        path: '/tickets',
        component: 'Backend/Tickets/Index',
        props: {
            tickets: paginate([{
                id: 1, titulo: 'Solicitud de soporte de prueba', descripcion: 'Ejemplo de soporte.',
                cliente_id: 1, cliente, producto_id: 1, producto, prioridad: 'media',
                estado: 'abierto', categoria: 'General', asignado_a: null,
                assigned_user_id: null, assigned_user: null, created_at: dateTime,
            }]),
            clientes: [cliente], productos: [producto], employees: [], filters: {},
        },
    },
    {
        path: '/campanas',
        component: 'Backend/Campanas/Index',
        props: {
            campanas: paginate([{
                id: 1, nombre: 'Campaña de prueba', descripcion: 'Contenido sintético.',
                tipo: 'digital', canal: 'Email Marketing', objetivo: 'Captar clientes',
                fecha_inicio: today, fecha_fin: today, presupuesto: 100000, presupuesto_real: 10000,
                visitas: 10, leads: 2, conversiones: 1, alcance: 100, roi: 10, estado: 'activa',
            }]),
            filters: {},
        },
    },
    {
        path: '/pos/reportes',
        component: 'Backend/Pos/Reportes',
        props: {
            ranking: [{ nombre: producto.nombre, total_vendidos: 2, total_ingresos: 29980, total_ganancia: 10000 }],
            utilidad: 10000, totalMes: 29980, almacenes: [almacen], almacenId: null,
            cajeros: [], empleadoId: null, ventasPorCajero: [], desgloseProductos: [],
            totales: { monto_total: 29980, ganancia_total: 10000, total_ventas: 2 },
            fechaDesde: today, fechaHasta: today,
        },
    },
    {
        path: '/inventario-cierre',
        component: 'Backend/Inventarios/Cierre/Index',
        props: { cierres: paginate([]), almacenes: [almacen], filters: {} },
    },
    {
        path: '/pedidos-recibidos',
        component: 'Backend/PedidosRecibidos/Index',
        props: {
            pedidosFinalizados: paginate([]),
            pedidosEnProceso: paginate([{
                id: 1, numero_pedido: 'PRUEBA-001', cliente,
                nombre_cliente: cliente.nombre, estado: 'pendiente', total: 14990,
                created_at: dateTime,
                items: [{ id: 1, nombre_producto: producto.nombre, cantidad: 1, subtotal: 14990 }],
            }]),
            filtros: {},
        },
    },
    {
        path: '/sii/configuracion/folios',
        component: 'Backend/Sii/Configuracion/Folios',
        props: { cafs: [{ id: 1, tipo: 33, desde: 1, hasta: 100, disponibles: 75, created_at: dateTime }] },
    },
    {
        path: '/mis-pedidos',
        component: 'marketplace/MisPedidos',
        props: { compras: [marketplaceOrder], ventas: [marketplaceOrder] },
    },
    {
        path: '/pedidos/28',
        component: 'marketplace/PedidoDetalle',
        props: { pedido: marketplaceOrder },
        ready: 'document.body.innerText.includes("Productos Comprados")',
        marketplaceDetail: true,
    },
    {
        path: '/pedidos-recibidos/28',
        component: 'Backend/PedidosRecibidos/Show',
        orderDispatch: true,
        props: {
            pedido: marketplaceOrder, puedeGenerarVenta: true,
            reparto: { permitido: true, registrado: false, fecha: today, despacho: { monto: 4000, origen: 'Tarifa de despacho · Quilicura' }, repartidores: [{ id: 1, nombre: 'Repartidor con un nombre y apellidos particularmente largos', tipo: 'interno' }] },
            whatsapp_contact_url: 'https://wa.me/56912345678',
        },
        ready: 'document.body.innerText.includes("Productos Solicitados")',
        marketplaceDetail: true,
    },
    {
        path: '/cupones',
        component: 'Backend/Cupones/Index',
        props: {
            cupones: paginate([{
                id: 1, codigo: 'DESCUENTO-CON-NOMBRE-LARGO-2026', tipo: 'porcentaje',
                valor: 10, activa: true, max_usos: 5, usos_actuales: 0,
                usos_por_cliente: 1, created_at: dateTime,
            }]),
            productos: [], filters: {},
        },
    },
    {
        path: '/instructor/cursos/1/edit',
        component: 'LMS/Instructor/Courses/Edit',
        props: {
            course: {
                id: 1, title: 'Curso de prueba', description: 'Contenido sintético del curso.',
                price: 14990, is_published: false, features: ['Contenido de prueba'],
                category_id: 1, certificado_html: '',
                modules: [{
                    id: 1, title: 'Módulo de prueba', order: 1,
                    lessons: [{ id: 1, title: 'Lección de prueba', description: 'Contenido sintético.', order: 1, video_url: '' }],
                }],
            },
            categories: [{ id: 1, name: 'Categoría de prueba', nombre: 'Categoría de prueba' }],
        },
    },
    {
        path: '/chat/1',
        component: 'marketplace/ChatShow',
        ready: '!!document.querySelector(\'input[placeholder="Escribe un mensaje..."]\')',
        props: {
            conversation: {
                id: 1, buyer: { id: 2, name: 'Comprador de prueba' },
                store: { id: 1, title: 'Tienda de prueba', user_id: 1 },
            },
            messages: [{
                id: 1, body: 'Mensaje sintético para comprobar la conversación en móvil.',
                image_path: null, sender_id: 2, sender: { id: 2, name: 'Comprador de prueba' },
                created_at: dateTime,
            }],
        },
    },
    {
        path: '/conversaciones-pedidos/1/chat',
        component: 'marketplace/ChatPedido',
        ready: '!!document.querySelector(\'input[placeholder="Escribe un mensaje..."]\')',
        props: {
            conversacion: {
                id: 1,
                pedido: { id: 1, numero_pedido: 'PRUEBA-001', estado: 'pendiente', total: 14990 },
                comprador: { id: 2, name: 'Comprador de prueba' },
                publicProfile: { id: 1, title: 'Tienda de prueba', slug: 'tienda-de-prueba', user_id: 1 },
                mensajes: [], otro_usuario: { id: 2, name: 'Comprador de prueba' },
            },
            mensajes: [{
                id: 1, sender_id: 2, contenido: 'Mensaje sintético asociado al pedido.',
                created_at: dateTime, sender: { id: 2, name: 'Comprador de prueba' },
                leido: false,
            }],
        },
    },
];
