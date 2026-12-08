<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $this->orderMethods(true);
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE payments ADD COLUMN payu_environment VARCHAR(10)');
            DB::statement('ALTER TABLE payments ADD COLUMN payu_pos_id VARCHAR(32)');
        } else {
            Schema::table('payments', function (Blueprint $table): void {
                $table->string('payu_environment', 10)->nullable();
                $table->string('payu_pos_id', 32)->nullable();
            });
        }
        Schema::table('payments', fn (Blueprint $table) => $table->unique(['provider', 'payu_environment', 'payu_pos_id', 'provider_transaction_id'], 'payments_payu_transaction_unique'));
    }

    public function down(): void
    {
        if (DB::table('payments')->where('provider', 'payu')->exists()) {
            throw new LogicException('Cannot remove PayU payment history.');
        }
        Schema::table('payments', fn (Blueprint $table) => $table->dropUnique('payments_payu_transaction_unique'));
        foreach (['payu_environment', 'payu_pos_id'] as $column) {
            if (DB::getDriverName() === 'sqlite') {
                DB::statement('ALTER TABLE payments DROP COLUMN '.$column);
            } else {
                Schema::table('payments', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        // Never narrow the CHECK at the expense of historical unpaid PayU orders.
        if (! DB::table('orders')->where('payment_method', 'payu')->exists()) {
            $this->orderMethods(false);
        }
    }

    private function orderMethods(bool $expand): void
    {
        $legacy = "payment_method = 'przelewy24'";
        $payu = "payment_method IN ('przelewy24', 'payu')";
        $from = $expand ? $legacy : $payu;
        $to = $expand ? $payu : $legacy;
        if (DB::getDriverName() === 'mysql') {
            $connection = DB::connection();
            $drop = $connection instanceof MySqlConnection && $connection->isMaria() ? 'DROP CONSTRAINT' : 'DROP CHECK';
            DB::statement("ALTER TABLE orders $drop orders_sales_channel_check_0, ADD CONSTRAINT orders_sales_channel_check_0 CHECK ((sales_channel = 'online' AND $to) OR (sales_channel = 'reception' AND payment_method IN ('cash', 'card')))");

            return;
        }
        $sql = DB::scalar("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'orders'");
        if (! is_string($sql)) {
            throw new LogicException('Unexpected orders schema; manual review required.');
        }
        if (str_contains($sql, $to)) {
            return;
        }
        if (! str_contains($sql, $from)) {
            throw new LogicException('Unexpected orders constraint; manual review required.');
        }
        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'orders' AND sql IS NOT NULL");
        $sequence = DB::scalar("SELECT seq FROM sqlite_sequence WHERE name = 'orders'");
        Schema::withoutForeignKeyConstraints(function () use ($sql, $indexes, $sequence, $from, $to): void {
            DB::transaction(function () use ($sql, $indexes, $sequence, $from, $to): void {
                $sql = preg_replace('/CREATE TABLE ["`]?orders["`]?/i', 'CREATE TABLE orders_payu_upgrade', $sql, 1);
                DB::statement(str_replace($from, $to, $sql));
                DB::statement('INSERT INTO orders_payu_upgrade SELECT * FROM orders');
                DB::statement('DROP TABLE orders');
                DB::statement('ALTER TABLE orders_payu_upgrade RENAME TO orders');
                foreach ($indexes as $index) {
                    DB::statement($index->sql);
                }
                if ($sequence !== null) {
                    DB::update("UPDATE sqlite_sequence SET seq = MAX(seq, ?) WHERE name = 'orders'", [$sequence]);
                }
            });
        });
    }
};
