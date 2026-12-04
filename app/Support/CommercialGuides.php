<?php

namespace App\Support;

class CommercialGuides
{
    /** @return array<string, array{title: string, summary: string, route: string, permission: string, screen: string, example: array<string, string>, steps: list<string>, practice: string}> */
    public static function all(): array
    {
        return [
            'categorias' => [
                'title' => 'Categorías',
                'summary' => 'Organiza el catálogo para encontrar productos más rápido.',
                'route' => 'categorias.index',
                'permission' => 'comercial.categorias.viewAny',
                'screen' => 'Nueva categoría',
                'example' => ['Nombre' => 'Accesorios', 'Descripción' => 'Accesorios de escritorio'],
                'steps' => [
                    'Abre Categorías y selecciona Nueva categoría.',
                    'Escribe un nombre que identifique al grupo y agrega una descripción si necesitas distinguirlo de otros.',
                    'Guarda y busca la categoría en el listado. Al crear un producto, selecciónala en su ficha.',
                ],
                'practice' => 'Piensa en tres artículos de tu negocio que podrían quedar bajo la misma categoría.',
            ],
            'productos' => [
                'title' => 'Productos',
                'summary' => 'Crea una ficha y consulta su precio, stock y descripción.',
                'route' => 'productos.index',
                'permission' => 'comercial.productos.viewAny',
                'screen' => 'Nuevo producto',
                'example' => ['SKU' => 'ACC-001', 'Nombre' => 'Soporte para notebook', 'Categoría' => 'Accesorios', 'Precio de venta' => '$12.990'],
                'steps' => [
                    'Abre Productos, selecciona Nuevo producto e ingresa el código o SKU y un nombre fácil de buscar.',
                    'Asigna la categoría, escribe la descripción y revisa los precios y el stock antes de guardar.',
                    'Busca el SKU en el catálogo. Toca la foto o el nombre para revisar la ficha completa.',
                ],
                'practice' => 'Define un SKU para un artículo y escribe una descripción que permita identificarlo sin ver su foto.',
            ],
            'clientes' => [
                'title' => 'Clientes',
                'summary' => 'Registra el contacto que usarás en cotizaciones y ventas.',
                'route' => 'clientes.index',
                'permission' => 'comercial.clientes.viewAny',
                'screen' => 'Registrar Cliente',
                'example' => ['Nombre' => 'Taller Norte', 'Correo' => 'compras@example.com'],
                'steps' => [
                    'Busca primero al cliente por nombre para evitar duplicados.',
                    'Si aún no existe, pulsa Registrar Cliente y completa sus datos de contacto y facturación según corresponda.',
                    'Guarda y abre su ficha para comprobar que los datos quedaron correctos.',
                ],
                'practice' => 'Identifica qué correo de tu cliente debería recibir una cotización.',
            ],
            'almacenes' => [
                'title' => 'Almacenes (WMS)',
                'summary' => 'Identifica dónde guardas tus productos y consulta sus existencias.',
                'route' => 'almacenes.index',
                'permission' => 'inventario.almacenes.viewAny',
                'screen' => 'Nuevo Almacén',
                'example' => ['Nombre' => 'Bodega Central', 'Dirección' => 'Ubicación de ejemplo'],
                'steps' => [
                    'En Almacenes, abre Nuevo Almacén y completa el nombre y los datos de ubicación.',
                    'Guarda y comprueba que el almacén aparece en el listado.',
                    'En Productos, usa el filtro Almacén para consultar el catálogo por ubicación. Abre la ficha de un artículo y revisa Stock por almacén.',
                ],
                'practice' => 'Ubica en qué almacén debería aparecer un artículo que conoces y verifica sus existencias.',
            ],
            'prospectos' => [
                'title' => 'Leads & Pipeline',
                'summary' => 'Registra un prospecto y sigue su avance por el embudo.',
                'route' => 'prospectos.index',
                'permission' => 'comercial.prospectos.viewAny',
                'screen' => 'Registrar Nuevo Prospecto',
                'example' => ['Nombre' => 'Estudio Horizonte', 'Estado' => 'Contactado'],
                'steps' => [
                    'Registra un prospecto con su nombre, datos de contacto y el contexto de la consulta.',
                    'Usa Kanban para ubicarlo por estado o Lista para buscarlo entre los registros.',
                    'Después de hablar con el prospecto, actualiza su estado. Pásalo a Calificado cuando tengas información para evaluar la venta.',
                ],
                'practice' => 'Decide en qué estado dejarías a un contacto que respondió, pero aún no confirmó qué necesita.',
            ],
            'oportunidades' => [
                'title' => 'Oportunidades',
                'summary' => 'Da seguimiento a una negociación con monto y etapa.',
                'route' => 'oportunidades.index',
                'permission' => 'comercial.oportunidades.viewAny',
                'screen' => 'Registrar Nueva Oportunidad',
                'example' => ['Cliente' => 'Taller Norte', 'Monto estimado' => '$129.900', 'Etapa' => 'Propuesta'],
                'steps' => [
                    'Registra una oportunidad y vincúlala con el cliente correspondiente.',
                    'Indica el monto estimado y la etapa actual de la negociación.',
                    'Revisa el Kanban y actualiza la etapa conforme avances. Usa Lista si necesitas filtrar por cliente o etapa.',
                ],
                'practice' => 'Elige la etapa para una propuesta enviada cuyo precio aún está en conversación.',
            ],
            'cotizaciones' => [
                'title' => 'Cotizaciones',
                'summary' => 'Prepara una propuesta y revisa el PDF antes de enviarla.',
                'route' => 'cotizaciones.index',
                'permission' => 'comercial.cotizaciones.viewAny',
                'screen' => 'Nueva Cotización de Venta',
                'example' => ['Cliente' => 'Taller Norte', 'Producto' => 'Soporte para notebook', 'Cantidad' => '2'],
                'steps' => [
                    'Crea una cotización y selecciona el cliente.',
                    'Agrega los productos y sus cantidades. Revisa los precios y el total antes de guardar.',
                    'Abre la vista previa o descarga el PDF desde el listado. Comprueba los datos que verá el cliente.',
                ],
                'practice' => 'Calcula el subtotal de dos unidades a $12.990 y úsalo para revisar el ejemplo.',
            ],
            'ventas' => [
                'title' => 'Ventas (SFA)',
                'summary' => 'Registra una venta y consulta su respaldo desde el listado.',
                'route' => 'ventas.index',
                'permission' => 'ventas.ventas.viewAny',
                'screen' => 'Nueva venta',
                'example' => ['Cliente' => 'Taller Norte', 'Producto' => 'Soporte para notebook', 'Cantidad' => '2', 'Método de pago' => 'Transferencia'],
                'steps' => [
                    'Abre Nueva venta y completa los datos del cliente y de la operación.',
                    'Agrega los productos y cantidades. Verifica el total y el método de pago antes de confirmar.',
                    'Busca la venta guardada y revisa su estado. Usa las opciones del registro si necesitas un PDF o ticket.',
                ],
                'practice' => 'Antes de confirmar una venta, explica qué revisarías para evitar errores de cantidad o cobro.',
            ],
            'campanas' => [
                'title' => 'Campañas',
                'summary' => 'Registra una iniciativa comercial y controla su calendario.',
                'route' => 'campanas.index',
                'permission' => 'comercial.campanas.viewAny',
                'screen' => 'Nueva Campaña Publicitaria',
                'example' => ['Nombre' => 'Semana de accesorios', 'Fecha de inicio' => '1 de marzo', 'Fecha de fin' => '7 de marzo'],
                'steps' => [
                    'Crea una campaña con un nombre que permita identificar la iniciativa.',
                    'Completa la información solicitada y revisa las fechas de inicio y fin.',
                    'Guarda y vuelve al listado para consultar la campaña y actualizar su estado cuando corresponda.',
                ],
                'practice' => 'Define el nombre y las fechas de una campaña de una semana para tu catálogo.',
            ],
            'call-center' => [
                'title' => 'Call Center',
                'summary' => 'Deja constancia de una llamada y agenda el seguimiento.',
                'route' => 'call-center.index',
                'permission' => 'comercial.call-center.viewAny',
                'screen' => 'Registrar Llamada',
                'example' => ['Contacto' => 'Taller Norte', 'Motivo' => 'Seguimiento de cotización', 'Observación' => 'Confirmar cantidades en la próxima llamada'],
                'steps' => [
                    'Pulsa Registrar Llamada y registra el contacto, el motivo y el resultado de la conversación.',
                    'Guarda y revisa que la gestión permita saber qué se acordó.',
                    'Si quedaron pendientes, usa Programar Llamada y elige fecha y hora de seguimiento.',
                ],
                'practice' => 'Redacta una nota de seguimiento que otra persona del equipo pueda retomar sin pedirte contexto.',
            ],
            'tickets' => [
                'title' => 'Tickets Soporte',
                'summary' => 'Registra una incidencia y documenta su resolución.',
                'route' => 'tickets.index',
                'permission' => 'comercial.tickets.viewAny',
                'screen' => 'Registrar Nuevo Incidente',
                'example' => ['Asunto' => 'Consulta por entrega', 'Estado' => 'Pendiente'],
                'steps' => [
                    'Selecciona Nuevo y escribe un asunto concreto para la incidencia.',
                    'Describe lo ocurrido, identifica al cliente cuando corresponda y guarda el ticket.',
                    'Abre el ticket desde el listado para revisar los datos y actualiza su estado a Resuelto al terminar la atención.',
                ],
                'practice' => 'Reescribe «Tengo un problema» como un asunto que permita entender qué necesita el cliente.',
            ],
        ];
    }
}
