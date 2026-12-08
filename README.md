# HELPDESK

Aplikacja webowa do obsługi zgłoszeń serwisowych
* **Jan Dębowy**
* **Kasjan Zalewski**
* **Grupa:** 4

## Wykorzystane technologie
* **Baza danych:** MySQL (schemat w 3NF, 6 tabel głównych + tabela uwierzytelniania `user_auth`)
* **Backend:** PHP (rozszerzenie `mysqli`, zapytania przygotowane `mysqli_prepare`, transakcje SQL)
* **Panel testowy:** HTML, CSS, JavaScript
* **Testy i dokumentacja API:** Postman (`postman_collection.json`)

## Struktura repozytorium
* `db.php` – konfiguracja połączenia z bazą danych MySQL
* `api.php` – backend aplikacji obsługujący zapytania SQL, transakcje i walidacje
* `index.php` – prosty panel testowy z formularzami pod każdą zaimplementowaną akcję
* `postman_collection.json` – wyeksportowana kolekcja zapytań i testów walidacji do programu Postman
* `*.sql` – skrypty tworzące strukturę bazy danych oraz dane testowe

## Uruchomienie aplikacji

### Środowisko serwerowe
Aplikacja jest uruchomiona na serwerze WWW dostępnym pod adresem:
* Panel testowy: `http://localhost/index.php`
* Endpoint API: `http://localhost/api.php`

### Walidacje

* Sprawdzanie metody HTTP (odrzucanie metod innych niż POST)
* Logowanie (sprawdzanie czy email ma poprawny hasło, czy użytkownik istnieje, czy hasło zgadza się z hashem, czy hasło ma 8 znaków)
* Niektóre akcje może zrobić tylko admin, niektóre tylko serwisant itp.
* Długości niektórych pól muszą się zgadzać np. Komentarz nie może być pusty
* Duplikaty np. nie mogą być dwie firmy o tym samym NIPie
* Limit 50MB dla załączników
* Blokada ponownego zamknięcia i nowych zgłoszeń

