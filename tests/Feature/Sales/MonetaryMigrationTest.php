<?php

use App\Models\MembershipPlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceListService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// TestCase guards the connection; migrate only this isolated test database.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
});

afterEach(function () {
    $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
});

test('migrated money columns preserve bounds nullability currency checks and defaults', function () {
    $plan = MembershipPlan::factory()->create();
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();
    $service = PriceListService::factory()->create();

    foreach ([['membership_plans', $plan->id, 'price_grosz'], ['orders', $order->id, 'amount_grosz'], ['payments', $payment->id, 'amount_grosz'], ['price_list_services', $service->id, 'price_grosz']] as [$table, $id, $column]) {
        $row = DB::table($table)->where('id', $id);
        foreach ([0, PHP_INT_MAX] as $valid) {
            $row->update([$column => $valid]);
            expect((string) $row->value($column))->toBe((string) $valid);
        }
        $invalid = [-1, null, '9223372036854775808'];
        if (DB::getDriverName() === 'sqlite') {
            $invalid = [...$invalid, 1.5, 'not-an-integer'];
        }
        foreach ($invalid as $value) {
            expect(fn () => $row->update([$column => $value]))->toThrow(QueryException::class);
        }
        if ($table !== 'price_list_services') {
            foreach (['EUR', null] as $currency) {
                expect(fn () => $row->update(['currency' => $currency]))->toThrow(QueryException::class);
            }
            $copy = (array) $row->first();
            unset($copy['id'], $copy['currency']);
            if ($table === 'orders') {
                $copy['public_reference'] = (string) Illuminate\Support\Str::ulid();
            }
            $copyId = DB::table($table)->insertGetId($copy);
            expect(DB::table($table)->where('id', $copyId)->value('currency'))->toBe('PLN');
        }
    }
});
