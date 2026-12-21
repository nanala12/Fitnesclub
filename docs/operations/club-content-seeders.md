# Seedery treści klubu i cennika

Zakres: CMS-001–007, PLN-001–005. Zestaw zawiera publiczne treści activefit.pl pobrane 30 listopada 2026 r. oraz zachowane w aplikacji stany publikacji aktualności i wersji regulaminu. Nie zawiera kont klientów, haseł, zamówień ani płatności.

Dane JSON i oryginalne zdjęcia znajdują się w `database/seeders/data/activefit/`. Zestaw jest samodzielny: na nowej bazie nie wymaga prywatnej kopii SQL, starego katalogu importu ani pobierania plików z Internetu. Galeria zawiera tylko pierwsze 40 zdjęć w kolejności pakietu źródłowego; komplet danych zajmuje około 32 MB. Zdjęcia używane przez pozostałe treści są zachowane niezależnie od limitu galerii.

## Uruchomienie

Seedery działają również na produkcji, po wykonaniu migracji. Standardowe `php artisan db:seed` uruchamia pełny zestaw przez `DatabaseSeeder`. Laravel wymaga potwierdzenia na produkcji; przy świadomym uruchomieniu z terminala użyj `--force`. Nie trzeba zmieniać `APP_ENV`. Wymagają aktywnego, zweryfikowanego administratora do audytu. Najpierw wybierają administratora utworzonego przez `AdminUserSeeder`, następnie konto wskazane przez `BOOTSTRAP_ADMIN_EMAIL`; przy braku tych wskazań dopuszczają jedyne aktywne, zweryfikowane konto administratora. Nie tworzą nowych użytkowników ani haseł.

Wszystkie treści i cennik na hostingu PHP, z katalogu aplikacji po wgraniu aktualnego kodu:

```bash
php artisan db:seed --force
```

Można też jawnie wskazać zestaw:

```bash
php artisan db:seed --class=ClubContentSeeder --force
```

Lokalnie z Docker Compose:

```bash
docker compose run --rm --no-deps app php artisan db:seed
```

Osobne zakresy:

```bash
docker compose exec app php artisan db:seed --class=ClubWebsiteSeeder
docker compose exec app php artisan db:seed --class=ClubNewsSeeder
docker compose exec app php artisan db:seed --class=ClubRegulationSeeder
docker compose exec app php artisan db:seed --class=ClubGallerySeeder
docker compose exec app php artisan db:seed --class=ClubPriceListSeeder
```

`ClubWebsiteSeeder` obejmuje oferty, karuzelę, kontakt, aktualności i regulaminy; `ClubContentSeeder` dodatkowo cennik i galerię. Domyślny `DatabaseSeeder` uruchamia `ClubContentSeeder`. Nie tworzy administratora ani kont demonstracyjnych; początkowego administratora nadal tworzy wyłącznie jawny `AdminUserSeeder`. Nie uruchamiać `migrate:fresh` na istniejącej bazie w celu dodania tych treści.

## Dane

- Strona: 10 kafelków oferty, 5 slajdów, kontakt i 7 dni godzin otwarcia. Niedziela pozostaje bez znanych godzin.
- Aktualności: 53 wpisy ze starej strony, w tym 9 wcześniej opublikowanych w aplikacji z zachowanymi datami; pozostałe pozostają szkicami. Nie publikujemy wszystkich archiwalnych komunikatów jako nowych. Dodatkowy testowy wpis z aplikacji nie jest częścią danych źródłowych.
- Regulaminy: 6 zachowanych wersji — 5 wcześniejszych publikacji i nowszy szkic. Bieżąca publiczna wersja na świeżej bazie to wersja 5. Zestaw odtwarza stan treści; nie jest nową oceną prawną ich treści i nie publikuje nowszego projektu.
- Galeria: pierwsze 40 zdjęć ze strony klubu oraz 3 albumy, do których należą, w kolejności pakietu źródłowego. Pozostałe zdjęcia i puste albumy nie są częścią seederów.
- Media: 70 przypisań zdjęć w treściach strony oraz 40 w galerii; pliki trafiają do magazynu CMS przez istniejące Actions z walidacją, kontrolą własności i audytem.
- Cennik: 6 kategorii źródłowych, 9 karnetów online i 18 usług informacyjnych. Kategorie utworzone wcześniej przez migracje pozostają zachowane. Ceny trafiają do bazy jako całkowite grosze.
- Nowe 4 wejścia mają 1 miesiąc ważności, a 8 wejść — 2 miesiące od aktywacji; pozostałe limity zachowują poprzednie zasady. Dane historycznych zakupów nie są modyfikowane.

