# ActiveFit — wdrożenie na hostingu PHP

Status 2026-11-26: wybrano hosting PHP z panelem; wskazany dostawca to The Camels, natomiast pakiet, aktualny panel po migracji usług i dostęp do stagingu nie są jeszcze znane. Poniższe kroki są instrukcją dla operatora, nie dowodem wdrożenia. TASK-034/039 nadal wymagają odbioru sandbox PayU, przechwytującego SMTP i zdalnego CI. Powiązania: TASK-040, NFR-002/003/007/009, ACT-01.

## 1. Możliwości pakietu i odpowiedzialność

Przed wgraniem ustal w panelu lub u dostawcy:

| Element | Wymagane ustalenie |
| --- | --- |
| PHP | Web i CLI zgodne z `composer.lock` (obecnie co najmniej 8.4.1); rozszerzenia sprawdza `composer check-platform-reqs --no-dev`. Worker CLI wymaga działającego `pcntl` do egzekwowania timeoutu. |
| MySQL | MySQL 8.4 zgodny z testowanym środowiskiem, oddzielne bazy/użytkownicy staging i production, sesja UTC; potwierdź ograniczenia uprawnień migracji i backupu. |
| Katalog domeny | Możliwość ustawienia document root na `public/`. Pozostałe katalogi poza webroot. Hosting bez takiej możliwości wymaga osobnego, przejrzanego układu; nie przenoś całego projektu do publicznego katalogu. |
| CLI i cron | SSH/terminal panelu lub zadania CLI oraz cron co minutę; ustal pełną ścieżkę PHP 8.4 i obecność `flock`. |
| Worker | Stały proces zarządzany przez hosting albo wariant cron z blokadą poniżej. Limity czasu/CPU hostingu muszą pozwalać dokończyć zadanie. |
| SMTP | Osobny przechwytujący serwer na stagingu; dostawca poczty transakcyjnej na produkcji, porty i TLS, limit załączników, SPF/DKIM/DMARC. |
| Sieć i TLS | HTTPS, dostęp do PayU i SMTP, publiczny callback POST bez Basic Auth/captcha; zaufane proxy tylko według rzeczywistej topologii dostawcy. |
| Pliki | Trwały prywatny storage, limity przestrzeni/inode/uploadów, backup i eksport poza konto hostingu. |
| Odtwarzanie | Zasady dostawcy, dostęp do niezależnej bazy i plików na próbę odtworzenia; ustal osobę odpowiedzialną i zastępstwo. |

Nie używaj lokalnego `compose.yaml`, `composer run dev`, `artisan serve` ani Vite dev server jako konfiguracji hostingu. SSR jest opcjonalnym osobnym procesem Node; jeśli pakiet go nie wspiera, ustaw `INERTIA_SSR_ENABLED=false` i sprawdź publiczne strony w standardowym trybie Inertia. Domyślne zachowanie aplikacji pozostaje bez zmian; przy włączonym SSR trzeba zbudować bundle SSR i nadzorować proces oraz osobno go przetestować.

## 2. Oddzielne środowiska i sekrety

Staging: osobna subdomena HTTPS, baza, użytkownik DB, APP_KEY, storage, cookies i przechwytujący SMTP; wyłącznie fikcyjne osoby i sandbox PayU. Nie kopiuj tam danych klientów. Ochrona stagingu przed indeksowaniem i dostępem osób postronnych nie może odcinać callbacku PayU. Produkcja ma własny zestaw sekretów i dane live; nie testuj na niej sandboxem.

Sekrety wpisuje operator w panelu/chronionym `.env`, poza Gitem i katalogiem `public`. Uprawnienia ogranicz do konta aplikacji/operatora. Nie przesyłaj kluczy w rozmowie. Nie uruchamiaj `key:generate` przy kolejnych wdrożeniach: stary klucz jest potrzebny również do odtworzenia danych szyfrowanych. Zachowaj go w osobnym, szyfrowanym depozycie.

