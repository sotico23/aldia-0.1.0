<?php

use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Bot\ClienteBotController;
use App\Http\Controllers\Api\Bot\OpenApiController;
use App\Http\Controllers\Api\Bot\ResourceBotController;
use App\Http\Controllers\Api\Bot\TelegramSalesAutomationController;
use App\Http\Controllers\Api\Bot\TransversalBotController;
use App\Http\Controllers\Api\Bot\VentaBotController;
use App\Http\Controllers\Api\Bot\VentaRapidaBotController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\ClientNotificationController;
use App\Http\Controllers\Api\Delivery\DeliveryOrdenController;
use App\Http\Controllers\Api\Delivery\PushDeviceController;
use App\Http\Controllers\Api\Delivery\RoadAlertController;
use App\Http\Controllers\Api\Delivery\RoadReportController;
use App\Http\Controllers\Api\Delivery\ZoneController;
use App\Http\Controllers\Api\Driver\DriverDocumentsController;
use App\Http\Controllers\Api\Driver\DriverEarningsController;
use App\Http\Controllers\Api\Driver\DriverMarketplaceController;
use App\Http\Controllers\Api\Driver\DriverOnlineController;
use App\Http\Controllers\Api\Driver\DriverPayoutController;
use App\Http\Controllers\Api\Driver\DriverRegistrationController;
use App\Http\Controllers\Api\InternalAutomationController;
use App\Http\Controllers\Api\InternalAutomationSendController;
use App\Http\Controllers\Api\MarketplaceApiController;
use App\Http\Controllers\Api\MarketplaceOrderChatController;
use App\Http\Controllers\Api\Pos\PosApiController;
use App\Http\Controllers\Api\ShopBootstrapController;
use App\Http\Controllers\Api\TenantDataController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\V1\MasterConfigController;
use App\Http\Controllers\Api\V1\ShopBrandingController;
use App\Http\Controllers\Backend\GlobalSearchController;
use App\Http\Controllers\Backend\RepartidorSolicitudesController;
use App\Http\Controllers\Backend\SiiController;
use App\Http\Controllers\Internal\N8nController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Support\NotificationSounds;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/user', function (Request $request) {
    $user = $request->user();

    if (! $user || ! $user->is_active) {
        return response()->json(['message' => 'Unauthorized.'], 403);
    }

    return $user->only([
        'id', 'name', 'email', 'telefono', 'direccion', 'country',
        'business_name', 'business_logo_path', 'business_cover_path',
        'is_active', 'created_at',
    ]);
})->middleware(['auth:sanctum', 'throttle:api']);

Route::group(['prefix' => 'v1'], function () {
    Route::prefix('channels')->group(function () {
        Route::post('resolve', [ChannelController::class, 'resolve'])
            ->middleware(['verify-n8n-api-key:global', 'throttle:60,1'])
            ->name('api.v1.channels.resolve');

        Route::post('reply', [ChannelController::class, 'reply'])
            ->middleware(['verify-tenant-token', 'throttle:60,1'])
            ->name('api.v1.channels.reply');
    });

    Route::post('tracking/update', [TrackingController::class, 'updateLocation'])
        ->middleware(['auth:sanctum', 'active', 'throttle:60,1']);

    Route::post('telegram/check-linking', [TelegramWebhookController::class, 'checkLinking'])
        ->middleware(['verify-n8n-token', 'throttle:60,1'])
        ->name('api.telegram.check-linking');

    // Endpoints internos para n8n (autenticados con API Key global)
    Route::middleware(['verify-n8n-api-key', 'throttle:60,1'])->group(function () {
        Route::get('automation/config/{businessId}', [InternalAutomationController::class, 'getConfig'])
            ->name('api.internal.automation.config');

        Route::get('automation/reports/{businessId}', [InternalAutomationController::class, 'getReports'])
            ->name('api.internal.automation.reports');

        Route::post('automation/send', [InternalAutomationSendController::class, 'send'])
            ->name('api.internal.automation.send');
    });

    Route::get('automation/health', [SystemHealthController::class, 'health'])
        ->middleware(['verify-n8n-api-key:global', 'throttle:60,1'])
        ->name('api.internal.automation.health');
});

