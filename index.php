<?php
require_once 'db.php';

// sprawdzamy kto jest zalogowany
$zalogowany_id = 0;
$zalogowana_rola = '';
$zalogowana_nazwa = '';

if (isset($_COOKIE['user_id'])) {
    $zalogowany_id = (int)$_COOKIE['user_id'];
}
if (isset($_COOKIE['user_rola'])) {
    $zalogowana_rola = strtoupper($_COOKIE['user_rola']);
}
if (isset($_COOKIE['user_imie'])) {
    $zalogowana_nazwa = $_COOKIE['user_imie'];
}

$czy_zalogowany = false;
if ($zalogowany_id > 0 && $zalogowana_rola != '') {
    $czy_zalogowany = true;
}

// pobieramy firmy i urzadzenia do list wyboru
$firmy = [];
$wynik_firmy = mysqli_query($conn, "SELECT id_firmy, nazwa FROM firmy ORDER BY nazwa ASC");
if ($wynik_firmy) {
    $firmy = mysqli_fetch_all($wynik_firmy, MYSQLI_ASSOC);
}

$wszystkie_urzadzenia = [];
$wynik_urz = mysqli_query($conn, "SELECT id_urzadzenia, nazwa_sprzetu, typ FROM urzadzenia ORDER BY nazwa_sprzetu ASC");
if ($wynik_urz) {
    $wszystkie_urzadzenia = mysqli_fetch_all($wynik_urz, MYSQLI_ASSOC);
}

// pobieramy listy potrzebne po zalogowaniu
$moje_urzadzenia = [];
$lista_zgloszen = [];
$serwisanci = [];
$wszyscy_uzytkownicy = [];

