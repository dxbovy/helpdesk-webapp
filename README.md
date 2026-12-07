# HELPDESK

Aplikacja webowa do obsługi zgłoszeń serwisowych
* **Jan Dębowy** (284134)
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

### Środowisko serwerowe (prezentacja)
Aplikacja jest uruchomiona na serwerze WWW dostępnym w prywatnej sieci Tailscale pod adresem:
* Panel testowy: `http://100.73.234.82/index.php`
* Endpoint API: `http://100.73.234.82/api.php`