// -----------------------------------------------------------------------------
// API de autenticacion para clientes no-browser (app Flutter, agentes).
// -----------------------------------------------------------------------------
//
// No crea sesion web: entrega Personal Access Tokens de Sanctum con
// abilities explicitas. El login exige `throttle:login` (5/min por email|ip)
// y el grupo aplica `throttle:api-auth` (10/min).

Route::prefix('v1/notification-sounds')->middleware('throttle:60,1')->group(function () {
    Route::get('/', fn () => response()->json(['data' => NotificationSounds::catalog()]))
        ->name('api.notification-sounds.index');

    Route::get('{filename}', function (string $filename) {
        $disk = Storage::disk('local');
        $path = NotificationSounds::DIRECTORY.'/'.$filename;
        abort_unless($disk->exists($path), 404);

        $mime = match (pathinfo($filename, PATHINFO_EXTENSION)) {
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg', 'opus' => 'audio/ogg',
            'm4a' => 'audio/mp4',
            'aac' => 'audio/aac',
        };

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->where('filename', '[0-9a-f-]{36}\.(mp3|wav|ogg|opus|m4a|aac)')->name('api.notification-sounds.audio');
});

Route::prefix('v1/auth')->middleware(['throttle:api-auth'])->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');

    Route::post('two-factor/verify', [AuthController::class, 'twoFactorVerify'])
        ->middleware('throttle:two-factor-api')
        ->name('api.v1.auth.two-factor.verify');

    Route::post('shop/exchange', [AuthController::class, 'exchangeShopLogin'])
        ->name('api.v1.auth.shop.exchange');

    Route::post('refresh', [AuthController::class, 'refresh'])
        ->name('api.v1.auth.refresh');

    Route::post('logout', [AuthController::class, 'logout'])
        ->middleware('api-token')
        ->name('api.v1.auth.logout');

    Route::get('me', [AuthController::class, 'me'])
        ->middleware('api-token')
        ->name('api.v1.auth.me');
});

Route::prefix('v1')->middleware(['api-token', 'throttle:api'])->group(function (): void {
    Route::get('notifications', [ClientNotificationController::class, 'index'])->name('api.v1.notifications.index');
    Route::post('notifications/read-all', [ClientNotificationController::class, 'markAllRead'])->name('api.v1.notifications.read-all');
    Route::post('notifications/{notification}/read', [ClientNotificationController::class, 'markRead'])->name('api.v1.notifications.read');
    Route::post('push-device', [PushDeviceController::class, 'store'])->name('api.v1.push-device.store');
    Route::delete('push-device', [PushDeviceController::class, 'destroy'])->name('api.v1.push-device.destroy');
});

// OpenAPI contract for n8n "Tools via OpenAPI" import.
// Debe registrarse ANTES del comodín `v1/bot/{resource}` para que no lo capture.
Route::get('v1/bot/openapi', [OpenApiController::class, 'index'])->middleware('throttle:api');

// Bot API for AI agents (n8n / agentes de IA) — strict multi-tenant isolation.
// `agent-api` acepta el Personal Access Token de Sanctum (app Flutter, agentes)
// y, por compatibilidad, el `users.api_token` legacy que ya usan los workflows
// de n8n desplegados.
Route::prefix('v1/bot')->middleware(['agent-api', 'ability:agent:read', 'throttle:agent-read'])->group(function () {
    // Transversales (Ola 2)
    Route::get('contexto', [TransversalBotController::class, 'contexto']);
    Route::get('resumen', [TransversalBotController::class, 'resumen']);
    Route::get('reportes/{tipo}', [TransversalBotController::class, 'reportes']);
    Route::get('buscar', [TransversalBotController::class, 'buscar']);
    Route::get('dashboard/resumen', [TransversalBotController::class, 'dashboardResumen']);

    // Existentes (mantener compatibilidad)
    Route::get('clientes', [ClienteBotController::class, 'index']);
    Route::get('clientes/{cliente}', [ClienteBotController::class, 'show']);
    Route::get('ventas', [VentaBotController::class, 'index']);
    Route::get('ventas/{venta}', [VentaBotController::class, 'show']);

    // Recursos genéricos read-only (Ola 2)
    Route::get('{resource}', [ResourceBotController::class, 'index']);
    Route::get('{resource}/{id}', [ResourceBotController::class, 'show']);
});

