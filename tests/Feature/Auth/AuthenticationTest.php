<?php

use App\Models\Cliente;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('home'));
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('al reabrir la web o la aplicación instalada se respeta el panel del usuario', function (string $role, string $route) {
    User::factory()->create();
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($role, 'web'));
    if ($role === 'Cliente') {
        Cliente::factory()->create(['user_id' => $user->id]);
    }
    if ($role === 'Proveedor') {
        Proveedor::factory()->create(['user_id' => $user->id]);
    }
    if ($role === 'Cajero') {
        $user->givePermissionTo(Permission::findOrCreate('ventas.pos.viewAny', 'web'));
    }
    $this->actingAs($user)->get(route('home'))->assertRedirectToRoute($route);
    $this->get(route('login'))->assertRedirectToRoute($route);
    $contact = $this->get(route('contacto'));
    if (in_array($role, ['Cliente', 'Proveedor'], true)) {
        $contact->assertRedirectToRoute($route);
    } else {
        $contact->assertOk();
    }
})->with([
    ['Master', 'dashboard'],
    ['Cliente', 'cliente.dashboard'],
    ['Proveedor', 'proveedor.dashboard'],
    ['Cajero', 'cajero.dashboard'],
]);

test('la portada vuelve a estar disponible al cerrar sesión', function () {
    $this->get('/')->assertOk();
    $this->actingAs(User::factory()->create())->get('/')->assertRedirectToRoute('dashboard');
    $this->post(route('logout'))->assertRedirectToRoute('home');
    $this->get('/')->assertOk();
    $this->assertGuest();
});
