<?php

use App\Http\Controllers\Backend\ConfiguracionController;
use App\Http\Controllers\Backend\EmailConfigController;
use App\Http\Controllers\Backend\FinancialAutomationController;
use App\Http\Controllers\Backend\FinancialSettingsController;
use App\Http\Controllers\Backend\GatewaySettingsController;
use App\Http\Controllers\Backend\MailTemplateController;
use App\Http\Controllers\Backend\MaintenanceController;
use App\Http\Controllers\Backend\MarketplaceSettingsController;
use App\Http\Controllers\Backend\MasterPaymentGatewayController;
use App\Http\Controllers\Backend\PaisController;
use App\Http\Controllers\Backend\RepartidorRevisionesController;
use App\Http\Controllers\Backend\RepartidorSolicitudesController;
use App\Http\Controllers\Backend\ReporteController;
use App\Http\Controllers\Backend\ShopAuthSettingsController;
use App\Http\Controllers\Backend\StoreAdController;
use App\Http\Controllers\Backend\SubscriptionCouponController;
use App\Http\Controllers\Backend\UsuarioRolController;
use App\Http\Controllers\Backend\WalletSettingsController;
use App\Http\Controllers\Backend\WebhookSettingsController;
use App\Http\Controllers\Backend\WebSettingController;
use App\Livewire\NotificationSoundSettings;
use App\Livewire\SystemSettingsPage;
use App\Livewire\UsuariosSuscripciones;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::middleware(['auth', RoleMiddleware::using('Master'), 'throttle:60,1'])->group(function () {
    Route::get('pasarelas-plataforma', [MasterPaymentGatewayController::class, 'index'])->name('pagos.metodos-plataforma');
    Route::put('pasarelas-plataforma', [MasterPaymentGatewayController::class, 'update'])->name('pagos.metodos-plataforma.update');
});

Route::middleware(['auth', RoleMiddleware::using('Master'), 'throttle:60,1'])
    ->prefix('configuracion-web/login-y-apk')->name('configuracion-web.shop-auth.')
    ->group(function () {
        Route::get('/', [ShopAuthSettingsController::class, 'index'])->name('index');
        Route::put('/', [ShopAuthSettingsController::class, 'update'])->name('update');
        Route::get('/validar', [ShopAuthSettingsController::class, 'check'])->name('check');
        Route::put('/telegram', [ShopAuthSettingsController::class, 'updateTelegram'])->name('telegram.update');
        Route::post('/telegram/probar', [WebSettingController::class, 'testTelegramLogin'])->name('telegram.test');
        Route::post('/telegram/desvincular', [WebSettingController::class, 'disconnectTelegramLogin'])->name('telegram.disconnect');
        Route::post('/identidad', [ShopAuthSettingsController::class, 'updateBranding'])->name('branding');
    });

Route::middleware(['permission:admin.reportes.viewAny'])->group(function () {
    Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
});

Route::middleware(['permission:admin.configuracion.viewAny'])->group(function () {
    Route::resource('configuracion', ConfiguracionController::class)->except(['create', 'show', 'edit'])->middleware('ownership:configuracion');
});

Route::middleware(['permission:admin.countries.viewAny'])->group(function () {
    Route::resource('paises', PaisController::class)->parameters(['paises' => 'country'])->except(['create', 'show', 'edit']);
    Route::patch('paises/{country}/toggle', [PaisController::class, 'toggle'])->name('paises.toggle');
});

