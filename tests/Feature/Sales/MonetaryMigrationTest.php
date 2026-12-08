<?php

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// TestCase guards the connection; migrate only this isolated test database.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    expect(DB::table('migrations')->count())->toBe(count(glob(database_path('migrations/*.php'))));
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

test('all migrations can roll back and reapply on an empty isolated database', function () {
    $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
    expect(DB::table('migrations')->count())->toBe(0);
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    expect(DB::table('migrations')->count())->toBe(count(glob(database_path('migrations/*.php'))));
});

test('check replacements preserve history and enforce both old and new rules', function () {
    $order = Order::factory()->paidAtReception()->create();
    $membership = Membership::factory()->for($order)->create();
    $actor = User::factory()->employee()->create();
    $before = $membership->refresh()->getRawOriginal();
    $indexes = Schema::getIndexListing('memberships');
    $activation = require database_path('migrations/2026_11_23_020000_allow_non_expiring_entry_activation.php');
    $activation->down();
    $values = ['starts_on' => '2026-12-08', 'activated_at' => now(), 'activated_by_user_id' => $actor->id, 'entries_granted' => 4, 'entries_remaining' => 4];
    expect(fn () => DB::table('memberships')->where('id', $membership->id)->update($values))->toThrow(QueryException::class);
    $activation->up();
    expect($membership->fresh()->getRawOriginal())->toBe($before)
        ->and(Schema::getIndexListing('memberships'))->toBe($indexes);
    DB::table('memberships')->where('id', $membership->id)->update($values);
    expect(fn () => $activation->down())->toThrow(LogicException::class);
    DB::table('memberships')->where('id', $membership->id)->update(['expires_on' => '2027-01-07']);

    $payu = require database_path('migrations/2026_11_30_000000_add_payu_payment_support.php');
    $orderBefore = $order->refresh()->getRawOriginal();
    $payu->down();
    expect(fn () => DB::table('orders')->where('id', $order->id)->update(['sales_channel' => 'online', 'payment_method' => 'payu', 'status' => 'pending']))->toThrow(QueryException::class);
    $payu->up();
    expect($order->fresh()->getRawOriginal())->toBe($orderBefore);
    DB::table('orders')->where('id', $order->id)->update(['sales_channel' => 'online', 'payment_method' => 'payu', 'status' => 'pending']);
    expect(fn () => DB::table('orders')->where('id', $order->id)->update(['payment_method' => 'cash']))->toThrow(QueryException::class);
});
