# Zgodność migracji z MariaDB przy połączeniu mysql — LH.pl

Zakres: PLN, ORD, PAY, BR-006 i NFR-008. Zmiana historycznych migracji naprawia tworzenie nowych tabel; nie aktualizuje tabel z migracji już oznaczonych jako wykonane. Bez zmian cen, snapshotów, relacji i reguł aktywacji.

Poprawki obejmują tworzenie CHECK dla kwot/walut oraz zastępowanie CHECK w migracjach aktywacji i PayU. Laravel rozpoznaje rzeczywistą MariaDB przez istniejące `MySqlConnection::isMaria()`: używa wtedy `DROP CONSTRAINT`, a na MySQL zachowuje `DROP CHECK`. Wyrażenia ograniczeń i reguły biznesowe pozostają takie same. Sprawdzono wszystkie 34 pliki migracji.

Test wykonujemy na lokalnej MariaDB 10.11.14 przez połączenie Laravel `mysql`, na osobnej instancji z bazą `activefit_testing`. Nie jest to weryfikacja wersji serwera LH.pl. Test obejmuje pełny zestaw migracji, rollback i ponowne wykonanie, zakresy kwot, waluty, domyślne wartości, zachowanie historii i indeksów oraz stare i nowe ograniczenia aktywacji/PayU. SQLite: wykonanie zablokowane brakiem sterownika PDO SQLite. Nie używamy `migrate:fresh`. Wynik końcowy: 3 testy / 51 asercji zaliczone; Pint, PHPStan dla dwóch zmienionych migracji oraz `git diff --check` zaliczone.

## Procedura na hostingu

Nie wykonano wdrożenia ani połączenia z bazą LH.pl. Użyj katalogu aplikacji zawierającego `artisan` oraz właściwego PHP CLI (zgodnego z composer.lock, co najmniej 8.4). Poniższe polecenia zakładają, że jest to `php`. Prześlij poprawione migracje z 2026_11_20_000000, 2026_11_20_020000, 2026_11_23_010000, 2026_11_23_020000 i 2026_11_30_000000 przez dotychczasowy mechanizm wdrożenia. Nie zmieniaj .env, zależności ani serwera.

Przed operacją wykonaj kopię bazy w panelu hostingu i sprawdź możliwość jej odtworzenia. Nie zapisuj kopii w publicznym katalogu WWW. W uzgodnionym oknie serwisowym zatrzymaj również procesy zapisujące do bazy (kolejki i zadania cykliczne); samo `artisan down` nie zatrzymuje workerów.

```bash
php -v
php artisan down
php artisan migrate:status
```

Następnie uruchom odczyt stanu dziennika i tabel. Polecenie nie odczytuje rekordów klientów, nie modyfikuje schematu ani danych. Brak pliku .env lub błędy połączenia są powodem przerwania procedury.

```bash
php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo 'Driver: '.DB::getDriverName().PHP_EOL;
echo 'Server: '.DB::selectOne('SELECT VERSION() AS version')->version.PHP_EOL;
$targets = [
    '2026_11_20_000000_create_membership_sales_tables' => [
        'membership_plans', 'orders', 'payments', 'memberships',
        'membership_entries', 'membership_adjustments',
        'document_deliveries', 'document_delivery_attempts',
    ],
    '2026_11_20_020000_create_price_list_groups_and_services' => [
        'price_list_groups', 'price_list_services',
    ],
    '2026_11_23_010000_assign_prices_directly_to_categories' => [
        'price_list_services_direct', 'price_list_services_grouped',
    ],
];
$blocked = false;
foreach ($targets as $migration => $tables) {
    $ran = Schema::hasTable('migrations')
        && DB::table('migrations')->where('migration', $migration)->exists();
    echo $migration.': '.($ran ? 'Ran' : 'Pending').PHP_EOL;
    foreach ($tables as $table) {
        $exists = Schema::hasTable($table);
        echo '  '.$table.': '.($exists ? 'EXISTS' : 'absent').PHP_EOL;
        if (!$ran && $exists) {
            $blocked = true;
        }
    }
}
$payuRan = Schema::hasTable('migrations')
    && DB::table('migrations')->where('migration', '2026_11_30_000000_add_payu_payment_support')->exists();
if (!$payuRan && Schema::hasTable('payments')) {
    foreach (['payu_environment', 'payu_pos_id'] as $column) {
        if (Schema::hasColumn('payments', $column)) {
            echo 'STOP: pending PayU migration already has column '.$column.PHP_EOL;
            $blocked = true;
        }
    }
    if (Schema::hasIndex('payments', 'payments_payu_transaction_unique')) {
        $blocked = true;
    }
}
if ($blocked) {
    fwrite(STDERR, "STOP: pending migration has existing tables; inspect partial schema before retry.\n");
    exit(1);
}
PHP
```

Jeśli migracja jest Pending, ale jej tabele istnieją: **przerwij**. MariaDB może utrwalić DDL mimo niepowodzenia migracji. Sprawdź prywatnie `SHOW CREATE TABLE`, liczby rekordów i dziennik migracji z administratorem bazy. Nie usuwaj tabel, nie dodawaj ręcznie wpisu do `migrations`, nie pomijaj tworzenia tabel przez `hasTable`. Odtworzenie częściowego schematu wymaga planu dopasowanego do rzeczywistego stanu i kopii bazy; nie ma tu bezpiecznej uniwersalnej komendy naprawczej.

Dla zgłoszonego błędu składni w `2026_11_23_020000` niepoprawne polecenie było pierwszym i pojedynczym ALTER TABLE. Sam błąd parsowania nie usuwa starych ograniczeń. Potwierdź jednak rzeczywisty stan: migracja ma być Pending, a w definicji tabeli powinny nadal istnieć `memberships_expires_on_check_0` oraz `memberships_activated_at_check_0`. W panelu bazy wykonaj wyłącznie odczyt:

```sql
SHOW CREATE TABLE memberships;
SHOW CREATE TABLE orders;
SHOW CREATE TABLE payments;
```

Jeśli ograniczeń brakuje lub wystąpiły późniejsze błędy po częściowym DDL, przerwij i dopasuj naprawę do schematu. Nie wykonuj rollbacku na hostingu i nie usuwaj istniejących tabel. Jeśli kontrola stanu nie wykazała częściowego DDL, po przesłaniu poprawionych plików uruchom w katalogu aplikacji:

```bash
php artisan migrate --force
php artisan migrate:status
```

Laravel wznowi od migracji Pending; migracje Ran pozostawi bez ponownego wykonania. Nie dopisuj ręcznie wpisów w tabeli `migrations`. Zmiany nie wymagają zmiany połączenia `mysql`, silnika, konfiguracji serwera ani wersji zależności.

Po zakończeniu bez błędów oraz potwierdzeniu kompletności schematu:
```bash
php artisan up
```

Wznów wcześniej zatrzymane zadania i workery. Jeśli migracje pozostają niekompletne, najpierw ustal plan przywrócenia usługi; nie traktuj `artisan up` jako naprawy schematu. Nie używaj `migrate:fresh`, `migrate:reset` ani rollbacku produkcyjnych tabel do ponowienia tej poprawki.