// Escrituras del Bot API: requieren `agent:write`. El token legacy de n8n
// tiene el wildcard `*` y conserva el acceso completo.
Route::prefix('v1/bot')->middleware(['agent-api', 'ability:agent:write', 'throttle:agent-write'])->group(function () {
    Route::post('clientes', [ClienteBotController::class, 'store']);
    Route::put('clientes/{cliente}', [ClienteBotController::class, 'update']);
    Route::delete('clientes/{cliente}', [ClienteBotController::class, 'destroy']);

    // Venta en lenguaje natural desde Telegram/n8n. Identifica al usuario por
    // `telegram_id`/`sender_id` y calcula precios, IVA, total y stock en el
    // servidor (nunca confía en totales externos).
    Route::post('ventas-rapidas', [VentaRapidaBotController::class, 'store']);

    Route::post('ventas', [VentaBotController::class, 'store']);
    Route::put('ventas/{venta}', [VentaBotController::class, 'update']);
    Route::delete('ventas/{venta}', [VentaBotController::class, 'destroy']);
});

Route::post('v1/telegram-automation/execute', TelegramSalesAutomationController::class)
    ->middleware('throttle:60,1')
    ->name('api.telegram-automation.execute');

// Internal API for n8n — protected by X-N8N-TOKEN header
Route::prefix('internal')->middleware(['verify-n8n-token', 'throttle:60,1'])->group(function () {
    Route::get('business/{business}/summary', [N8nController::class, 'summary']);
    Route::get('business/{business}/inventory', [N8nController::class, 'inventory']);
    Route::get('business/{business}/sales', [N8nController::class, 'sales']);
    Route::get('business/{business}/appointments', [N8nController::class, 'appointments']);

    // FASE 4: Financial endpoints
    Route::get('business/{business}/cash-flow', [N8nController::class, 'cashFlow']);
    Route::get('business/{business}/accounts-receivable', [N8nController::class, 'accountsReceivable']);
    Route::get('business/{business}/accounts-payable', [N8nController::class, 'accountsPayable']);
    Route::get('business/{business}/expenses', [N8nController::class, 'expenses']);

    // FASE 5: n8n workflow callback
    Route::post('webhook/workflow-complete', [N8nController::class, 'workflowComplete']);

    // FASE 6: Execution history
    Route::get('business/{business}/executions', [N8nController::class, 'executions']);
});

// Zona de repartidores — API movil (PWA) / api-first
Route::prefix('v1/delivery')
    ->middleware(['auth:sanctum', 'delivery', 'throttle:delivery'])
    ->group(function () {
        Route::get('push-config', [PushDeviceController::class, 'configuration']);
        Route::post('push-device', [PushDeviceController::class, 'store'])->middleware('api-token');
        Route::delete('push-device', [PushDeviceController::class, 'destroy'])->middleware('api-token');
        Route::post('location', [DeliveryOrdenController::class, 'location'])
            ->middleware('throttle:60,1');

        Route::get('me', [DeliveryOrdenController::class, 'me']);
        Route::post('availability', [DeliveryOrdenController::class, 'availability']);
        Route::get('orders', [DeliveryOrdenController::class, 'orders']);
        Route::get('stores', [DeliveryOrdenController::class, 'stores']);
        Route::get('road-alerts', [RoadAlertController::class, 'index']);
        Route::post('road-alerts', [RoadAlertController::class, 'store'])->middleware('throttle:6,1');

        // Reportes viales en tiempo real (estilo Waze)
        Route::get('reports', [RoadReportController::class, 'index']);
        Route::post('reports', [RoadReportController::class, 'store']);

        Route::post('orders/{pedido}/accept', [DeliveryOrdenController::class, 'accept']);
        Route::post('orders/{pedido}/aceptar', [DeliveryOrdenController::class, 'accept']);
        Route::post('orders/{pedido}/pickup', [DeliveryOrdenController::class, 'pickup']);
        Route::post('orders/{pedido}/recoger', [DeliveryOrdenController::class, 'pickup']);
        Route::post('orders/{pedido}/delivered', [DeliveryOrdenController::class, 'delivered']);
        Route::post('orders/{pedido}/entregar', [DeliveryOrdenController::class, 'delivered']);
        Route::post('orders/{pedido}/reject', [DeliveryOrdenController::class, 'reject']);
        Route::post('orders/{pedido}/rechazar', [DeliveryOrdenController::class, 'reject']);
        Route::post('orders/{pedido}/cancel', [DeliveryOrdenController::class, 'cancel']);
    });

