<?php

use App\Models\MembershipPlan;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// TestCase guards the connection; migrate only this isolated test database.
beforeEach(function () {
    $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn (string $path): bool => basename($path) <= '2026_11_23_010000_assign_prices_directly_to_categories.php'));
    $this->artisan('migrate', ['--force' => true, '--path' => $paths, '--realpath' => true])->assertSuccessful();
});

afterEach(function () {
    $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
});

test('migrated money columns preserve bounds nullability currency checks and defaults', function () {
    $plan = MembershipPlan::factory()->create();
    $order = Order::factory()->create(['payment_method' => 'przelewy24']);
    $payment = Payment::factory()->for($order)->create();
    $serviceId = DB::table('price_list_services')->insertGetId(['category' => 'gym', 'name' => 'Test', 'price_grosz' => 100]);

    $categories = require database_path('migrations/2026_11_23_010000_assign_prices_directly_to_categories.php');
    $categories->down();
    expect(fn () => DB::table('price_list_services')->where('id', $serviceId)->update(['price_grosz' => -1]))->toThrow(QueryException::class);
    $categories->up();
    expect((int) DB::table('price_list_services')->where('id', $serviceId)->value('price_grosz'))->toBe(100);

    foreach ([['membership_plans', $plan->id, 'price_grosz'], ['orders', $order->id, 'amount_grosz'], ['payments', $payment->id, 'amount_grosz'], ['price_list_services', $serviceId, 'price_grosz']] as [$table, $id, $column]) {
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
                $copy['public_reference'] = (string) Str::ulid();
            }
            $copyId = DB::table($table)->insertGetId($copy);
            expect(DB::table($table)->where('id', $copyId)->value('currency'))->toBe('PLN');
        }
    }
});