Route::middleware(['permission:admin.web-settings.viewAny'])->group(function () {
    Route::prefix('admin/repartidores')->name('admin.repartidores.')->group(function () {
        Route::get('revision', [RepartidorRevisionesController::class, 'index'])->name('revision');
        Route::get('solicitudes', [RepartidorSolicitudesController::class, 'index'])->name('solicitudes');
        Route::get('{id}/detalle', [RepartidorSolicitudesController::class, 'detalle'])->name('detalle');
        Route::get('{id}/documentos/{tipo}', [RepartidorSolicitudesController::class, 'documento'])->name('documento');
        Route::post('{id}/aprobar', [RepartidorSolicitudesController::class, 'aprobar'])->name('aprobar');
        Route::post('{id}/rechazar', [RepartidorSolicitudesController::class, 'rechazar'])->name('rechazar');
    });

    Route::post('configuracion-web/test-social', [WebSettingController::class, 'testSocialConnection'])->name('configuracion-web.test-social')->middleware(RoleMiddleware::using('Master'));
    Route::post('web-settings/telegram-login/test', [WebSettingController::class, 'testTelegramLogin'])->name('web-settings.telegram-login.test')->middleware(RoleMiddleware::using('Master'));
    Route::post('web-settings/telegram-login/disconnect', [WebSettingController::class, 'disconnectTelegramLogin'])->name('web-settings.telegram-login.disconnect')->middleware(RoleMiddleware::using('Master'));

    Route::middleware('throttle:60,1')->group(function () {
        Route::get('configuracion-web/financial-settings', [FinancialSettingsController::class, 'show'])->name('configuracion-web.financial-settings');
        Route::put('configuracion-web/financial-settings', [FinancialSettingsController::class, 'update'])->name('configuracion-web.financial-settings.update');

        Route::get('configuracion-web/gateway-settings', [GatewaySettingsController::class, 'show'])->name('configuracion-web.gateway-settings');
        Route::put('configuracion-web/gateway-settings/services', [GatewaySettingsController::class, 'updateServiceSettings'])->name('configuracion-web.gateway-settings.services');
        Route::put('configuracion-web/gateway-settings/webpay', [GatewaySettingsController::class, 'updateWebpay'])->name('configuracion-web.gateway-settings.webpay');
        Route::put('configuracion-web/gateway-settings/paypal', [GatewaySettingsController::class, 'updatePaypal'])->name('configuracion-web.gateway-settings.paypal');
        Route::put('configuracion-web/gateway-settings/mercadopago', [GatewaySettingsController::class, 'updateMercadopago'])->name('configuracion-web.gateway-settings.mercadopago');

        Route::put('configuracion-web/gateway-settings/capture', [GatewaySettingsController::class, 'updateCaptureSettings'])->name('configuracion-web.gateway-settings.capture');

        Route::put('configuracion-web/gateway-settings/telegram', [GatewaySettingsController::class, 'updateTelegram'])->name('configuracion-web.gateway-settings.telegram')->middleware(RoleMiddleware::using('Master'));
        Route::post('configuracion-web/gateway-settings/telegram/test', [GatewaySettingsController::class, 'testTelegram'])->name('configuracion-web.gateway-settings.telegram.test')->middleware(RoleMiddleware::using('Master'));
        Route::post('configuracion-web/gateway-settings/telegram/webhook', [GatewaySettingsController::class, 'setTelegramWebhook'])->name('configuracion-web.gateway-settings.telegram.webhook')->middleware(RoleMiddleware::using('Master'));
        Route::delete('configuracion-web/gateway-settings/telegram/webhook', [GatewaySettingsController::class, 'deleteTelegramWebhook'])->name('configuracion-web.gateway-settings.telegram.webhook.delete')->middleware(RoleMiddleware::using('Master'));

        Route::put('configuracion-web/gateway-settings/whatsapp', [GatewaySettingsController::class, 'updateWhatsApp'])->name('configuracion-web.gateway-settings.whatsapp')->middleware(RoleMiddleware::using('Master'));
        Route::post('configuracion-web/gateway-settings/whatsapp/test', [GatewaySettingsController::class, 'testWhatsApp'])->name('configuracion-web.gateway-settings.whatsapp.test')->middleware(RoleMiddleware::using('Master'));
        Route::post('configuracion-web/gateway-settings/whatsapp/webhook', [GatewaySettingsController::class, 'setWhatsAppWebhook'])->name('configuracion-web.gateway-settings.whatsapp.webhook')->middleware(RoleMiddleware::using('Master'));

        Route::get('configuracion-web/marketplace-settings', [MarketplaceSettingsController::class, 'show'])->name('configuracion-web.marketplace-settings');
        Route::put('configuracion-web/marketplace-settings', [MarketplaceSettingsController::class, 'update'])->name('configuracion-web.marketplace-settings.update');

        Route::get('configuracion-web/wallet-settings', [WalletSettingsController::class, 'show'])->name('configuracion-web.wallet-settings');
        Route::put('configuracion-web/wallet-settings', [WalletSettingsController::class, 'update'])->name('configuracion-web.wallet-settings.update');

        Route::get('configuracion-web/webhook-settings', [WebhookSettingsController::class, 'show'])->name('configuracion-web.webhook-settings');

        Route::get('configuracion-web/financial-automations', [FinancialAutomationController::class, 'show'])->name('configuracion-web.financial-automations');
        Route::put('configuracion-web/financial-automations', [FinancialAutomationController::class, 'update'])->name('configuracion-web.financial-automations.update');
    });

    Route::middleware(['role:Master|Super Admin', 'permission:admin.web-settings.edit'])->group(function () {
        Route::get('configuracion-web/mantenimiento', [MaintenanceController::class, 'index'])
            ->name('configuracion-web.maintenance');
        Route::post('configuracion-web/mantenimiento/ejecutar', [MaintenanceController::class, 'execute'])
            ->name('configuracion-web.maintenance.execute')->middleware('throttle:10,1');
    });

    Route::get('configuracion-web/sonidos', NotificationSoundSettings::class)
        ->name('configuracion-web.sounds')
        ->middleware('permission:admin.web-settings.edit');

    Route::get('configuracion-web/servidor', SystemSettingsPage::class)
        ->name('configuracion-web.system-settings')
        ->middleware('permission:admin.web-settings.edit');

    Route::patch('configuracion-web/whatsapp-contact', [WebSettingController::class, 'updateWhatsAppContact'])
        ->name('configuracion-web.whatsapp-contact.update')
        ->middleware(RoleMiddleware::using('Master'));
    Route::middleware([RoleMiddleware::using('Master'), 'throttle:60,1'])->group(function (): void {
        Route::get('configuracion-web/anuncios', [StoreAdController::class, 'index'])->name('configuracion-web.ads.index');
        Route::post('configuracion-web/anuncios/plazos', [StoreAdController::class, 'storePackage'])->name('configuracion-web.ads.packages.store');
        Route::put('configuracion-web/anuncios/plazos/{package}', [StoreAdController::class, 'updatePackage'])->whereNumber('package')->name('configuracion-web.ads.packages.update');
        Route::delete('configuracion-web/anuncios/plazos/{package}', [StoreAdController::class, 'destroyPackage'])->whereNumber('package')->name('configuracion-web.ads.packages.destroy');
        Route::patch('configuracion-web/anuncios/{store}', [StoreAdController::class, 'update'])->whereNumber('store')->name('configuracion-web.ads.update');
        Route::patch('configuracion-web/anuncios/solicitudes/{adRequest}', [StoreAdController::class, 'respond'])->whereNumber('adRequest')->name('configuracion-web.ads.requests.respond');
    });
    Route::post('configuracion-web/paginas', [WebSettingController::class, 'updatePages'])
        ->name('configuracion-web.pages.update')
        ->middleware('permission:admin.web-settings.edit');
    Route::resource('configuracion-web', WebSettingController::class)->only(['index', 'update']);
    Route::middleware([RoleMiddleware::using('Master'), 'throttle:60,1'])
        ->prefix('configuracion-web/cupones-suscripcion')->name('configuracion-web.subscription-coupons.')
        ->group(function () {
            Route::get('redenciones', [SubscriptionCouponController::class, 'redemptions'])->name('redemptions');
            Route::post('/', [SubscriptionCouponController::class, 'store'])->name('store');
            Route::put('{coupon}', [SubscriptionCouponController::class, 'update'])->name('update');
            Route::delete('{coupon}', [SubscriptionCouponController::class, 'destroy'])->name('destroy');
        });
});

