# PayU — konfiguracja i odbiór

Decyzja właścicielki z 2026-11-30 zastępuje Przelewy24 przez PayU dla nowych zakupów. Wymagania: PAY-*, ORD-*, ACT-01, NFR-002/003/004/007/008. Historyczne P24 zachowuje własne rekordy/operatora; stare oczekujące transakcje nie są automatycznie przepinane na PayU. Sekcje TASK-029/030/034 sprzed tej decyzji dokumentują poprzedni protokół, nie aktywną konfigurację.

## Konfiguracja sandbox

Utwórz własny sklep/POS w sandbox PayU. W panelu POS ustal OAuth client_id/client_secret, pos_id i drugi klucz do podpisów. Ustaw automatyczny odbiór płatności; WAITING_FOR_CONFIRMATION nie wydaje karnetu, a aplikacja nie wykonuje automatycznego capture. Sekrety zapisuje operator poza Gitem/rozmową, oddzielnie dla staging i produkcji.

```dotenv
PAYU_ENABLED=true
PAYU_ENVIRONMENT=sandbox
PAYU_LIVE_ENABLED=false
PAYU_POS_ID=<ID_POS>
PAYU_CLIENT_ID=<ID_KLIENTA_OAUTH>
PAYU_CLIENT_SECRET=<SEKRET_OAUTH>
PAYU_SECOND_KEY=<DRUGI_KLUCZ_POS>
PAYU_RETURN_URL=https://staging.example.test/platnosc/powrot
PAYU_NOTIFY_URL=https://staging.example.test/payments/payu/notification
```

Adresy zastąp publicznym HTTPS swojego stagingu. Callback POST musi docierać bez logowania, captcha i przekierowań. Jest oddzielony od sesyjnych tras, a pozostałe mutacje zachowują CSRF. Powrót prowadzi do chronionego wyniku zakupu i nie potwierdza płatności.

Staging wymaga osobnej bazy/storage/APP_KEY, fikcyjnych osób i przechwytującego SMTP. `MAIL_MAILER=array` nie wystarcza do wyłączenia dedykowanego transportu PDF — na stagingu skonfiguruj przechwytujący serwer SMTP zgodnie z instrukcją hostingu. Przebuduj config cache po zmianie sekretów i przeładuj długie procesy; nie drukuj konfiguracji/kluczy do publicznych logów. `php artisan deployment:check --target=staging --online-payments` weryfikuje ustawienia, nie kontakt z PayU ani rzeczywistą dostawę.

## Kontrakt integracji

