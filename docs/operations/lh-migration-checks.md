# Poprawka CHECK przy tworzeniu tabel — LH.pl

Zakres: PLN, ORD, PAY, BR-006 i NFR-008. Zmiana historycznych migracji naprawia tworzenie nowych tabel; nie aktualizuje tabel z migracji już oznaczonych jako wykonane. Bez zmian cen, snapshotów, relacji i reguł aktywacji.

Sprawdzono lokalną MariaDB 10.11.14 przez połączenie Laravel `mysql`, na osobnej instancji z bazą `activefit_testing`. Nie jest to weryfikacja wersji serwera LH.pl. Test obejmuje migracje do `2026_11_23_010000`, ograniczenia kwot i walut, wartości domyślne oraz cofnięcie i ponowne zastosowanie migracji kategorii. SQLite: test przygotowany, wykonanie zablokowane brakiem sterownika PDO SQLite.

Pełny przebieg migracji na tej MariaDB zatrzymuje się dalej na istniejącym `DROP CHECK` w `2026_11_23_020000_allow_non_expiring_entry_activation.php`. Podobna składnia występuje w `2026_11_30_000000_add_payu_payment_support.php`. Ta poprawka nie rozwiązuje tego odrębnego problemu. Nie uruchamiać teraz pełnego zestawu migracji na produkcji.

## Procedura na hostingu

Nie wykonano wdrożenia ani połączenia z bazą LH.pl. Użyj katalogu aplikacji zawierającego `artisan` oraz właściwego PHP CLI (zgodnego z composer.lock, co najmniej 8.4). Poniższe polecenia zakładają, że jest to `php`. Prześlij trzy poprawione pliki migracji przez dotychczasowy mechanizm wdrożenia. Nie zmieniaj .env, zależności ani serwera.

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
if ($blocked) {
    fwrite(STDERR, "STOP: pending migration has existing tables; inspect partial schema before retry.\n");
    exit(1);
}
PHP
```

Jeśli migracja jest Pending, ale jej tabele istnieją: **przerwij**. MariaDB może utrwalić DDL mimo niepowodzenia migracji. Sprawdź prywatnie `SHOW CREATE TABLE`, liczby rekordów i dziennik migracji z administratorem bazy. Nie usuwaj tabel, nie dodawaj ręcznie wpisu do `migrations`, nie pomijaj tworzenia tabel przez `hasTable`. Odtworzenie częściowego schematu wymaga planu dopasowanego do rzeczywistego stanu i kopii bazy; nie ma tu bezpiecznej uniwersalnej komendy naprawczej.

Jeśli pierwsza migracja jest Pending, żadna z jej ośmiu tabel nie istnieje i wszystkie wcześniejsze migracje mają status Ran, można zastosować **wyłącznie tę migrację**:

```bash
php artisan migrate --path=database/migrations/2026_11_20_000000_create_membership_sales_tables.php --pretend
php artisan migrate --path=database/migrations/2026_11_20_000000_create_membership_sales_tables.php --force
php artisan migrate:status
```

Nie wykonuj tych poleceń, gdy kontrola wykryła częściowe tabele. Gdy migracja ma już status Ran, jej edycja nie powoduje ponownego wykonania; nie cofaj jej na produkcji.

Pozostałe migracje cennika należy wykonywać w normalnej kolejności wraz z ich zależnościami, dopiero po osobnym rozwiązaniu problemu `DROP CHECK` i udanym pełnym teście na zgodnej wersji MariaDB. Samo `--pretend` nie sprawdza poprawności SQL na serwerze. Nie zalecamy obecnie `php artisan migrate --force` dla całego zestawu.

Po zakończeniu bez błędów oraz potwierdzeniu kompletności schematu:
```bash
php artisan up
```

Wznów wcześniej zatrzymane zadania i workery. Jeśli migracje pozostają niekompletne, najpierw ustal plan przywrócenia usługi; nie traktuj `artisan up` jako naprawy schematu. Nie używaj `migrate:fresh`, `migrate:reset` ani rollbacku produkcyjnych tabel do ponowienia tej poprawki.
