<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\TenantBankAccount;
use App\Models\TenantCryptoWallet;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UserProfileController extends Controller
{
    public function show()
    {
        $user = Auth::user();
        $canManagePaymentAccounts = $this->canManagePaymentAccounts($user);
        $ownerId = $user->getOwnerId();

        $bankAccounts = [];
        $binancePay = null;
        $cryptoWallets = [];

        if ($canManagePaymentAccounts) {
            $bankAccounts = TenantBankAccount::withoutGlobalScope(OwnerScope::class)
                ->where('owner_id', $ownerId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (TenantBankAccount $account): array => [
                    'id' => $account->id,
                    'bank_name' => $account->bank_name,
                    'account_type' => $account->account_type,
                    'account_number' => $account->account_number,
                    'holder_name' => $account->holder_name,
                    'holder_rut' => $account->holder_rut,
                    'email' => $account->email,
                    'currency' => $account->currency,
                    'notes' => $account->notes,
                    'is_active' => (bool) $account->is_active,
                ])
                ->values()
                ->all();

            $wallets = TenantCryptoWallet::withoutGlobalScope(OwnerScope::class)
                ->where('owner_id', $ownerId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $binanceModel = $wallets->first(fn (TenantCryptoWallet $wallet): bool => (bool) $wallet->is_binance_pay);
            if ($binanceModel) {
                $binancePay = [
                    'id' => $binanceModel->id,
                    'pay_id' => $binanceModel->pay_id,
                    'holder_label' => $binanceModel->holder_label,
                    'qr_url' => $binanceModel->qrUrl(),
                    'notes' => $binanceModel->notes,
                    'is_active' => (bool) $binanceModel->is_active,
                ];
            }

            $cryptoWallets = $wallets
                ->filter(fn (TenantCryptoWallet $wallet): bool => ! $wallet->is_binance_pay)
                ->map(fn (TenantCryptoWallet $wallet): array => [
                    'id' => $wallet->id,
                    'wallet_name' => $wallet->wallet_name,
                    'currency' => $wallet->currency,
                    'network' => $wallet->network,
                    'address' => $wallet->address,
                    'pay_id' => $wallet->pay_id,
                    'holder_label' => $wallet->holder_label,
                    'qr_url' => $wallet->qrUrl(),
                    'notes' => $wallet->notes,
                    'is_active' => (bool) $wallet->is_active,
                ])
                ->values()
                ->all();
        }

        $profileData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'rut' => $user->rut,
            'telefono' => $user->telefono,
            'direccion' => $user->direccion,
            'giro' => $user->giro,
            'ciudad' => $user->ciudad,
            'region' => $user->region,
            'comuna' => $user->comuna,
            'fecha_nacimiento' => $user->fecha_nacimiento,
            'genero' => $user->genero,
            'tipo_entidad' => $user->tipo_entidad,
            'job' => $user->job,
            'location' => $user->location,
            'profile_photo_url' => $user->profile_photo_url,
            'cover_photo_path' => $user->cover_photo_path,
            'business_logo_url' => $user->businessLogoUrl(),
            'business_name' => $user->business_name,
            'roles' => $user->getRoleNames()->toArray(),
            'permissions' => $user->getAllPermissions()->pluck('name')->toArray(),
            'email_verified_at' => $user->email_verified_at,
            'created_at' => $user->created_at,
            'two_factor_enabled' => ! empty($user->two_factor_secret),
        ];

        return Inertia::render('settings/MiInformacion', [
            'profile' => $profileData,
            'canManagePaymentAccounts' => $canManagePaymentAccounts,
            'bankAccounts' => $bankAccounts,
            'binancePay' => $binancePay,
            'cryptoWallets' => $cryptoWallets,
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'rut' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:500',
            'giro' => 'nullable|string|max:255',
            'ciudad' => 'nullable|string|max:255',
            'region' => 'nullable|string|max:255',
            'comuna' => 'nullable|string|max:255',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|string|max:50',
            'job' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'business_name' => 'nullable|string|max:255',
        ]);

        $user->update($validated);

        if ($request->hasFile('business_logo')) {
            if ($user->business_logo_path) {
                Storage::disk('public')->delete($user->business_logo_path);
            }
            $path = $request->file('business_logo')->store('logos', 'public');
            $user->update(['business_logo_path' => $path]);
        }

        if ($request->boolean('remove_business_logo') && $user->business_logo_path) {
            Storage::disk('public')->delete($user->business_logo_path);
            $user->update(['business_logo_path' => null]);
        }

        return redirect()->back()->with('success', 'Información actualizada correctamente.');
    }

    public function storeBankAccount(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:120'],
            'account_type' => ['required', 'string', 'max:80'],
            'account_number' => ['required', 'string', 'max:80'],
            'holder_name' => ['required', 'string', 'max:150'],
            'holder_rut' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'currency' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $ownerId = $user->getOwnerId();

        TenantBankAccount::create([
            ...$validated,
            'owner_id' => $ownerId,
            'currency' => strtoupper(trim((string) ($validated['currency'] ?? 'CLP'))) ?: 'CLP',
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Cuenta bancaria registrada correctamente.');
    }

    public function updateBankAccount(Request $request, TenantBankAccount $bankAccount): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);
        abort_unless((int) $bankAccount->owner_id === (int) $user->getOwnerId(), 403);

        $validated = $request->validate([
            'bank_name' => ['sometimes', 'required', 'string', 'max:120'],
            'account_type' => ['sometimes', 'required', 'string', 'max:80'],
            'account_number' => ['sometimes', 'required', 'string', 'max:80'],
            'holder_name' => ['sometimes', 'required', 'string', 'max:150'],
            'holder_rut' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'currency' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('currency', $validated)) {
            $validated['currency'] = strtoupper(trim((string) ($validated['currency'] ?? 'CLP'))) ?: 'CLP';
        }

        $bankAccount->update($validated);

        return back()->with('success', 'Cuenta bancaria actualizada correctamente.');
    }

    public function destroyBankAccount(TenantBankAccount $bankAccount): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);
        abort_unless((int) $bankAccount->owner_id === (int) $user->getOwnerId(), 403);

        $bankAccount->delete();

        return back()->with('success', 'Cuenta bancaria eliminada correctamente.');
    }

    public function upsertBinancePay(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);

        $validated = $request->validate([
            'pay_id' => ['nullable', 'string', 'max:120'],
            'holder_label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_qr' => ['nullable', 'boolean'],
        ]);

        $ownerId = $user->getOwnerId();

        $wallet = TenantCryptoWallet::withoutGlobalScope(OwnerScope::class)
            ->firstOrNew([
                'owner_id' => $ownerId,
                'is_binance_pay' => true,
            ]);

        $qrPath = $wallet->qr_path;

        if ($request->boolean('remove_qr') && $qrPath) {
            Storage::disk('public')->delete($qrPath);
            $qrPath = null;
        }

        if ($request->hasFile('qr_image')) {
            if ($qrPath) {
                Storage::disk('public')->delete($qrPath);
            }
            $qrPath = $request->file('qr_image')->store('payment-qrs', 'public');
        }

        $isActive = $request->boolean('is_active', true);
        $payId = filled($validated['pay_id'] ?? null) ? trim((string) $validated['pay_id']) : null;

        if ($isActive && $qrPath === null && $payId === null) {
            throw ValidationException::withMessages([
                'qr_image' => 'Sube el código QR de Binance Pay o ingresa tu Binance Pay ID / UID.',
            ]);
        }

        $wallet->fill([
            'owner_id' => $ownerId,
            'wallet_name' => 'Binance Pay',
            'currency' => 'USDT',
            'network' => 'Binance Pay',
            'pay_id' => $payId,
            'holder_label' => filled($validated['holder_label'] ?? null) ? trim((string) $validated['holder_label']) : null,
            'qr_path' => $qrPath,
            'notes' => $validated['notes'] ?? null,
            'is_binance_pay' => true,
            'is_active' => $isActive,
        ]);
        $wallet->save();

        return back()->with('success', 'Configuración de Binance Pay guardada correctamente.');
    }

    public function storeCryptoWallet(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);

        $validated = $request->validate([
            'wallet_name' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'max:30'],
            'network' => ['nullable', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:255'],
            'pay_id' => ['nullable', 'string', 'max:120'],
            'holder_label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
        ]);

        $qrPath = null;
        if ($request->hasFile('qr_image')) {
            $qrPath = $request->file('qr_image')->store('payment-qrs', 'public');
        }

        TenantCryptoWallet::create([
            'owner_id' => $user->getOwnerId(),
            'wallet_name' => trim($validated['wallet_name']),
            'currency' => strtoupper(trim($validated['currency'])),
            'network' => filled($validated['network'] ?? null) ? trim((string) $validated['network']) : null,
            'address' => trim($validated['address']),
            'pay_id' => filled($validated['pay_id'] ?? null) ? trim((string) $validated['pay_id']) : null,
            'holder_label' => filled($validated['holder_label'] ?? null) ? trim((string) $validated['holder_label']) : null,
            'qr_path' => $qrPath,
            'notes' => $validated['notes'] ?? null,
            'is_binance_pay' => false,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Billetera cripto registrada correctamente.');
    }

    public function updateCryptoWallet(Request $request, TenantCryptoWallet $cryptoWallet): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);
        abort_unless((int) $cryptoWallet->owner_id === (int) $user->getOwnerId(), 403);
        abort_if($cryptoWallet->is_binance_pay, 404);

        $validated = $request->validate([
            'wallet_name' => ['sometimes', 'required', 'string', 'max:100'],
            'currency' => ['sometimes', 'required', 'string', 'max:30'],
            'network' => ['nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'pay_id' => ['nullable', 'string', 'max:120'],
            'holder_label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_qr' => ['nullable', 'boolean'],
        ]);

        $qrPath = $cryptoWallet->qr_path;

        if ($request->boolean('remove_qr') && $qrPath) {
            Storage::disk('public')->delete($qrPath);
            $qrPath = null;
        }

        if ($request->hasFile('qr_image')) {
            if ($qrPath) {
                Storage::disk('public')->delete($qrPath);
            }
            $qrPath = $request->file('qr_image')->store('payment-qrs', 'public');
        }

        unset($validated['qr_image'], $validated['remove_qr']);

        if (array_key_exists('currency', $validated)) {
            $validated['currency'] = strtoupper(trim((string) $validated['currency']));
        }

        $cryptoWallet->update([
            ...$validated,
            'qr_path' => $qrPath,
        ]);

        return back()->with('success', 'Billetera cripto actualizada correctamente.');
    }

    public function destroyCryptoWallet(TenantCryptoWallet $cryptoWallet): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($this->canManagePaymentAccounts($user), 403);
        abort_unless((int) $cryptoWallet->owner_id === (int) $user->getOwnerId(), 403);

        if ($cryptoWallet->qr_path) {
            Storage::disk('public')->delete($cryptoWallet->qr_path);
        }

        $cryptoWallet->delete();

        return back()->with('success', 'Billetera cripto eliminada correctamente.');
    }

    private function canManagePaymentAccounts(User $user): bool
    {
        if ($user->hasAnyRole(['Cliente', 'Proveedor', 'Repartidor'])) {
            return false;
        }

        return $user->creator_id === null
            || $user->hasAnyRole(['Master', 'Super Admin', 'Administrador', 'Owner'])
            || $user->can('admin.configuracion.edit');
    }
}