[Dokumentacja tworzenia i odczytu zamówień PayU](https://developers.payu.com/europe/docs/payment-flows/auth-and-order/) opisuje OAuth client_credentials, kwoty w groszach, extOrderId i odpowiedź przekierowującą. Aplikacja zapisuje unikalny identyfikator próby przed POST, nie ponawia automatycznie tworzenia po timeoucie i nie podąża serwerowo za HTTP 302. OAuth wykonywany jest poza transakcją DB, a jego token nie jest zapisywany w bazie/logach.

[Powiadomienia PayU](https://developers.payu.com/europe/docs/payment-flows/lifecycle/) podpisują surowe bajty JSON wraz z drugim kluczem POS, według MD5 wskazanego w protokole. Sprawdzamy podpis stałoczasowo oraz kwotę, walutę, POS, extOrderId i orderId. Następnie aplikacja odczytuje zamówienie przez uwierzytelnione API. Dopiero zgodny COMPLETED zapisuje atomowo potwierdzenie, paid, jeden karnet i zlecenie PDF. Duplikaty i równoczesne callbacki/uzgodnienia nie tworzą kolejnych karnetów. PENDING i WAITING_FOR_CONFIRMATION pozostają nieopłacone; CANCELED kończy próbę bez wydania karnetu. Późniejsze powiadomienie nie cofa potwierdzonego zakupu. Nie dodajemy funkcji zwrotów lub ręcznego anulowania.

Nowy karnet ma pending_activation i PDF bez fikcyjnych dat. Przedłużenie działa według dotychczas zatwierdzonych reguł. Kupujący i posiadacz pozostają osobni; PDF trafia na e-mail posiadacza według snapshotu zamówienia. Błąd SMTP nie cofa opłaty.

## Niepewny wynik i odzyskiwanie

```bash
php artisan sales:diagnose --limit=25
php artisan payments:reconcile-payu --payment=WEWNETRZNE_ID --limit=1
```

Pierwsza komenda tylko czyta bazę i konfigurację. Druga świadomie wywołuje API PayU; operator uruchamia ją na właściwym środowisku, używając wewnętrznego ID płatności. Nie tworzy nowego zdalnego zamówienia i nie obciąża ponownie.

Gdy orderId jest znane, uzgodnienie pobiera stan przez API i stosuje te same blokady oraz walidacje co callback. Gdy odpowiedź tworzenia została utracona, orderId może nie być zapisane: podpisany callback nadal identyfikuje próbę przez trwałe extOrderId i pozwala odzyskać wynik. Przy braku odpowiedzi i callbacku uzgodnienie pozostawia wynik nieznany — sprawdź próbę w panelu PayU/wsparciu po extOrderId; nie wysyłaj ponownie POST, nie ustawiaj ręcznie paid i nie przypisuj cudzej transakcji. Taki przypadek pozostaje do wyjaśnienia z operatorem.

Zmiana POS/środowiska przy istniejącej próbie blokuje jej użycie w innej przestrzeni operatora. Stare P24 można uzgadniać wyłącznie starym mechanizmem i jego osobną konfiguracją; nowy checkout nie przekierowuje historycznego zakupu do innego operatora. Nie zmieniaj historycznych kwot, metod lub snapshotów w celu obejścia tej granicy.

## Odbiór na stagingu

1. Po migracji i konfiguracji wykonaj zakup gościa oraz zakup dla innej osoby. Potwierdź operatora PayU w formularzu i odróżnij kupującego od posiadacza; zapisz wewnętrzne identyfikatory bez danych osób/sekretów.
2. Opłać przez oficjalne narzędzia sandbox. Sam powrót przed callbackiem nie może wydać karnetu. Po poprawnym callbacku sprawdź jeden paid/confirmed, jeden pending_activation, jeden PDF do właściwego testowego adresu i brak dat aktywacji.
3. Powtórz callback i uruchom uzgodnienie tej samej próby. Liczba karnetów i wysyłek nie rośnie. Zmieniony podpis/kwota/POS/orderId nie może oznaczyć opłaty.
4. Sprawdź anulowanie, pending i WAITING_FOR_CONFIRMATION, timeout tworzenia, opóźnione powiadomienie oraz brak odpowiedzi API. Stan niepewny nie może pozwalać na ślepe ponowienie płatności.
5. Sprawdź pierwszą wizytę, osobną akcję wejścia, przedłużenie, prywatne PDF oraz awarię i retry SMTP. Opłacony zakup nie może zostać wydany po raz drugi.
6. Potwierdź alerty, worker/scheduler, rozdział danych środowisk i aktualne informacje prawne o operatorze. Nie edytuj opublikowanych historycznych regulaminów — wymagane aktualizacje treści publikuj jako nową zatwierdzoną wersję.

Rejestr: data UTC, wersja kodu/CI, środowisko, osoba wykonująca, ID prób i wyniki powyższych scenariuszy. Rzeczywisty odbiór PayU/SMTP jest **PENDING**; testy z atrapami go nie zastępują.

Produkcja wymaga osobnych kluczy, `APP_ENV=production`, `PAYU_ENVIRONMENT=production` i jawnego `PAYU_LIVE_ENABLED=true`. Włączenie live, migracje produkcyjne i rzeczywiste płatności wymagają odrębnego zatwierdzenia. Niniejsza implementacja nie wykonuje tych operacji.

## Stan lokalnej implementacji

Migrację zastosowano wyłącznie lokalnie po testach MySQL i kontroli środowiska. Sumy kontrolne istniejących rekordów przed/po były zgodne; operatorzy dawnych płatności nie zostali przepisani. Testy automatyczne i Chrome z atrapami przeszły; szczegóły w [raporcie regresji](../development/testing-strategy.md). Konfiguracja sandbox/live pozostaje do uzupełnienia poza Gitem.

## Lokalne testy przez tunel HTTPS

Domena nie jest potrzebna: jako adres sklepu sandbox podaj aktualny publiczny adres HTTPS tunelu prowadzącego do aplikacji. APP_URL, PAYU_RETURN_URL i PAYU_NOTIFY_URL muszą używać tego samego bieżącego hosta. Testuj w przeglądarce przez ten host, żeby sesja gościa wróciła na tę samą domenę. Po zmianie adresu tunelu zaktualizuj wszystkie trzy wartości i konfigurację sklepu.

Dla lokalnego tunelu ustaw APP_DEBUG=false, SESSION_SECURE_COOKIE=true, SESSION_DOMAIN=null, INERTIA_SSR_ENABLED=false oraz APP_USE_BUILT_ASSETS=true. Ostatnia opcja wybiera istniejący public/build, nawet jeśli równocześnie działa lokalny Vite. Po zmianie kodu frontendowego wykonaj nowy build. Nie usuwa to public/hot i nie zatrzymuje Vite.

TRUSTED_PROXIES to lista konkretnych adresów proxy widzianych przez PHP, rozdzielona przecinkami: dla natywnego serwera zwykle loopback, dla Compose także faktyczna brama sieci Dockera (ustal ją przez docker network inspect; nie kopiuj IP z innego środowiska). Domyślnie żadne proxy nie jest zaufane. Akceptowane są przekazane scheme/port/IP wyłącznie od zaufanego adresu; X-Forwarded-Host i prefix nie są zaufane. Nie używaj '*'. Po zmianie .env wykonaj php artisan config:clear we właściwym kontenerze PHP.

Po zakończeniu testów i powrocie do lokalnego HTTP przywróć APP_URL=http://localhost:8000, SESSION_SECURE_COOKIE=false, APP_USE_BUILT_ASSETS=false i usuń niepotrzebne zaufane proxy. Przed kolejnym testem sandbox ustaw ponownie dostępne z internetu HTTPS return/notify; localhost nie odbierze callbacku z PayU.
