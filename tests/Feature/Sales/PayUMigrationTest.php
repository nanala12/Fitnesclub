<?php

use App\Models\Membership;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(DatabaseMigrations::class);
afterEach(fn () => DB::table('payments')->delete());

test('PayU migration preserves legacy orders payments children indexes and foreign keys', function () {
    $migration = require database_path('migrations/2026_11_30_000000_add_payu_payment_support.php');
    $migration->down();
    $order = Order::factory()->paidAtReception()->create();
    $member = Membership::factory()->create(['order_id' => $order->id]);
    $payment = Payment::factory()->create(['order_id' => $order->id, 'provider_session_id' => 'legacy-session']);
    $before = [$order->refresh()->getRawOriginal(), $member->refresh()->getRawOriginal(), $payment->refresh()->getRawOriginal()];
    $indexes = Schema::getIndexListing('orders');
    $migration->up();
    $after = [$order->fresh()->getRawOriginal(), $member->fresh()->getRawOriginal(), $payment->fresh()->getRawOriginal()];
    unset($after[2]['payu_environment'], $after[2]['payu_pos_id']);
    foreach ($before as &$row) {
        ksort($row);
    }
    unset($row);
    foreach ($after as &$row) {
        ksort($row);
    }
    unset($row);
    expect($after)->toBe($before)->and(Schema::getIndexListing('orders'))->toBe($indexes);
    expect(fn () => DB::table('orders')->where('id', $order->id)->delete())->toThrow(QueryException::class);
    expect(Order::factory()->create(['payment_method' => 'payu'])->payment_method->value)->toBe('payu');
    expect(fn () => Order::factory()->create(['payment_method' => 'cash']))->toThrow(QueryException::class);
});

test('provider transaction namespaces are unique without relabelling legacy transactions and rollback refuses PayU history', function () {
    $order = Order::factory()->create(['payment_method' => 'payu']);
    Payment::factory()->create(['provider' => 'payu', 'method' => 'payu', 'order_id' => $order->id, 'payu_environment' => 'sandbox', 'payu_pos_id' => '456', 'provider_transaction_id' => 'ORDER-ID']);
    expect(fn () => Payment::factory()->create(['provider' => 'payu', 'method' => 'payu', 'payu_environment' => 'sandbox', 'payu_pos_id' => '456', 'provider_transaction_id' => 'ORDER-ID']))->toThrow(QueryException::class);
    Payment::factory()->create(['provider' => 'payu', 'method' => 'payu', 'payu_environment' => 'production', 'payu_pos_id' => '456', 'provider_transaction_id' => 'ORDER-ID']);
    Payment::factory()->create(['provider_transaction_id' => 'ORDER-ID']);
    $migration = require database_path('migrations/2026_11_30_000000_add_payu_payment_support.php');
    expect(fn () => $migration->down())->toThrow(LogicException::class, 'history');
    expect(Payment::count())->toBe(3);
});