Route::middleware(['permission:admin.mail-templates.viewAny'])->group(function () {
    Route::resource('mail-templates', MailTemplateController::class)->except(['create', 'show', 'edit'])->middleware('ownership:mailTemplate');
    Route::post('mail-templates/test', [MailTemplateController::class, 'test'])->name('mail-templates.test');
    Route::patch('mail-templates/{mailTemplate}/toggle', [MailTemplateController::class, 'toggle'])->name('mail-templates.toggle')->middleware('ownership:mailTemplate');
});

Route::middleware(['permission:admin.email-config.viewAny'])->group(function () {
    Route::prefix('marketing')->group(function () {
        Route::resource('email-config', EmailConfigController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('ownership:emailConfig');
        Route::post('email-config/{emailConfig}/test', [EmailConfigController::class, 'test'])->name('email-config.test')->middleware('ownership:emailConfig');
        Route::post('email-config/{emailConfig}/set-default', [EmailConfigController::class, 'setDefault'])->name('email-config.set-default')->middleware('ownership:emailConfig');
        Route::post('email-config/{emailConfig}/set-active', [EmailConfigController::class, 'setActive'])->name('email-config.set-active')->middleware('ownership:emailConfig');
        Route::get('email-config/{emailConfig}/logs', [EmailConfigController::class, 'logs'])->name('email-config.logs')->middleware('ownership:emailConfig');
    });
});

Route::middleware(['permission:admin.usuarios.viewAny'])->group(function () {
    Route::post('usuarios-roles/user/create', [UsuarioRolController::class, 'storeUser'])->name('usuarios-roles.user.store')->middleware('role:Master');
    Route::post('usuarios-roles/role', [UsuarioRolController::class, 'storeRole'])->name('usuarios-roles.role.store');
    Route::put('usuarios-roles/role/{role}', [UsuarioRolController::class, 'updateRole'])->name('usuarios-roles.role.update');
    Route::delete('usuarios-roles/role/{role}', [UsuarioRolController::class, 'destroyRole'])->name('usuarios-roles.role.destroy');

    Route::post('usuarios-roles/permission', [UsuarioRolController::class, 'storePermission'])->name('usuarios-roles.permission.store')->middleware('role:Master');
    Route::put('usuarios-roles/permission/{permission}', [UsuarioRolController::class, 'updatePermission'])->name('usuarios-roles.permission.update')->middleware('role:Master');
    Route::delete('usuarios-roles/permission/{permission}', [UsuarioRolController::class, 'destroyPermission'])->name('usuarios-roles.permission.destroy')->middleware('role:Master');

    Route::patch('usuarios-roles/user/{user}', [UsuarioRolController::class, 'updateUser'])->name('usuarios-roles.user.update')->middleware(['ownership:user', 'permission:admin.usuarios.edit']);
    Route::post('usuarios-roles/user/{user}/reset-password', [UsuarioRolController::class, 'resetUserPassword'])->name('usuarios-roles.user.reset-password')->middleware('ownership:user');
    Route::post('usuarios-roles/user/{user}/toggle-ban', [UsuarioRolController::class, 'toggleBan'])->name('usuarios-roles.user.toggle-ban')->middleware(['ownership:user', 'permission:admin.usuarios.edit']);
    Route::delete('usuarios-roles/user/{user}', [UsuarioRolController::class, 'destroyUser'])->name('usuarios-roles.user.destroy')->middleware(['ownership:user', 'can-delete-users']);

    Route::patch('usuarios-roles/public-profile/{publicProfile}/toggle-official', [UsuarioRolController::class, 'toggleOfficial'])->name('usuarios-roles.toggle-official')->middleware(['ownership:publicProfile', 'permission:admin.usuarios.edit']);
    Route::patch('usuarios-roles/public-profile/{publicProfile}/toggle-status', [UsuarioRolController::class, 'toggleStatus'])->name('usuarios-roles.toggle-status')->middleware(['ownership:publicProfile', 'permission:admin.usuarios.edit']);
    Route::patch('usuarios-roles/public-profile/{publicProfile}/verification', [UsuarioRolController::class, 'updateStoreVerification'])
        ->name('usuarios-roles.store-verification')
        ->middleware(RoleMiddleware::using('Master'));
    Route::get('usuarios-roles/suscripciones', UsuariosSuscripciones::class)
        ->name('usuarios-roles.subscriptions')
        ->middleware(RoleMiddleware::using('Master'));
    Route::get('usuarios-roles', [UsuarioRolController::class, 'index'])->name('usuarios-roles.index');
    Route::resource('usuarios-roles', UsuarioRolController::class)->except(['create', 'show', 'edit', 'update', 'index'])->middleware(['ownership:usuarioRol', 'permission:admin.usuarios.edit']);
});