Przykład profilu staging — zastąp wartości symboliczne; pozostałe nazwy ustawień są w `.env.example`:

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.example.test
APP_KEY=<OSOBNY_KLUCZ_STAGING>
DB_CONNECTION=mysql
DB_HOST=<HOST_BAZY_STAGING>
DB_DATABASE=<BAZA_STAGING>
DB_USERNAME=<UZYTKOWNIK_STAGING>
DB_PASSWORD=<SEKRET_Z_PANELU>
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_DOMAIN=null
SESSION_COOKIE=activefit_staging_session
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=90
FILESYSTEM_DISK=local
INERTIA_SSR_ENABLED=false
MAIL_MAILER=smtp
MAIL_SCHEME=<SCHEMAT_WYMAGANY_PRZEZ_DOSTAWCE>
MAIL_HOST=<HOST_PRZECHWYTUJACEGO_SMTP>
MAIL_PORT=<PORT_SMTP>
MAIL_USERNAME=<UZYTKOWNIK_SMTP>
MAIL_PASSWORD=<SEKRET_SMTP>
MAIL_FROM_ADDRESS=<ADRES_NADAWCY>
LOG_CHANNEL=daily
LOG_LEVEL=warning
PAYU_ENABLED=false
PAYU_ENVIRONMENT=sandbox
PAYU_LIVE_ENABLED=false
```

Uzupełnij PayU według [aktualnej instrukcji PayU](payu.md); dawny odbiór P24 nie zastępuje testów nowego operatora. Po konfiguracji sandbox ustaw `PAYU_ENABLED=true`; `PAYU_RETURN_URL` to HTTPS tej aplikacji z `/platnosc/powrot`, `PAYU_NOTIFY_URL` z `/payments/payu/notification`. Produkcja: `APP_ENV=production`, osobne kontakty/sekrety/cookie, `PAYU_ENVIRONMENT=production`; `PAYU_LIVE_ENABLED=true` i włączenie płatności dopiero po zatwierdzonym odbiorze. Nie kopiuj identyfikatorów transakcji ze stagingu.

Pocztę PDF obsługuje mailer `membership` korzystający z pól MAIL_HOST/PORT/USERNAME/PASSWORD/SCHEME; samo MAIL_URL nie konfiguruje go. TLS i rzeczywistą dostawę trzeba potwierdzić u dostawcy. Nie stosuj transportu `log`/fallbacku do logów dla wiadomości zawierających dane osób i załączniki.

## 3. Przygotowanie i instalacja wersji

1. Zapisz identyfikator wersji i wynik zielonego CI. Zbuduj frontend z lockfile: `npm ci`, `npm run build` (Node z `.nvmrc`) w CI/środowisku budowania, następnie wgraj `public/build`. Na hostingu nie jest potrzebny stale działający Node, gdy SSR jest wyłączony.
2. Przygotuj nowy katalog wersji poza webroot. Wgraj źródła i zainstaluj `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`; jeśli hosting nie ma Composera, przygotuj vendor w zgodnym środowisku i wgraj go jako część prywatnego artefaktu. Uruchom na docelowym CLI `composer check-platform-reqs --no-dev`. PHP web może mieć inny zestaw rozszerzeń — sprawdź go w panelu, bez publicznego phpinfo.
3. Podłącz chroniony `.env` oraz trwały, współdzielony między wersjami `storage/`. Utwórz brakujące katalogi framework/cache/data, framework/sessions, framework/views, logs, app/private/cms i app/membership-documents wewnątrz storage i zachowuj je między wersjami. Daj zapis aplikacji do storage i bootstrap/cache, bez `chmod 777`. Usuń z artefaktu `public/hot`, lokalne cache konfiguracji, testowe pliki/backupy i pliki narzędzi developerskich.
4. Pierwsze uruchomienie stagingu: po sprawdzeniu bazy uruchom `php artisan migrate --force`. Produkcyjne migracje wymagają odrębnej zgody i backupu. Nie uruchamiaj seedera demonstracyjnego ani `migrate:fresh` na hostingu. Początkowe konto tworzy wyłącznie jawny `AdminUserSeeder`; po jego użyciu usuń bootstrapowe sekrety, przebuduj config cache i przeładuj procesy.
5. `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`. Nie wgrywaj cache z innej maszyny/środowiska. `php artisan deployment:check --target=staging --online-payments` ma zwrócić 0 dla profilu z działającą konfiguracją online; bez flagi dopuszcza jawnie wyłączony checkout. To tylko kontrola konfiguracji. Raport nie potwierdza TLS, połączenia DB, dostawy poczty, procesów ani backupu.
6. Ustaw domenę na `public/`, HTTPS i procesy opisane poniżej. Dla aktualizacji skoordynuj przerwę/zapis danych i zatrzymanie workerów przed migawką. Dopiero po zatwierdzeniu migracji przełącz wersję; uruchom ponownie worker/SSR i przeładuj PHP/OPcache przez mechanizm hostingu. Jeśli używasz `queue:restart`, proces musi być nadzorowany i korzystać z tego samego trwałego cache.
7. Wykonaj smoke i odbiór opisany w sekcji 6. Odnotuj faktyczne wyniki. Wyłączenie maintenance dopiero po sprawdzeniu. Callback podczas przerwy może nie dotrzeć: po przywróceniu sprawdź uzgodnienie według procedury TASK-034, bez ręcznego ustawiania `paid`.

## 4. Worker i scheduler w panelu

Preferowany worker zarządzany przez hosting (ścieżki operator zastępuje właściwymi):

```bash
/usr/bin/php8.4 /home/ACCOUNT/activefit/current/artisan queue:work database --queue=default --sleep=1 --tries=3 --timeout=60 --memory=256 --max-time=3600
```

Włącz automatyczny restart i co najmniej 120 sekund na łagodne zatrzymanie. Job PDF ma własne `tries=1`, a retry prowadzi zapis wysyłki; nie zmieniaj tego globalnym ponawianiem. `retry_after=90` musi być większe niż timeout 60. Nie uruchamiaj lokalnego workera na bazie staging/live.

Gdy hosting nie zapewnia stałego workera, możliwy jest cron co minutę z blokadą wspólną między wersjami, po potwierdzeniu `flock`, `pcntl` i limitów procesów przez dostawcę:

```cron
* * * * * /usr/bin/flock -n /home/ACCOUNT/activefit/shared/storage/framework/queue-worker.lock /usr/bin/php8.4 /home/ACCOUNT/activefit/current/artisan queue:work database --queue=default --stop-when-empty --max-time=45 --sleep=1 --tries=3 --timeout=60 --memory=256 >> /home/ACCOUNT/activefit/shared/storage/logs/worker.log 2>&1
* * * * * cd /home/ACCOUNT/activefit/current && /usr/bin/php8.4 artisan schedule:run >> /home/ACCOUNT/activefit/shared/storage/logs/scheduler.log 2>&1
```

Wybierz jeden sposób workera. `--max-time` jest sprawdzany między zadaniami; pojedyncze zadanie może przekroczyć minutę. Blokada chroni następne wywołanie cron, a timeout zadania wymaga pcntl. Jeśli hosting przerywa proces wcześniej, ten wariant nie spełnia wymagań — trzeba zmienić pakiet lub zapewnić worker. Dopasuj rotację obu plików logów w panelu, bez usuwania historii domenowej. To konfiguracja do wprowadzenia przez operatora, nie zadania dodane automatycznie.

Scheduler już uruchamia `cms:retry-media-cleanup` i `documents:retry-deliveries` co minutę z ochroną nakładania. Utrzymuj trwały CACHE_STORE; `schedule:list` potwierdza definicje, nie działanie crona. W stagingu potwierdź wykonanie zadania i wiadomości, przerwij worker, sprawdź odzyskanie po jego ponownym uruchomieniu. `queue:failed` zawiera potencjalnie wrażliwe wyjątki — dostęp tylko operacyjny. Nie stosuj `queue:retry all`/`queue:flush` jako rutynowej naprawy; PDF naprawiaj według zapisów wysyłki i ich retry.

## 5. Backup i próba odtworzenia

Kopia musi obejmować spójną bazę (także audyt, jobs, wysyłki i wersje regulaminów), storage/app/private (zdjęcia CMS), storage/app/membership-documents (PDF) oraz inne faktycznie używane prywatne pliki. Kod i manifest wersji przechowuj oddzielnie. Klucz APP_KEY i pozostałe sekrety zabezpiecz osobno. Nie wystarczy kopia `public/`; CMS przechowuje obrazy poza webroot, a aplikacja udostępnia je kontrolowaną trasą.

Operator ustala harmonogram, dopuszczalną utratę danych (RPO), czas odtworzenia (RTO), retencję i szyfrowany magazyn poza kontem hostingu. Wartości pozostają do zatwierdzenia; nie wprowadzamy automatycznego kasowania danych/PDF. Sprawdź możliwość pobrania i odtworzenia backupu oferowanego przez panel, a nie tylko informację „backup wykonany”. Kopie i eksporty nie mogą znajdować się w webroot ani repozytorium.

Przykład eksportu MySQL, do wykonania przez uprawnionego operatora w prywatnym katalogu, z kontem/hasłem dostarczanym przez chroniony plik opcji klienta (nie w linii poleceń):

```bash
umask 077
mysqldump --defaults-extra-file=/private/mysql-backup.cnf --single-transaction --no-tablespaces --set-gtid-purged=OFF NAZWA_BAZY > database.sql
```

[MySQL opisuje ograniczenia `--single-transaction`](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html): wymaga tabel transakcyjnych; zmiany DDL w trakcie eksportu mogą zaburzyć kopię. W celu spójności DB z plikami wstrzymaj zapisy aplikacji, worker i scheduler na czas skoordynowanej migawki lub użyj zatwierdzonego mechanizmu backupu dostawcy. Nie odtwarzaj kopii na działającej bazie klubu.

Próba odtworzenia:

1. Utwórz osobne, niedostępne publicznie środowisko z osobną bazą/storage. Wyłącz wyjście do PayU i SMTP na poziomie sieci; pozostaw worker i scheduler zatrzymane. Kopia może zawierać oczekujące jobs i zaszyfrowane dane — samo MAIL_MAILER=array nie blokuje dedykowanego mailera PDF.
2. Zweryfikuj kompletność i sumy kontrolne, odtwórz DB i pliki prywatne, dopasuj wersję kodu i klucz szyfrowania. Nie uruchamiaj seedera ani automatycznego retry. Nie kieruj domeny/callbacku live na tę kopię.
3. Sprawdź liczbę wybranych rekordów, historyczne kwoty, snapshoty, statusy/daty i saldo wejść; odczyt CMS oraz autoryzowane pobranie PDF i odmowę dostępu gościowi. Nie wykonuj rzeczywistych wysyłek ani płatności.
4. Zapisz wersję backupu, daty UTC, czas odtworzenia, zakres, wyniki i osobę wykonującą; bez treści danych osób/sekretów. Po odbiorze usuń testową kopię zgodnie z zatwierdzonymi zasadami.

Lokalna próba mechaniki: `bash tests/Operations/backup-restore.sh` wymaga istniejącego obrazu mysql:8.4 i Dockera. Tworzy własny kontener bez sieci, bez wolumenów aplikacji; eksportuje/importuje fikcyjną tabelę oraz porównuje bajty fikcyjnych plików CMS/PDF. To test narzędzi i izolacji, **nie odbiór odtworzenia bazy ActiveFit na hostingu**.

## 6. Smoke i monitoring

| Sygnał / odbiór | Weryfikacja i reakcja |
| --- | --- |
| HTTPS i ekspozycja | Z zewnątrz `/up`, strona główna i assety; `.env`, `composer.json`, `/storage/app/membership-documents/…`, `/tests/…` niedostępne. Sprawdź certyfikat, przekierowanie HTTP i flagi cookie w przeglądarce. `/up` potwierdza start aplikacji, nie DB, worker lub dostawców. |
| Procesy | Panel crona/nadzorcy i świeże wyniki zadań. Alert, gdy worker/scheduler przestaje działać lub rośnie najstarszy job; progi ustala operator po pomiarze, nie są zatwierdzonym SLO. |
| Płatności | `sales:diagnose --limit=25` i runbook TASK-034: unknown/verification failures, opłacone zamówienie bez karnetu. Diagnostyka zwraca 0 także dla wykrytych problemów domenowych — monitor musi analizować JSON, nie sam exit code. Nie udostępniaj raportu publicznie. |
| PDF / SMTP | `documents:retry-deliveries`, historia wysyłek i ich needs-review; sprawdź adres testowego posiadacza, załącznik i awarię/ponowienie. Nie ponawiaj niepewnego wyniku SMTP bez przeglądu (możliwy duplikat wiadomości). |
| Logi | Alerty error/critical i bezpieczne kody błędów płatności/wysyłek; ograniczony dostęp do logów PHP/panelu/failed_jobs. Nie zbieraj payloadów żądań ani sekretów; nie włączaj debug na publicznym serwerze. Ustal retencję i odbiorcę alertów poza dokumentem. |
| Pojemność / backup | Wolne miejsce/inode, świeżość i kompletność kopii, wyniki prób restore; alert do wyznaczonej osoby. |
| Zakup do wizyty | Sandbox: inny kupujący i posiadacz, jeden zweryfikowany callback → jeden pending_activation i PDF bez fikcyjnych dat; pierwsza wizyta ustala daty, osobna akcja odlicza wejście. Replay callbacku nie wydaje drugiego karnetu. Testuj cash/card, własny profil, zawieszenie sesji i prywatne PDF. |

## 7. Wycofanie i przekazanie

Przed zmianą zachowaj poprzedni artefakt i manifest, spójną kopię oraz plan zgodności schematu. Jeśli nowy kod jest niezgodny ze schematem, pozostaw przerwę i przygotuj naprawę; nie wykonuj w ciemno `migrate:rollback`. Wycofanie zgodnego kodu: przełącz poprzedni artefakt, przebuduj jego cache dla właściwego środowiska, przeładuj PHP/worker/SSR i wykonaj smoke. Odtworzenie DB może utracić zakupy po backupie i wymaga osobnej zgody oraz uzgodnienia płatności z operatorem; nie jest rutynowym cofaniem wersji.

Do przekazania zapisz w prywatnym rejestrze operacyjnym: dostawcę/pakiet i domeny, wersje PHP/MySQL, ścieżki CLI, właściciela wdrożeń/alertów i zastępstwo, lokalizację sekretów, konfigurację procesów, harmonogram i dowód restore, ID artefaktu/CI, wyniki smoke PayU/SMTP oraz zgody prawne NFR-009. Instrukcje pracownika: opłata ≠ aktywacja, osobna akcja wejścia, wyszukiwanie po telefonie może zwrócić wiele osób. Instrukcje administratora: zawieszenie, przegląd audytu i bezpieczne ponowienie PDF. Zwrót/anulowanie pozostają poza zatwierdzonym zakresem.

## 8. Rejestr odbioru — do uzupełnienia na hostingu

| Element | Stan / dowód |
| --- | --- |
| Dostawca/pakiet, PHP web/CLI, cron, worker, storage | The Camels wskazany przez właścicielkę; PENDING — pakiet i aktualny panel oraz możliwości środowiska. |
| Wdrożenie stagingu i konfiguracja TLS/sekretów | NIEWYKONANE. |
| TASK-034 sandbox callback + testowy SMTP | NIEWYKONANE; procedura w strategii testowania. |
| TASK-039 zdalne CI | Brak potwierdzonego wyniku zdalnego. |
| Kopia i restore właściwej aplikacji na hostingu | NIEWYKONANE; lokalna próba syntetyczna nie zastępuje odbioru. |
| Monitoring/alerty i właściciel operacyjny | Do skonfigurowania i potwierdzenia u dostawcy. |
| Zgoda na produkcję / migracje / płatności live | NIEUDZIELONA w ramach tej instrukcji. |

Konwencje cache/webroot/worker: [dokumentacja wdrożenia Laravel](https://laravel.com/docs/13.x/deployment). Faktycznie zainstalowane API i lockfile repozytorium mają pierwszeństwo przy wykonywaniu komend.

## 9. The Camels — ustalenia dla wskazanego dostawcy

Sprawdzone 2026-11-26: [strona The Camels](https://thecamels.org/) informuje o przeniesieniu obsługi usług do LH.pl. Nie potwierdza to jeszcze konfiguracji konkretnego konta ActiveFit. Przed zastosowaniem komend trzeba ustalić nazwę pakietu i aktualny panel (LH.pl, cPanel lub inny wskazany przez dostawcę).

[Starsza baza wiedzy The Camels](https://panel.thecamels.org/knowledgebase/114/Przeczytaj-nasze-FAQ-zanim-zadasz-pytanie.html?language=english) opisuje hosting współdzielony bez SSH/Bash i Node, z możliwością zlecenia komend wsparciu. Nie przenosimy tych zasad automatycznie na usługę po migracji. [Instrukcja crona LH.pl](https://www.lh.pl/pomoc/doc/jak-dodawac-lub-edytowac-zadania-cron/) opisuje wybór interpretera PHP i pliku skryptu albo cURL oraz tryb zaawansowanego harmonogramu. Nie dowodzi to obsługi pełnych poleceń shell z argumentami, flock, pcntl czy stałego workera na danym pakiecie.

Do czasu potwierdzenia pozostają symboliczne ścieżki PHP/katalogów w sekcji 4. Nie wklejaj tam komend przeznaczonych dla innego panelu. Nie dodajemy publicznego URL uruchamiającego Artisan lub opróżniającego kolejkę jako obejścia braku CLI. Jeśli panel pozwala wyłącznie wskazać plik PHP, wariant uruchamiania schedulera/workera trzeba przygotować i przetestować po poznaniu ograniczeń pakietu.

Gotowa treść zapytania do wsparcia — do wysłania przez właścicielkę po wpisaniu nazwy pakietu (nie została wysłana automatycznie):

> Planuję wdrożyć Laravel 13 / Inertia / Vue na pakiecie [NAZWA]. Proszę potwierdzić PHP >=8.4.1 zarówno dla WWW, jak i crona/CLI oraz podać ścieżkę interpretera. Czy CLI ma pcntl i obsługuje timeouty zadań? Czy można uruchomić Artisan przez SSH/terminal lub przy Państwa pomocy? Jak wywołać schedule:run co minutę oraz queue:work z argumentami i blokadą nakładania procesów? Jakie są limity czasu procesu i czy dostępny jest nadzorowany worker? Proszę też o wersję MySQL/MariaDB, możliwość ustawienia webroot na public/ z prywatnym storage poza nim, warunki połączeń HTTPS do PayU oraz SMTP i możliwość odtworzenia backupu do osobnej bazy/katalogu.

Odpowiedź na temat MariaDB zamiast testowanego MySQL wymaga osobnej weryfikacji migracji, CHECK constraints, transakcji i współbieżności; nie zakładamy zgodności na podstawie samej nazwy panelu. Ustalenia dostawcy i realny smoke/restore są nadal bramką odbioru TASK-040.

## LH.pl — potwierdzony panel i cron przez Bash (2026-12-08)

Na koncie potwierdzono PHP CLI `/usr/local/php84-fpm/bin/php` (8.4.28), `/usr/bin/flock`, brak `pcntl` oraz filesystem konta z `noexec`. Panel pozwala wywoływać `/bin/bash` z plikiem `.sh`; alias `php` z interaktywnego SSH nie obowiązuje w cronie. Wszystkie 34 migracje mają status Ran. Samo `schedule:list` nie potwierdza uruchomienia crona; `crontab -l` nie udostępnia tu listy z panelu.

Repozytorium zawiera `cron-schedule.sh` w głównym katalogu aplikacji. Uruchamiany przez Bash działa również na `noexec`; nie potrzebuje `chmod +x`. Wyznacza katalog aplikacji ze swojego położenia. Uruchamia scheduler i potem jedno zadanie kolejki database/default. Osobne blokady chronią przed nakładaniem; zajęty worker nie blokuje kolejnego schedulera. Logi: `storage/logs/scheduler.log` i `storage/logs/worker.log` (wymagana rotacja). Wariant ma przepustowość najwyżej jednego joba na minutę; większy ruch wymaga nadzorowanego workera lub innego uzgodnionego sposobu przetwarzania.

Bez pcntl PHP nie egzekwuje timeoutów zadań Laravela. Skrypt wymaga `/usr/bin/timeout`, ogranicza pojedyncze wywołanie workera do 70 s z wymuszeniem zakończenia po dalszych 5 s i sprawdza `retry_after >= 90` przed rozpoczęciem. Jeśli hosting zabija procesy wcześniej, nadal trzeba uzgodnić limity. Przerwanie SMTP może mieć niepewny wynik; istniejący mechanizm dostaw PDF odzyskuje przerwane próby do przeglądu, nie należy ponawiać ich masowo. Skrypt nie zastępuje testu dostawy i odzyskania po awarii.

Przed aktywacją: potwierdź dostępność `command -v timeout` oraz limit procesów co najmniej 75 s. Napraw wyniki deployment:check: environment, debug_disabled, secure_session, smtp_configuration i private_membership_documents_storage. Katalog PDF według config/filesystems.php: `storage/app/membership-documents` — utworzyć, jeśli nie istnieje, zapewnić zapis użytkownikowi PHP, nie publikować przez storage:link. PayU jest wyłączone: nie włączać płatności produkcyjnych tylko po to, aby usunąć fail payu_environment. Sandbox wymaga osobnego środowiska; konfigurację produkcyjną operator ustala oddzielnie.

Po wgraniu pliku i przygotowaniu SMTP/PDF ustaw w panelu ActiveFit (nie edytuj zadania APB):

```text
Minuta: *
Godzina: *
Dzień miesiąca: *
Miesiąc: *
Dzień tygodnia: *
Polecenie: /bin/bash public_html/activefit.rubin-it.pl/cron-schedule.sh
```

Jeśli panel wymaga pełnej ścieżki:

```text
/bin/bash /home/platne/serwer539638/public_html/activefit.rubin-it.pl/cron-schedule.sh
```

Weryfikacja po kilku minutach: panel (ostatnie uruchomienie), znaczniki czasu logów i prywatna kontrola ich zawartości. Aktywacja przetwarza oczekujące jobs i może wysłać prawdziwe wiadomości. W tej sesji nie dodano zadania w panelu, nie uruchomiono schedulera/workera na hostingu i nie wysłano maili. Lokalne kontrole: `bash -n`, atrapy PHP (kolejność scheduler/worker, blokada zajętego workera bez blokowania schedulera, brak interpretera), bez wykonywania kodu aplikacji. Powiązania: PDF-003, NFR-007/008, CMS, zaproszenia STAFF/ADM.