## Ponowienia i istniejące dane

Importer dopasowuje oferty i slajdy po tytule, kategorie po nazwie, karnety i usługi po kategorii i nazwie, a aktualności po stałym identyfikatorze źródła. Nie aktualizuje dopasowanych rekordów: zachowuje poprawione opisy, ceny i widoczność. Zmiana nazwy lub tytułu może sprawić, że źródłowa pozycja zostanie dodana ponownie; seedery nie są narzędziem synchronizacji edytowanego katalogu.

Galeria porównuje zawartość plików w danym albumie, zachowując liczbę wystąpień zdjęcia w źródle. Powtórzenie nie dodaje drugiego zestawu zdjęć i nie zmienia ich widoczności ani kolejności. Usunięcie zdjęcia lub zmiana nazwy albumu może spowodować ponowne dodanie pozycji źródłowej przy kolejnym seedowaniu.

Istniejące dane kontaktowe lub godziny powodują pominięcie kontaktu w całości. Istniejąca dowolna wersja regulaminu przed uruchomieniem seederu regulaminów powoduje pominięcie całego zestawu wersji. Publikacje aktualności przywracamy tylko podczas tworzenia brakującego wpisu; późniejsze ukrycie przez administratora jest zachowane. Blokada plikowa zapobiega równoległym uruchomieniom dla tej samej lokalnej bazy; nie obejmuje różnych serwerów.

Seedery nie tworzą zamówień, płatności, karnetów klientów ani dokumentów PDF. Nie wysyłają e-maili i nie wywołują dostawcy płatności. Nie czyszczą bazy przed dodaniem danych.

## Testy

`tests/Feature/Database/ClubContentSeederTest.php` obejmuje zawartość pakietów, własność i pliki mediów, powtórzenie pełnego zestawu wraz z galerią, zachowanie ręcznych zmian i snapshotów, ochronę istniejących kontaktów i regulaminów, wybór administratora, standardowe i jawne uruchomienie w trybie produkcyjnym oraz odmowę pracy przy równoległym seedowaniu lub bez uprawnionego administratora. Testy używają odizolowanej bazy i testowego magazynu; żądania sieciowe oraz wysyłka są blokowane.

## Publikacja całej kroniki — zatwierdzona 2026-12-21

Właścicielka zatwierdziła publikację wszystkich 53 wpisów ze starej witryny i ukrycie demonstracyjnego wpisu „test”. Po wdrożeniu aktualnego kodu oraz `config/club-chronicle.php` wykonaj:

```bash
php artisan config:cache
php artisan db:seed --class=ClubChroniclePublicationSeeder --force
```

To oddzielny, świadomie uruchamiany seeder publikacyjny; zwykłe seedery nadal nie nadpisują redakcyjnych decyzji o widoczności. Importuje brakujące wpisy, a następnie publikuje cały zidentyfikowany zestaw z audytem administratora. Zachowuje istniejące daty publikacji; przy braku daty zapisuje rzeczywisty moment publikacji, a nie wymyśloną datę wydarzenia. Kolejność wyznaczają źródłowe slugi. Ukrywa wyłącznie zatwierdzony wpis demonstracyjny o slugu `test-01m7q0dwyfgrbw1fyeez6wn0e5` i tytule `test`. Nie usuwa treści, zdjęć ani innych własnych wpisów. Zmiany widoczności są atomowe; powtórzenie przy niezmienionym stanie nie dodaje audytu ani rewizji. Pusta treść lub przyszła data archiwum przerywa całą publikację. Nie wysyła e-maili i nie zmienia kont ani danych sprzedaży.
