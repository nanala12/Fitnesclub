# Import treści z activefit.pl — 2026-11-30

Źródło: https://www.activefit.pl/. Cel: lokalna aplikacja ActiveFit, baza `activefit`. Import nie zmieniał starej strony ani historii zakupów. Zakres: WEB-001–004, WEB-007 i CMS-001–007.

## Przeniesione dane

- 10 podstron oferty jako kafelki z pełnymi opisami; 5 slajdów karuzeli. Importowane pozycje ustawiono przed wcześniejszymi treściami, zachowując wcześniejsze rekordy.
- 53 aktualności jako **nieopublikowane szkice bez wymyślonych dat** — zatwierdzone przez właścicielkę. Źródło nie udostępnia dat publikacji; obejmuje także dawne komunikaty epidemiczne. Publikacja wymaga przejrzenia wpisów w CMS.
- 9 karnetów online oraz 18 usług informacyjnych w 6 kategoriach odpowiadających tabelom źródłowego cennika. Ceny zapisano w całkowitych groszach. Miesięczne plany zachowują nazwę i jeden miesiąc; wejścia jednorazowe, 4 i 8 wejść nie mają ważności w miesiącach, zgodnie z decyzją właścicielki. Nie zmieniono warunków wcześniejszych zakupów.
- 9 oryginalnych albumów oraz dodatkowe albumy ze zdjęciami oferty i archiwalnych aktualności: razem 20 kategorii i 1005 zdjęć galerii. Album zdjęć archiwalnych aktualności pozostaje ukryty do przeglądu. Okładki/slajdy korzystają z osobnych mediów zgodnie z zasadą jednego właściciela pliku.
- Kontakt, adres i godziny poniedziałek–sobota. Jako główny numer skopiowano komórkowy numer klubu, gdyż CMS ma jedno pole telefonu. Źródło nie podaje godzin niedzielnych: pozostają nieznane. Nie dodawano fikcyjnego grafiku.
- Regulamin z okresu epidemii jako **nowy szkic**; nie zastępuje aktualnej opublikowanej wersji ani regulaminu akceptowanego podczas zakupu.

Zdjęcia pobrano do własnego magazynu CMS. Dla dwóch oryginałów przekraczających limit 5 MB wykorzystano dostępne na starej stronie miniatury; nie zmieniono limitów walidacji. Ikony plików PDF i zewnętrzny obrazek emoji nie są treścią galerii. Odnośniki do starszych dokumentów pozostają absolutnymi odnośnikami do źródła; nie dodawano modułu załączników. Oryginalne HTML i wykaz źródeł są zachowane w prywatnym pakiecie.

Statystyki panelu administratora nadal wynikają z rzeczywistych kont i transakcji nowej aplikacji — stara publiczna strona nie dostarcza takich danych.

## Pakiet i wznowienie

Prywatny, ignorowany przez Git pakiet znajduje się w `storage/app/private/imports/activefit-2026-11-30/`. Zawiera `bundle.json`, źródłowe HTML, zdjęcia, wykaz URL oraz `bundle.json.receipt.json` z powiązaniami zaimportowanych rekordów. `contact-before-import.json` przechowuje wcześniejsze dane kontaktowe. Pakiet i potwierdzenia należy zachować razem; nie są plikami do publicznego udostępnienia.

Podgląd bez zapisów:

```bash
php artisan cms:import-legacy storage/app/private/imports/activefit-2026-11-30/bundle.json
```

Zapis lokalny, z identyfikatorem aktywnego, zweryfikowanego administratora:

```bash
php artisan cms:import-legacy storage/app/private/imports/activefit-2026-11-30/bundle.json --apply --admin=ID
```

Komenda działa wyłącznie w `local`/`testing`. Sprawdza obrazy przed zapisami, korzysta z istniejących autoryzowanych Actions, sanitizacji HTML, blokad CMS, zasad własności mediów i audytu. Nie pobiera adresów z sieci podczas importu. Odrzuca ścieżki obrazów wychodzące poza pakiet. Nie usuwa ani nie nadpisuje wcześniejszych ofert, planów, usług i publikacji; dane kontaktowe aktualizuje po wykonaniu kopii.

Potwierdzenia są zapisywane po każdym rekordzie, a blokada pliku zapobiega równoległemu wykonaniu tego samego pakietu. Zwykłe ponowienie pomija przetworzone rekordy i zachowuje późniejsze ręczne poprawki. W razie przerwania procesu dokładnie pomiędzy zatwierdzeniem zdjęcia a zapisaniem potwierdzenia należy sprawdzić ostatni rekord galerii przed wznowieniem; plik potwierdzeń i baza nie stanowią jednej transakcji. Nie należy usuwać potwierdzeń w celu wymuszenia ponownego importu.

## Weryfikacja

- 73 testy / 702 asercje: importer, strony publiczne, kategorie i cennik; w tym szkice, sanitizacja, uprawnienia, granice ścieżek, poprawność cen, zachowanie wcześniejszego planu i powtórzenia importu.
- Pint na zmienionych plikach PHP; bez błędów formatowania.
- Podgląd rzeczywistego pakietu, import 1128 rekordów; ponowienie przetworzyło 0 rekordów.
- Chrome: strona główna, oferta, cennik, galeria i kontakt przy szerokości 320/390/1440 px, bez poziomego przewijania i wyjątków JavaScript; zdjęcie główne wczytuje się z lokalnego CMS. Nie wykonywano płatności, wysyłek ani operacji na kontach klientów.