// Alias directos de repartidor para clientes móviles (compatibilidad /repartidor/pedidos/...)
Route::middleware(['auth:sanctum', 'delivery', 'throttle:delivery'])->prefix('repartidor')->group(function () {
    Route::post('pedidos/{pedido}/aceptar', [DeliveryOrdenController::class, 'accept']);
    Route::post('pedidos/{pedido}/recoger', [DeliveryOrdenController::class, 'pickup']);
    Route::post('pedidos/{pedido}/entregar', [DeliveryOrdenController::class, 'delivered']);
    Route::post('pedidos/{pedido}/rechazar', [DeliveryOrdenController::class, 'reject']);
    Route::post('disponibilidad', [DeliveryOrdenController::class, 'availability']);
    Route::post('ubicacion', [DeliveryOrdenController::class, 'location']);
});

// Autenticación de canales privados WebSocket / Reverb con Sanctum PAT
Route::match(['get', 'post'], 'broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware(['auth:sanctum']);

// API de Repartidor — modelo Uber/Rappi (Online/Offline + Ofertas)
// /register y /status son públicos (el freelancer no tiene token aún al registrarse)
Route::prefix('v1/driver')->group(function () {
    // Registro público de freelancers (sin auth)
    Route::post('invitations', [DriverRegistrationController::class, 'invite'])
        ->middleware(['auth:sanctum', 'active', 'throttle:10,1'])
        ->name('api.v1.driver.invitations.store');

    Route::post('register', [DriverRegistrationController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('api.v1.driver.register');

    // Registro del legajo tras login social (Google/Facebook). Requiere token,
    // pero NO otorga acceso a repartir: el perfil nace en pending_approval.
    Route::post('register-social', [DriverRegistrationController::class, 'registerWithSocial'])
        ->middleware(['auth:sanctum', 'active', 'throttle:10,1'])
        ->name('api.v1.driver.register-social');

    // Consulta de estado de aprobación (con auth, para freelancers en espera)
    Route::get('status', [DriverRegistrationController::class, 'status'])
        ->middleware(['auth:sanctum', 'active'])
        ->name('api.v1.driver.status');

    // Legajo y ganancias: disponibles también para freelancers pendientes
    // (solo requieren token y usuario activo, no perfil aprobado).
    Route::middleware(['auth:sanctum', 'active', 'throttle:delivery'])->group(function () {
        Route::get('payouts', [DriverPayoutController::class, 'index'])->name('api.v1.driver.payouts.index');
        Route::post('payouts', [DriverPayoutController::class, 'store'])->name('api.v1.driver.payouts.store');
        Route::get('payment-methods', [DriverPayoutController::class, 'indexMethods'])->name('api.v1.driver.methods.index');
        Route::post('payment-methods', [DriverPayoutController::class, 'storeMethod'])->name('api.v1.driver.methods.store');
        Route::put('payment-methods/{method}', [DriverPayoutController::class, 'updateMethod'])->whereNumber('method')->name('api.v1.driver.methods.update');
        Route::delete('payment-methods/{method}', [DriverPayoutController::class, 'destroyMethod'])->whereNumber('method')->name('api.v1.driver.methods.destroy');
        Route::get('earnings', [DriverEarningsController::class, 'index'])
            ->name('api.v1.driver.earnings');
        Route::get('documents', [DriverDocumentsController::class, 'index'])
            ->name('api.v1.driver.documents.index');
        Route::post('documents', [DriverDocumentsController::class, 'store'])
            ->name('api.v1.driver.documents.store');
        Route::get('banks', [DriverPayoutController::class, 'banks'])
            ->name('api.v1.driver.banks');
    });

    // Endpoints protegidos — requieren rol Repartidor y perfil aprobado
    Route::middleware(['auth:sanctum', 'delivery', 'throttle:delivery'])->group(function () {
        Route::post('toggle-online', [DriverOnlineController::class, 'toggle'])
            ->name('api.v1.driver.toggle-online');
        Route::get('offers', [DriverOnlineController::class, 'offers'])
            ->name('api.v1.driver.offers');
        Route::post('offers/{offer}/respond', [DriverOnlineController::class, 'respond'])
            ->name('api.v1.driver.offers.respond');

        // Bandeja global / Marketplace de pedidos abiertos para freelancers
        Route::get('marketplace/orders', [DriverMarketplaceController::class, 'orders'])
            ->name('api.v1.driver.marketplace.orders');
        Route::post('marketplace/orders/{pedido}/claim', [DriverMarketplaceController::class, 'claim'])
            ->name('api.v1.driver.marketplace.orders.claim');
    });
});

// -----------------------------------------------------------------------------
// Marketplace público para la APK Al Día Eats.
// Las rutas de catálogo son públicas ( igual que /tienda/{slug} ); las de
// pedidos requieren el PAT de Sanctum emitido por /api/v1/auth/login.
// -----------------------------------------------------------------------------
Route::prefix('v1/marketplace')->middleware('throttle:60,1')->group(function () {
    Route::get('order-message-attachments/{message}', [MarketplaceOrderChatController::class, 'attachment'])
        ->whereNumber('message')->middleware('signed:relative')->name('api.marketplace.order-messages.attachment');
    Route::get('stores', [MarketplaceApiController::class, 'stores'])
        ->name('api.marketplace.stores');
    Route::get('stores/{slug}', [MarketplaceApiController::class, 'show'])
        ->name('api.marketplace.stores.show');
    Route::get('stores/{slug}/payment-methods', [MarketplaceApiController::class, 'paymentMethods'])
        ->name('api.marketplace.payment-methods');
    Route::get('payments/return', [MarketplaceApiController::class, 'paymentReturn'])
        ->name('api.marketplace.payment.return');
    Route::get('stores/{slug}/categories', [MarketplaceApiController::class, 'categories'])
        ->name('api.marketplace.stores.categories');
    Route::get('stores/{slug}/products', [MarketplaceApiController::class, 'products'])
        ->name('api.marketplace.stores.products');
    Route::post('orders/shipping', [MarketplaceApiController::class, 'shipping'])->name('api.marketplace.orders.shipping');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('orders', [MarketplaceApiController::class, 'orders'])
            ->name('api.marketplace.orders');
        Route::get('order-chats', [MarketplaceOrderChatController::class, 'index'])->name('api.marketplace.order-chats');
        Route::prefix('orders/{order}/messages')->where(['order' => '[0-9]+'])->group(function () {
            Route::get('/', [MarketplaceOrderChatController::class, 'show'])->name('api.marketplace.order-messages.index');
            Route::post('/', [MarketplaceOrderChatController::class, 'store'])->middleware('throttle:messages')->name('api.marketplace.order-messages.store');
            Route::put('{message}', [MarketplaceOrderChatController::class, 'update'])->whereNumber('message')->middleware('throttle:messages')->name('api.marketplace.order-messages.update');
            Route::delete('{message}', [MarketplaceOrderChatController::class, 'destroy'])->whereNumber('message')->name('api.marketplace.order-messages.destroy');
        });
        Route::post('orders', [MarketplaceApiController::class, 'storeOrder'])
            ->name('api.marketplace.orders.store');
        Route::post('orders/{order}/payment', [MarketplaceApiController::class, 'initiatePayment'])
            ->whereNumber('order')
            ->name('api.marketplace.orders.payment');
        Route::get('orders/{order}', [MarketplaceApiController::class, 'order'])
            ->whereNumber('order')
            ->name('api.marketplace.orders.show');
        Route::get('orders/{order}/status', [MarketplaceApiController::class, 'orderStatus'])
            ->whereNumber('order')
            ->name('api.marketplace.orders.status');
        Route::post('orders/{order}/cancel', [MarketplaceApiController::class, 'cancelOrder'])
            ->whereNumber('order')
            ->name('api.marketplace.orders.cancel');
    });
});

// Configuración de marca y registro de la aplicación
Route::get('app/config', ShopBootstrapController::class)
    ->middleware('throttle:api')->name('api.shop.bootstrap');

Route::get('v1/app/config', [MasterConfigController::class, 'publicConfig']);

Route::get('v1/shop/master/marketplace', [MarketplaceApiController::class, 'masterOverview'])
    ->middleware(['api-token', 'throttle:api']);

Route::get('v1/shop/branding', [ShopBrandingController::class, 'show'])
    ->middleware('throttle:api');
Route::post('v1/shop/branding', [ShopBrandingController::class, 'update'])
    ->middleware(['api-token', 'throttle:api']);

// Panel Master: Métricas de Rendimiento y Configuración Global del App
Route::prefix('v1/master')
    ->middleware(['auth:sanctum', 'throttle:delivery'])
    ->group(function () {
        Route::get('dashboard', [MasterConfigController::class, 'dashboard']);
        Route::get('config', [MasterConfigController::class, 'getConfig']);
        Route::post('config', [MasterConfigController::class, 'updateConfig']);
    });

// Punto de Venta (POS Móvil) e Inventario
Route::prefix('v1/pos')
    ->middleware(['auth:sanctum', 'active', 'throttle:60,1'])
    ->group(function () {
        Route::get('catalog', [PosApiController::class, 'catalog']);
        Route::get('stock', [PosApiController::class, 'stock']);
        Route::post('sales', [PosApiController::class, 'storeSale']);
        Route::get('caja/status', [PosApiController::class, 'cajaStatus']);
        Route::post('caja/cerrar', [PosApiController::class, 'cerrarCaja']);
    });

// Zonas de reparto — administración y analítica por tenant
Route::prefix('v1/zones')
    ->middleware(['auth:sanctum', 'active', 'throttle:60,1'])
    ->group(function () {
        Route::get('/', [ZoneController::class, 'index']);
        Route::post('/', [ZoneController::class, 'store']);
        Route::get('resumen', [ZoneController::class, 'resumen']);
        Route::get('geojson', [ZoneController::class, 'geojson']);
        Route::post('pool/{pedido}/asignar', [ZoneController::class, 'asignarPool']);
        Route::put('{zone}', [ZoneController::class, 'update']);
        Route::delete('{zone}', [ZoneController::class, 'destroy']);
    });

Route::post('canales/telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->name('api.canales.telegram.webhook');
Route::post('telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->name('telegram.webhook');
Route::prefix('tenant')->middleware(['verify-tenant-token', 'active', 'throttle:60,1'])->group(function () {
    Route::get('resumen-completo', [TenantDataController::class, 'resumenCompleto'])
        ->name('api.tenant.resumen-completo');
});

// -----------------------------------------------------------------------------
// Utilidades para agentes y clientes no-browser
// -----------------------------------------------------------------------------
//
// OJO: las rutas se registran bajo el prefijo `v1/` a proposito. Laravel
// indexa las rutas por metodo+URI, asi que registrar `api/global-search`
// aqui SOBREESCRIBIRIA la ruta homonima del panel web (routes/web.php) y
// esta quedara anulada. El prefijo `v1` evita la colision.

// Admin: Gestión de solicitudes de repartidores
Route::prefix('v1/admin/repartidores')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->group(function () {
        Route::get('solicitudes', [RepartidorSolicitudesController::class, 'index'])
            ->name('api.admin.repartidores.solicitudes');
        Route::post('{id}/aprobar', [RepartidorSolicitudesController::class, 'aprobar'])
            ->name('api.admin.repartidores.aprobar');
        Route::post('{id}/rechazar', [RepartidorSolicitudesController::class, 'rechazar'])
            ->name('api.admin.repartidores.rechazar');
    });

// OJO: las rutas se registran bajo el prefijo `v1/` a proposito. Laravel
// indexa las rutas por metodo+URI, asi que registrar `api/global-search`
// aqui SOBREESCRIBIRIA la ruta homonima del panel web (routes/web.php) y
// esta quedaria anulada. El prefijo `v1` evita la colision.

// Búsqueda global cross-módulo. La versión del panel web sigue en
// routes/web.php (sesión); esta es la variante para tokens de API.
Route::get('v1/global-search', [GlobalSearchController::class, 'search'])
    ->middleware(['agent-api', 'ability:agent:read', 'throttle:search'])
    ->name('api.global-search.token');

// Validación / consulta de RUT (utilidad pública, no expone datos del tenant).
Route::get('v1/sii/consultar/{rut}', [SiiController::class, 'validarRut'])
    ->middleware('throttle:api')
    ->name('api.sii.consultar.token');
Route::post('v1/sii/validar-rut', [SiiController::class, 'validarRut'])
    ->middleware('throttle:api')
    ->name('api.sii.validar-rut.token');

require __DIR__.'/api/libro-diario.php';
