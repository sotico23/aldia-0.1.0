<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\DriverPaymentMethod;
use App\Models\DriverPayout;
use App\Services\DriverPayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DriverPayoutController extends Controller
{
    public function __construct(private readonly DriverPayoutService $payouts) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->payouts->driver($user);

        $payouts = DriverPayout::query()->where('user_id', $user->id)
            ->latest('id')->paginate(15, pageName: 'payout_page')
            ->through(fn (DriverPayout $payout): array => [
                ...$payout->only(['id', 'owner_id', 'amount', 'status', 'note', 'created_at']),
                'method_label' => $payout->method['label'],
            ]);

        return response()->json([
            'eligible_from' => $this->payouts->eligibleFrom(),
            'balances' => $this->payouts->balances($user->id),
            'methods' => $this->methods($user->id),
            'payouts' => $payouts,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function indexMethods(Request $request): JsonResponse
    {
        $this->payouts->driver($request->user());

        return response()->json(['methods' => $this->methods($request->user()->id)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function methods(int $userId): array
    {
        return DriverPaymentMethod::query()->where('user_id', $userId)->orderBy('label')
            ->get()->map(fn (DriverPaymentMethod $method): array => $method->only(['id', 'type', 'label', 'details']))
            ->all();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'integer', 'min:1'],
            'method_id' => ['required', 'integer', 'min:1'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
        ]);

        $payout = $this->payouts->request($request->user(), $data);

        return response()->json(['id' => $payout->id], $payout->wasRecentlyCreated ? 201 : 200);
    }

    public function storeMethod(Request $request): JsonResponse
    {
        $this->payouts->driver($request->user());
        $method = DriverPaymentMethod::create([
            ...$this->methodData($request),
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['id' => $method->id], 201);
    }

    public function updateMethod(Request $request, int $method): JsonResponse
    {
        $paymentMethod = $this->method($request, $method);
        $paymentMethod->update($this->methodData($request));

        return response()->json(['id' => $paymentMethod->id]);
    }

    public function destroyMethod(Request $request, int $method): JsonResponse
    {
        $this->method($request, $method)->delete();

        return response()->json(null, 204);
    }

    /** Lista de bancos disponibles en Chile para transferencia bancaria. */
    public function banks(): JsonResponse
    {
        return response()->json(['banks' => config('driver.banks', [])]);
    }

    private function method(Request $request, int $id): DriverPaymentMethod
    {
        $this->payouts->driver($request->user());

        return DriverPaymentMethod::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    /** @return array{type: string, label: string, details: array<string, string>} */
    private function methodData(Request $request): array
    {
        $bankValues = collect(config('driver.banks', []))->map(fn ($b) => $b['value'])->all();

        $fields = match ($request->input('type')) {
            'bank' => [
                'holder' => ['required', 'string', 'max:120'],
                'tax_id' => ['required', 'string', 'max:24'],
                'bank' => ['required', 'string', 'max:80'],
                'account_type' => ['required', Rule::in(['corriente', 'vista', 'ahorro', 'rut'])],
                'account_number' => ['required', 'string', 'regex:/^[0-9]{1,30}$/'],
            ],
            'binance_pay' => [
                'pay_id' => ['required', 'string', 'regex:/^[0-9]{1,30}$/'],
            ],
            default => [],
        };

        $rules = [
            'type' => ['required', Rule::in(['cash', 'bank', 'binance_pay'])],
            'label' => ['required', 'string', 'max:80'],
        ];
        if ($fields !== []) {
            $rules['details'] = ['required', 'array:'.implode(',', array_keys($fields))];
            foreach ($fields as $field => $validation) {
                $rules["details.{$field}"] = $validation;
            }
        }
        $validated = $request->validate($rules);
        $validated['details'] ??= [];

        return $validated;
    }
}
