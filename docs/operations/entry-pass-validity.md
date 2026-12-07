# Zasady karnetów wejściowych — 2026-12-01

Zatwierdzona zmiana: 4 wejścia = 1 miesiąc, 8 wejść = 2 miesiące. Pozostałe limity wejść zachowują poprzednią ważność. Dotyczy nowych warunków katalogowych i nowych zakupów (PLN, MEM, ORD, ACT-01).

- Okres rozpoczyna pracownik/administrator przy pierwszej wizycie, nie sama płatność. Aktywacja nie odlicza wejścia i jest idempotentna.
- Koniec okresu jest włącznie; stosujemy istniejący MembershipPeriod i Europe/Warsaw. Po terminie nie wolno wykorzystać pozostałego salda.
- Każdy kolejny zakup to osobny karnet pending_activation z własnymi datami i limitem. Nie przenosimy wejść i nie tworzymy nowych powiązań przedłużenia dla karnetów wejściowych.
- Zasady przedłużania karnetów czasowych bez limitu wejść pozostają bez zmian.

## Wdrożenie katalogu

Migracja `2026_12_01_000000_set_four_and_eight_entry_plan_validity` aktualizuje tylko istniejące plany katalogowe o 4/8 wejściach. Zwiększa revision, zapisuje audyt systemowy i usuwa wyłącznie dokładny automatyczny opis z poprzedniego importu, który mówił o bezterminowości. Inne własne opisy administrator powinien przejrzeć. Zmiana revision wymaga ponownego potwierdzenia aktualnej oferty w otwartych formularzach.

Migracja nie zmienia zamówień, płatności, zakupionych snapshotów, dat aktywacji ani sald. Nie cofa automatycznie zapisanych warunków katalogu w down(); cofanie polityki i kodu po sprzedaży nowych pakietów wymaga osobnego przeglądu zgodności.

W lokalnym środowisku zastosowano migrację: plan 8 wejść otrzymał 2 miesiące, plan 4 wejść — 1 miesiąc. Sumy kontrolne snapshotów zamówień oraz snapshotów/dat/sald karnetów były identyczne przed i po aktualizacji. Nie uruchamiano migracji produkcyjnych.

## Zachowanie starszych zakupów

Stare karnety i zamówienia z duration_months=null zachowują bezterminowe warunki, także przy późniejszej aktywacji lub weryfikacji płatności. Nie wyliczamy terminów z aktualnego katalogu ani samej liczby historycznie zakupionych wejść.

Nowa sprzedaż w recepcji odrzuca wiązanie karnetu wejściowego jako przedłużenia. RenewPaidMembership odrzuca również nowe wiązanie niepowiązanego zakupu i przedłużanie pakietu z terminem. Pozostawiono tylko dokończenie już powiązanych, historycznych zakupów bezterminowych i idempotentne odczytanie już zrealizowanych przedłużeń. Chroni to dawne potwierdzenia płatności, audyt i prawa wynikające z zakupionych warunków; nie udostępnia nowej sprzedaży z sumowaniem wejść.

## Weryfikacja

Testy nowych zasad obejmują 4/8 wejść, opłatę bez uruchomienia okresu, aktywację przy zmianie dnia UTC/Warszawa i końcu miesiąca, ostatni dzień ważności włącznie, odmowę po terminie, osobne kolejne zakupy bez transferu, odrzucanie wiązania przedłużenia, snapshot zakupu online, PDF przed aktywacją i zachowanie historycznych warunków. Test aktualizacji katalogu potwierdza niezmienioną historię.

MySQL: 18 testów / 143 asercje potwierdziły nowe okresy oraz konkurencyjne odliczenie ostatniego wejścia (pakiety terminowe i dawne bezterminowe), powtórzenie UUID i dokończenie historycznych powiązanych rolloverów. Pełny scenariusz Chrome używa teraz pakietu 8 wejść z ważnością 2 miesięcy; transport płatności i maili pozostaje testowy. Lokalnie zweryfikowano wyłącznie GET podsumowań 4/8 wejść, bez wysyłania formularzy i płatności.

Pełna regresja PHP: 1455 testów zaliczonych, 46 pominiętych, 10064 asercje. Kontrole Pint, formatowania frontendu, TypeScript i build zakończone poprawnie. PHPStan zgłasza cztery błędy typów argumentów w istniejącym `app/Actions/Imports/ImportLegacyContent.php` (linie 56, 79, 88, 114); kontrola ta nie jest zaliczona.