if ($czy_zalogowany) {
    // urzadzenia przypisane do uzytkownika lub jego firmy
    $stmt_moje = mysqli_prepare($conn, "
        SELECT DISTINCT urzadzenia.id_urzadzenia, urzadzenia.nazwa_sprzetu, urzadzenia.typ
        FROM urzadzenia
        JOIN uzytkownicy ON (urzadzenia.id_urzadzenia = uzytkownicy.id_urzadzenia OR urzadzenia.id_firmy = uzytkownicy.id_firmy)
        WHERE uzytkownicy.id_uzytkownika = ?
        ORDER BY urzadzenia.nazwa_sprzetu ASC
    ");
    mysqli_stmt_bind_param($stmt_moje, 'i', $zalogowany_id);
    mysqli_stmt_execute($stmt_moje);
    $wynik_moje = mysqli_stmt_get_result($stmt_moje);
    if ($wynik_moje) {
        $moje_urzadzenia = mysqli_fetch_all($wynik_moje, MYSQLI_ASSOC);
    }

    // klient widzi na liscie tylko swoje zgloszenia a serwisant i admin wszystkie
    if ($zalogowana_rola == 'KLIENT') {
        $stmt_zgl = mysqli_prepare($conn, "SELECT id_zgloszenia, tytul, status FROM zgloszenia WHERE id_zglaszajacy = ? ORDER BY id_zgloszenia DESC");
        mysqli_stmt_bind_param($stmt_zgl, 'i', $zalogowany_id);
        mysqli_stmt_execute($stmt_zgl);
        $wynik_zgl = mysqli_stmt_get_result($stmt_zgl);
        if ($wynik_zgl) {
            $lista_zgloszen = mysqli_fetch_all($wynik_zgl, MYSQLI_ASSOC);
        }
    } else {
        $wynik_zgl = mysqli_query($conn, "SELECT id_zgloszenia, tytul, status FROM zgloszenia ORDER BY id_zgloszenia DESC");
        if ($wynik_zgl) {
            $lista_zgloszen = mysqli_fetch_all($wynik_zgl, MYSQLI_ASSOC);
        }
    }

    // pobieramy liste serwisantow
    if ($zalogowana_rola == 'SERWISANT' || $zalogowana_rola == 'ADMIN') {
        $wynik_serw = mysqli_query($conn, "
            SELECT u.id_uzytkownika, u.imie, u.nazwisko
            FROM uzytkownicy u
            JOIN user_auth a ON u.id_uzytkownika = a.id_uzytkownika
            WHERE UPPER(a.rola) = 'SERWISANT'
            ORDER BY u.nazwisko ASC
        ");
        if ($wynik_serw) {
            $serwisanci = mysqli_fetch_all($wynik_serw, MYSQLI_ASSOC);
        }
    }

    // pobieramy liste wszystkich uzytkownikow dla admina
    if ($zalogowana_rola == 'ADMIN') {
        $wynik_uz = mysqli_query($conn, "
            SELECT u.id_uzytkownika, u.imie, u.nazwisko, a.email_login, a.rola
            FROM uzytkownicy u
            LEFT JOIN user_auth a ON u.id_uzytkownika = a.id_uzytkownika
            ORDER BY u.id_uzytkownika ASC
        ");
        if ($wynik_uz) {
            $wszyscy_uzytkownicy = mysqli_fetch_all($wynik_uz, MYSQLI_ASSOC);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Zgłoszeń</title>
    <style>
        body {
            font-family: system-ui, -apple-system, sans-serif;
        }
        label, input, select, textarea, button {
            display: block;
            margin: 6px 0;
            font-family: inherit;
        }
        table {
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 6px 10px;
            text-align: left;
        }
    </style>
</head>
<body>

<?php if (!$czy_zalogowany): ?>

    <section>
        <h1>Logowanie użytkownika</h1>
        <form data-action="login" data-method="POST" novalidate>
            <label>Email <input type="email" name="email_login"></label>
            <label>Hasło <input type="password" name="haslo"></label>
            <button type="submit">Zaloguj</button>
        </form>
        <div class="wynik"></div>
    </section>

<?php else: ?>

    <section>
        <p>Zalogowano jako: <strong><?= htmlspecialchars($zalogowana_nazwa) ?></strong> (<?= htmlspecialchars($zalogowana_rola) ?>, ID: <?= $zalogowany_id ?>)</p>
        <button type="button" id="przycisk-wyloguj">Wyloguj</button>
        <button type="button" id="przycisk-odswiez">Odśwież listy</button>
    </section>

    <section>
        <h1>Dodaj nowe zgłoszenie</h1>
        <form data-action="create_ticket" data-method="POST" enctype="multipart/form-data" novalidate>
            <label>Urządzenie
                <select name="id_urzadzenia">
                    <?php if (count($moje_urzadzenia) == 0): ?>
                        <option value="">Brak przypisanych urządzeń</option>
                    <?php else: ?>
                        <?php foreach ($moje_urzadzenia as $urz): ?>
                            <option value="<?= (int)$urz['id_urzadzenia'] ?>">
                                <?= htmlspecialchars($urz['nazwa_sprzetu'] . ' (' . $urz['typ'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <label>Tytuł <input type="text" name="tytul"></label>
            <label>Opis problemu <textarea name="opis" rows="3"></textarea></label>
            <label>Priorytet
                <select name="priorytet">
                    <option value="WYSOKI">WYSOKI</option>
                    <option value="SREDNI">SREDNI</option>
                    <option value="NISKI">NISKI</option>
                </select>
            </label>
            <label>Załącznik <input type="file" name="zalacznik"></label>
            <button type="submit">Dodaj zgłoszenie</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Dodaj komentarz do zgłoszenia</h1>
        <form data-action="add_comment" data-method="POST" novalidate>
            <label>Zgłoszenie
                <select name="id_zgloszenia">
                    <?php if (count($lista_zgloszen) == 0): ?>
                        <option value="">Brak zgłoszeń</option>
                    <?php else: ?>
                        <?php foreach ($lista_zgloszen as $zgl): ?>
                            <option value="<?= (int)$zgl['id_zgloszenia'] ?>">
                                #<?= (int)$zgl['id_zgloszenia'] ?> - <?= htmlspecialchars($zgl['tytul'] . ' (' . $zgl['status'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <label>Treść komentarza <textarea name="tresc" rows="2"></textarea></label>
            <button type="submit">Dodaj komentarz</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Wyświetl komentarze zgłoszenia</h1>
        <form data-action="list_comments" data-method="GET">
            <label>Zgłoszenie
                <select name="id_zgloszenia">
                    <?php if (count($lista_zgloszen) == 0): ?>
                        <option value="">Brak zgłoszeń</option>
                    <?php else: ?>
                        <?php foreach ($lista_zgloszen as $zgl): ?>
                            <option value="<?= (int)$zgl['id_zgloszenia'] ?>">
                                #<?= (int)$zgl['id_zgloszenia'] ?> - <?= htmlspecialchars($zgl['tytul'] . ' (' . $zgl['status'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <button type="submit">Pokaż komentarze</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Lista zgłoszeń z sortowaniem i czasem naprawy</h1>
        <form data-action="list_tickets" data-method="GET">
            <label>Kolejność
                <select name="sort">
                    <option value="priorytet">Najpierw najpilniejsze</option>
                    <option value="data_desc">Od najnowszych</option>
                    <option value="data_asc">Od najstarszych</option>
                </select>
            </label>
            <label>Status
                <select name="status">
                    <option value="">Wszystkie</option>
                    <option value="NOWE">NOWE</option>
                    <option value="W_TOKU">W_TOKU</option>
                    <option value="ZAKONCZONE">ZAKONCZONE</option>
                </select>
            </label>
            <button type="submit">Pobierz zgłoszenia</button>
        </form>
        <div class="wynik"></div>
    </section>

    <?php if ($zalogowana_rola == 'SERWISANT' || $zalogowana_rola == 'ADMIN'): ?>

        <section>
            <h1>Przypisz zgłoszenie do serwisanta</h1>
            <form data-action="assign_ticket" data-method="POST" novalidate>
                <label>Zgłoszenie
                    <select name="id_zgloszenia">
                        <?php if (count($lista_zgloszen) == 0): ?>
                            <option value="">Brak zgłoszeń</option>
                        <?php else: ?>
                            <?php foreach ($lista_zgloszen as $zgl): ?>
                                <option value="<?= (int)$zgl['id_zgloszenia'] ?>">
                                    #<?= (int)$zgl['id_zgloszenia'] ?> - <?= htmlspecialchars($zgl['tytul'] . ' (' . $zgl['status'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </label>
                <label>Serwisant
                    <select name="id_serwisant">
                        <?php if (count($serwisanci) == 0): ?>
                            <option value="">Brak serwisantów</option>
                        <?php else: ?>
                            <?php foreach ($serwisanci as $serw): ?>
                                <option value="<?= (int)$serw['id_uzytkownika'] ?>">
                                    <?= htmlspecialchars($serw['imie'] . ' ' . $serw['nazwisko']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </label>
                <button type="submit" name="do_mnie" value="1">Przypisz do mnie</button>
                <button type="submit" name="do_wybranego" value="1">Przypisz</button>
            </form>
            <div class="wynik"></div>
        </section>

        <section>
            <h1>Zakończ zgłoszenie</h1>
            <form data-action="close_ticket" data-method="POST" novalidate>
                <label>Zgłoszenie
                    <select name="id_zgloszenia">
                        <?php if (count($lista_zgloszen) == 0): ?>
                            <option value="">Brak zgłoszeń</option>
                        <?php else: ?>
                            <?php foreach ($lista_zgloszen as $zgl): ?>
                                <option value="<?= (int)$zgl['id_zgloszenia'] ?>">
                                    #<?= (int)$zgl['id_zgloszenia'] ?> - <?= htmlspecialchars($zgl['tytul'] . ' (' . $zgl['status'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </label>
                <label>Podsumowanie naprawy <textarea name="podsumowanie" rows="2"></textarea></label>
                <button type="submit">Zakończ zgłoszenie</button>
            </form>
            <div class="wynik"></div>
        </section>

        <section>
            <h1>Lista urządzeń i przypisanych zgłoszeń</h1>
            <form data-action="report_devices" data-method="GET">
                <button type="submit">Pokaż wynik</button>
            </form>
            <div class="wynik"></div>
        </section>

        <section>
            <h1>Lista użytkowników i liczba ich zgłoszeń</h1>
            <form data-action="report_users" data-method="GET">
                <button type="submit">Pokaż wynik</button>
            </form>
            <div class="wynik"></div>
        </section>

        <section>
            <h1>Najnowsze zgłoszenia w systemie</h1>
            <form data-action="report_latest" data-method="GET">
                <button type="submit">Pokaż wynik</button>
            </form>
            <div class="wynik"></div>
        </section>

    <?php endif; ?>

<?php endif; ?>

<?php if (!$czy_zalogowany || $zalogowana_rola == 'ADMIN'): ?>

    <section>
        <h1>Dodaj nowego użytkownika</h1>
        <form data-action="create_user" data-method="POST" novalidate>
            <label>Firma
                <select name="id_firmy">
                    <?php if (count($firmy) == 0): ?>
                        <option value="">Brak firm w bazie</option>
                    <?php else: ?>
                        <?php foreach ($firmy as $firma): ?>
                            <option value="<?= (int)$firma['id_firmy'] ?>">
                                <?= htmlspecialchars($firma['nazwa']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <label>Urządzenie (opcjonalnie)
                <select name="id_urzadzenia">
                    <option value="">Brak przypisanego urządzenia</option>
                    <?php foreach ($wszystkie_urzadzenia as $urz): ?>
                        <option value="<?= (int)$urz['id_urzadzenia'] ?>">
                            <?= htmlspecialchars($urz['nazwa_sprzetu'] . ' (' . $urz['typ'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Imię <input type="text" name="imie"></label>
            <label>Nazwisko <input type="text" name="nazwisko"></label>
            <label>Email <input type="email" name="email_login"></label>
            <label>Hasło <input type="password" name="haslo"></label>
            <label>Rola
                <select name="rola">
                    <option value="KLIENT">KLIENT</option>
                    <option value="SERWISANT">SERWISANT</option>
                    <option value="ADMIN">ADMIN</option>
                </select>
            </label>
            <button type="submit">Dodaj konto</button>
        </form>
        <div class="wynik"></div>
    </section>

<?php endif; ?>

<?php if ($czy_zalogowany && $zalogowana_rola == 'ADMIN'): ?>

    <section>
        <h1>Dodaj nową firmę</h1>
        <form data-action="create_company" data-method="POST" novalidate>
            <label>Nazwa firmy <input type="text" name="nazwa"></label>
            <label>Adres <input type="text" name="adres"></label>
            <label>Numer kontaktowy <input type="text" name="numer_kontaktowy"></label>
            <label>NIP <input type="text" name="NIP"></label>
            <button type="submit">Dodaj firmę</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Dodaj nowe urządzenie</h1>
        <form data-action="create_device" data-method="POST" novalidate>
            <label>Firma
                <select name="id_firmy">
                    <?php if (count($firmy) == 0): ?>
                        <option value="">Brak firm w bazie</option>
                    <?php else: ?>
                        <?php foreach ($firmy as $firma): ?>
                            <option value="<?= (int)$firma['id_firmy'] ?>">
                                <?= htmlspecialchars($firma['nazwa']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <label>Nazwa sprzętu <input type="text" name="nazwa_sprzetu"></label>
            <label>Typ <input type="text" name="typ"></label>
            <label>Numer seryjny <input type="text" name="numer_seryjny"></label>
            <button type="submit">Dodaj urządzenie</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Edytuj użytkownika</h1>
        <form data-action="update_user" data-method="POST" novalidate>
            <label>Użytkownik
                <select name="id_uzytkownika">
                    <?php foreach ($wszyscy_uzytkownicy as $uz): ?>
                        <option value="<?= (int)$uz['id_uzytkownika'] ?>">
                            #<?= (int)$uz['id_uzytkownika'] ?> - <?= htmlspecialchars($uz['imie'] . ' ' . $uz['nazwisko'] . ' (' . ($uz['rola'] ?? 'brak') . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Nowe imię <input type="text" name="imie"></label>
            <label>Nowe nazwisko <input type="text" name="nazwisko"></label>
            <label>Nowa rola
                <select name="rola">
                    <option value="KLIENT">KLIENT</option>
                    <option value="SERWISANT">SERWISANT</option>
                    <option value="ADMIN">ADMIN</option>
                </select>
            </label>
            <button type="submit">Zapisz zmiany</button>
        </form>
        <div class="wynik"></div>
    </section>

    <section>
        <h1>Usuń użytkownika</h1>
        <form data-action="delete_user" data-method="POST" novalidate>
            <label>Użytkownik
                <select name="id_uzytkownika">
                    <?php foreach ($wszyscy_uzytkownicy as $uz): ?>
                        <option value="<?= (int)$uz['id_uzytkownika'] ?>">
                            #<?= (int)$uz['id_uzytkownika'] ?> - <?= htmlspecialchars($uz['imie'] . ' ' . $uz['nazwisko'] . ' (' . ($uz['rola'] ?? 'brak') . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Usuń konto</button>
        </form>
        <div class="wynik"></div>
    </section>

<?php endif; ?>

<script>
// funkcja budujaca prosta tabelke z listy wynikow
function zrobTabelke(wiersze) {
    if (wiersze.length == 0) {
        var brak = document.createElement('p');
        brak.textContent = 'Brak wyników';
        return brak;
    }

    var tabela = document.createElement('table');
    var naglowki = Object.keys(wiersze[0]);

    // pierwszy wiersz z nazwami kolumn
    var trNaglowek = document.createElement('tr');
    naglowki.forEach(function(nazwa) {
        var th = document.createElement('th');
        th.textContent = nazwa;
        trNaglowek.appendChild(th);
    });
    tabela.appendChild(trNaglowek);

    // kolejne wiersze z danymi
    wiersze.forEach(function(wiersz) {
        var tr = document.createElement('tr');
        naglowki.forEach(function(nazwa) {
            var td = document.createElement('td');
            if (wiersz[nazwa] === null) {
                td.textContent = '-';
            } else {
                td.textContent = wiersz[nazwa];
            }
            tr.appendChild(td);
        });
        tabela.appendChild(tr);
    });

    return tabela;
}

// obsluga wysylania formularzy bez przeladowania strony
document.querySelectorAll('form').forEach(function(form) {
    form.addEventListener('submit', function(e) {
        e.preventDefault();

        var akcja = form.dataset.action;
        var metoda = form.dataset.method;
        var okno = form.parentElement.querySelector('.wynik');
        var adres = 'api.php?action=' + encodeURIComponent(akcja);
        var ustawienia = { method: metoda };

        if (metoda == 'GET') {
            var parametry = new URLSearchParams(new FormData(form));
            parametry.forEach(function(wartosc, klucz) {
                if (wartosc != '') {
                    adres += '&' + encodeURIComponent(klucz) + '=' + encodeURIComponent(wartosc);
                }
            });
        } else {
            var dane = new FormData(form);
            // jesli kliknieto przycisk przypisz do mnie to przekazujemy ta informacje
            if (e.submitter && e.submitter.name == 'do_mnie') {
                dane.append('do_mnie', '1');
            }
            ustawienia.body = dane;
        }

        fetch(adres, ustawienia).then(function(odp) {
            return odp.json().then(function(wynik) {
                okno.innerHTML = '';

                // po poprawnym logowaniu odswiezamy strone zeby pokazac odpowiednie sekcje
                if (akcja == 'login' && odp.ok) {
                    location.reload();
                    return;
                }

                // jesli dostalismy liste wierszy to rysujemy tabelke
                if (Array.isArray(wynik.dane)) {
                    okno.appendChild(zrobTabelke(wynik.dane));
                }
                // jesli dostalismy liste bledow z walidacji to wypisujemy je pod soba
                else if (Array.isArray(wynik.bledy)) {
                    var lista = document.createElement('ul');
                    wynik.bledy.forEach(function(blad) {
                        var element = document.createElement('li');
                        element.textContent = blad;
                        lista.appendChild(element);
                    });
                    okno.appendChild(lista);
                }
                // w pozostalych przypadkach wypisujemy krotka wiadomosc
                else if (wynik.wiadomosc) {
                    var info = document.createElement('p');
                    info.textContent = wynik.wiadomosc;
                    okno.appendChild(info);
                }
            });
        });
    });
});

// obsluga przycisku wyloguj
var przyciskWyloguj = document.getElementById('przycisk-wyloguj');
if (przyciskWyloguj) {
    przyciskWyloguj.addEventListener('click', function() {
        fetch('api.php?action=logout').then(function() {
            location.reload();
        });
    });
}

// obsluga przycisku odswiez listy
var przyciskOdswiez = document.getElementById('przycisk-odswiez');
if (przyciskOdswiez) {
    przyciskOdswiez.addEventListener('click', function() {
        location.reload();
    });
}
</script>
</body>
</html>
