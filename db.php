<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'db.php';

// funkcja ktora odsyla wynik i konczy dzialanie
function odpowiedz($dane, $kod = 200) {
    http_response_code($kod);
    echo json_encode($dane, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// pobieramy dane wyslane ze strony albo z programu do testow
function pobierz_dane() {
    $typ = '';
    if (isset($_SERVER['CONTENT_TYPE'])) {
        $typ = $_SERVER['CONTENT_TYPE'];
    }
    if (stripos($typ, 'application/json') !== false) {
        $surowe = file_get_contents('php://input');
        $dane = json_decode($surowe, true);
        if ($surowe !== '' && !is_array($dane)) {
            odpowiedz(['status' => 'blad', 'wiadomosc' => 'Bledny format wyslanych danych'], 400);
        }
        if (is_array($dane)) {
            return $dane;
        }
        return [];
    }
    return $_POST;
}

// sprawdzamy czy dany wpis juz istnieje w bazie
function czy_istnieje($conn, $tabela, $kolumna, $wartosc) {
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM $tabela WHERE $kolumna = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $wartosc);
    mysqli_stmt_execute($stmt);
    $wynik = mysqli_stmt_get_result($stmt);
    if (mysqli_fetch_row($wynik)) {
        return true;
    }
    return false;
}

// sprawdzamy kto jest aktualnie zalogowany
$zalogowany_id = 0;
$zalogowana_rola = '';
if (isset($_COOKIE['user_id'])) {
    $zalogowany_id = (int)$_COOKIE['user_id'];
}
if (isset($_COOKIE['user_rola'])) {
    $zalogowana_rola = strtoupper($_COOKIE['user_rola']);
}

// maksymalny rozmiar pliku dla zalacznika
$limit_pliku = 50 * 1024 * 1024;

// blokujemy zbyt duze pliki od razu na starcie
if (isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > $limit_pliku + (2 * 1024 * 1024)) {
    odpowiedz(['status' => 'blad', 'wiadomosc' => 'Plik przekracza limit 50 MB'], 413);
}

$akcja = '';
if (isset($_GET['action'])) {
    $akcja = $_GET['action'];
}
$metoda = $_SERVER['REQUEST_METHOD'];

// logowanie na konto i zapisanie danych w przegladarce
if ($akcja == 'login') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }

    $dane = pobierz_dane();
    $email = trim((string)($dane['email_login'] ?? ''));
    $haslo = (string)($dane['haslo'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $haslo == '') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Podaj poprawny email i haslo'], 400);
    }

    $stmt = mysqli_prepare($conn, "
        SELECT u.id_uzytkownika, u.imie, u.nazwisko, a.email_login, a.haslo_hash, a.rola
        FROM user_auth a
        JOIN uzytkownicy u ON u.id_uzytkownika = a.id_uzytkownika
        WHERE a.email_login = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $uzytkownik = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // sprawdzamy czy konto istnieje i czy haslo pasuje
    if (!$uzytkownik || !password_verify($haslo, $uzytkownik['haslo_hash'])) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Bledny email lub haslo'], 401);
    }

    // zapisujemy dane zalogowanej osoby w przegladarce na caly dzien
    $czas_waznosci = time() + 86400;
    $pelna_nazwa = $uzytkownik['imie'] . ' ' . $uzytkownik['nazwisko'];
    setcookie('user_id', (string)$uzytkownik['id_uzytkownika'], $czas_waznosci, '/');
    setcookie('user_rola', strtoupper($uzytkownik['rola']), $czas_waznosci, '/');
    setcookie('user_imie', $pelna_nazwa, $czas_waznosci, '/');

    unset($uzytkownik['haslo_hash']);
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Zalogowano pomyslnie', 'uzytkownik' => $uzytkownik]);
}

// wylogowanie i usuniecie zapisanych danych
elseif ($akcja == 'logout') {
    $przeszlosc = time() - 3600;
    setcookie('user_id', '', $przeszlosc, '/');
    setcookie('user_rola', '', $przeszlosc, '/');
    setcookie('user_imie', '', $przeszlosc, '/');
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Wylogowano pomyslnie']);
}

// lista wszystkich urzadzen i przypisanych do nich zgloszen
elseif ($akcja == 'report_devices') {
    $sql = "
        SELECT
            urzadzenia.id_urzadzenia,
            firmy.nazwa AS nazwa_firmy,
            urzadzenia.nazwa_sprzetu,
            urzadzenia.typ,
            zgloszenia.id_zgloszenia,
            zgloszenia.status
        FROM urzadzenia
        JOIN firmy ON urzadzenia.id_firmy = firmy.id_firmy
        LEFT JOIN zgloszenia ON urzadzenia.id_urzadzenia = zgloszenia.id_urzadzenia
        ORDER BY urzadzenia.id_urzadzenia ASC
    ";
    $wynik = mysqli_query($conn, $sql);
    if (!$wynik) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_error($conn)], 500);
    }
    $wiersze = mysqli_fetch_all($wynik, MYSQLI_ASSOC);
    odpowiedz(['status' => 'ok', 'liczba' => count($wiersze), 'dane' => $wiersze]);
}

// lista uzytkownikow i ile zgloszen kazdy utworzyl
elseif ($akcja == 'report_users') {
    $sql = "
        SELECT
            uzytkownicy.id_uzytkownika,
            uzytkownicy.imie,
            uzytkownicy.nazwisko,
            user_auth.email_login AS email,
            user_auth.rola,
            COUNT(zgloszenia.id_zgloszenia) AS liczba_utworzonych_zgloszen
        FROM uzytkownicy
        LEFT JOIN user_auth ON uzytkownicy.id_uzytkownika = user_auth.id_uzytkownika
        LEFT JOIN zgloszenia ON uzytkownicy.id_uzytkownika = zgloszenia.id_zglaszajacy
        GROUP BY uzytkownicy.id_uzytkownika, uzytkownicy.imie, uzytkownicy.nazwisko, user_auth.email_login, user_auth.rola
        ORDER BY liczba_utworzonych_zgloszen DESC
    ";
    $wynik = mysqli_query($conn, $sql);
    if (!$wynik) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_error($conn)], 500);
    }
    $wiersze = mysqli_fetch_all($wynik, MYSQLI_ASSOC);
    odpowiedz(['status' => 'ok', 'liczba' => count($wiersze), 'dane' => $wiersze]);
}

// najnowsze zgloszenia w systemie
elseif ($akcja == 'report_latest') {
    $sql = "
        SELECT id_zgloszenia, tytul, status, priorytet, data_utworzenia
        FROM zgloszenia
        ORDER BY data_utworzenia DESC
        LIMIT 5
    ";
    $wynik = mysqli_query($conn, $sql);
    if (!$wynik) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_error($conn)], 500);
    }
    $wiersze = mysqli_fetch_all($wynik, MYSQLI_ASSOC);
    odpowiedz(['status' => 'ok', 'liczba' => count($wiersze), 'dane' => $wiersze]);
}

// lista zgloszen z wyborem kolejnosci i czasem na naprawe
elseif ($akcja == 'list_tickets') {
    $sort = $_GET['sort'] ?? 'priorytet';
    $status = $_GET['status'] ?? '';

    $kolejnosc = "FIELD(z.priorytet, 'WYSOKI', 'SREDNI', 'NISKI'), z.data_utworzenia ASC";
    if ($sort == 'data_desc') {
        $kolejnosc = "z.data_utworzenia DESC";
    } elseif ($sort == 'data_asc') {
        $kolejnosc = "z.data_utworzenia ASC";
    }

    if ($status != '' && $status != 'NOWE' && $status != 'W_TOKU' && $status != 'ZAKONCZONE') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Nieprawidlowy status'], 400);
    }

    // zwykly klient widzi tylko swoje zgloszenia
    if ($zalogowana_rola == 'KLIENT' && $zalogowany_id > 0) {
        if ($status != '') {
            $sql = "SELECT z.*, TIMESTAMPDIFF(HOUR, NOW(), DATE_ADD(z.data_utworzenia, INTERVAL z.sla HOUR)) AS pozostale_godziny_sla FROM zgloszenia z WHERE z.id_zglaszajacy = ? AND z.status = ? ORDER BY $kolejnosc";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'is', $zalogowany_id, $status);
            mysqli_stmt_execute($stmt);
            $wynik = mysqli_stmt_get_result($stmt);
        } else {
            $sql = "SELECT z.*, TIMESTAMPDIFF(HOUR, NOW(), DATE_ADD(z.data_utworzenia, INTERVAL z.sla HOUR)) AS pozostale_godziny_sla FROM zgloszenia z WHERE z.id_zglaszajacy = ? ORDER BY $kolejnosc";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'i', $zalogowany_id);
            mysqli_stmt_execute($stmt);
            $wynik = mysqli_stmt_get_result($stmt);
        }
    } else {
        if ($status != '') {
            $sql = "SELECT z.*, TIMESTAMPDIFF(HOUR, NOW(), DATE_ADD(z.data_utworzenia, INTERVAL z.sla HOUR)) AS pozostale_godziny_sla FROM zgloszenia z WHERE z.status = ? ORDER BY $kolejnosc";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 's', $status);
            mysqli_stmt_execute($stmt);
            $wynik = mysqli_stmt_get_result($stmt);
        } else {
            $sql = "SELECT z.*, TIMESTAMPDIFF(HOUR, NOW(), DATE_ADD(z.data_utworzenia, INTERVAL z.sla HOUR)) AS pozostale_godziny_sla FROM zgloszenia z ORDER BY $kolejnosc";
            $wynik = mysqli_query($conn, $sql);
        }
    }

    if (!$wynik) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_error($conn)], 500);
    }
    $wiersze = mysqli_fetch_all($wynik, MYSQLI_ASSOC);
    odpowiedz(['status' => 'ok', 'liczba' => count($wiersze), 'dane' => $wiersze]);
}

// wyswietlanie komentarzy dla wybranego zgloszenia
elseif ($akcja == 'list_comments') {
    $id_zgloszenia = (int)($_GET['id_zgloszenia'] ?? 0);

    if ($id_zgloszenia <= 0 || !czy_istnieje($conn, 'zgloszenia', 'id_zgloszenia', $id_zgloszenia)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Wybierz poprawne zgloszenie'], 400);
    }

    // sprawdzamy czy klient probuje podejrzec cudze zgloszenie
    if ($zalogowana_rola == 'KLIENT' && $zalogowany_id > 0) {
        $stmt_wl = mysqli_prepare($conn, "SELECT id_zglaszajacy FROM zgloszenia WHERE id_zgloszenia = ?");
        mysqli_stmt_bind_param($stmt_wl, 'i', $id_zgloszenia);
        mysqli_stmt_execute($stmt_wl);
        $wiersz_wl = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_wl));
        if (!$wiersz_wl || (int)$wiersz_wl['id_zglaszajacy'] != $zalogowany_id) {
            odpowiedz(['status' => 'blad', 'wiadomosc' => 'Mozesz przegladac komentarze tylko swoich zgloszen'], 403);
        }
    }

    $stmt = mysqli_prepare($conn, "
        SELECT
            k.id_komentarza,
            u.imie,
            u.nazwisko,
            a.rola,
            k.tresc,
            k.data_dodania
        FROM komentarze k
        JOIN uzytkownicy u ON k.id_uzytkownika = u.id_uzytkownika
        LEFT JOIN user_auth a ON u.id_uzytkownika = a.id_uzytkownika
        WHERE k.id_zgloszenia = ?
        ORDER BY k.data_dodania ASC
    ");
    mysqli_stmt_bind_param($stmt, 'i', $id_zgloszenia);
    mysqli_stmt_execute($stmt);
    $wynik = mysqli_stmt_get_result($stmt);

    if (!$wynik) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_error($conn)], 500);
    }
    $wiersze = mysqli_fetch_all($wynik, MYSQLI_ASSOC);
    odpowiedz(['status' => 'ok', 'liczba' => count($wiersze), 'dane' => $wiersze]);
}

// dodawanie nowego zgloszenia wraz z czasem naprawy i plikiem
elseif ($akcja == 'create_ticket') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }

    $dane = pobierz_dane();

    // bierzemy numer zglaszajacego z danych albo z zalogowanego konta
    $id_zglaszajacy = (int)($dane['id_zglaszajacy'] ?? 0);
    if ($id_zglaszajacy <= 0) {
        $id_zglaszajacy = $zalogowany_id;
    }

    $id_urzadzenia = (int)($dane['id_urzadzenia'] ?? 0);
    $tytul = trim((string)($dane['tytul'] ?? ''));
    $opis = trim((string)($dane['opis'] ?? ''));
    $priorytet = strtoupper(trim((string)($dane['priorytet'] ?? '')));

    // sprawdzamy czy wszystkie wymagane pola sa dobrze wpisane
    $bledy = [];
    if ($id_zglaszajacy <= 0 || !czy_istnieje($conn, 'uzytkownicy', 'id_uzytkownika', $id_zglaszajacy)) {
        $bledy[] = 'Zaloguj sie ponownie, nie znaleziono uzytkownika';
    }
    if ($id_urzadzenia <= 0 || !czy_istnieje($conn, 'urzadzenia', 'id_urzadzenia', $id_urzadzenia)) {
        $bledy[] = 'Wybierz poprawne urzadzenie';
    }
    if (mb_strlen($tytul) < 3 || mb_strlen($tytul) > 150) {
        $bledy[] = 'Tytul musi miec od 3 do 150 znakow';
    }
    if (mb_strlen($opis) < 5) {
        $bledy[] = 'Opis problemu jest za krotki';
    }
    if ($priorytet != 'NISKI' && $priorytet != 'SREDNI' && $priorytet != 'WYSOKI') {
        $bledy[] = 'Wybierz priorytet: NISKI, SREDNI albo WYSOKI';
    }

    // sprawdzamy czy dodano plik i czy nie jest za duzy
    $jest_plik = isset($_FILES['zalacznik']) && $_FILES['zalacznik']['error'] != UPLOAD_ERR_NO_FILE;
    if ($jest_plik) {
        $plik = $_FILES['zalacznik'];
        if ($plik['error'] == UPLOAD_ERR_INI_SIZE || $plik['error'] == UPLOAD_ERR_FORM_SIZE || $plik['size'] > $limit_pliku) {
            $bledy[] = 'Plik jest za duzy, limit to 50 MB';
        } elseif ($plik['error'] != UPLOAD_ERR_OK) {
            $bledy[] = 'Nie udalo sie wyslac pliku';
        }
    }

    if (count($bledy) > 0) {
        odpowiedz(['status' => 'blad', 'bledy' => $bledy], 400);
    }

    // wyliczamy czas na naprawe w godzinach
    if ($priorytet == 'WYSOKI') {
        $termin_sla = 4;
    } elseif ($priorytet == 'SREDNI') {
        $termin_sla = 24;
    } else {
        $termin_sla = 96;
    }

    // zaczynamy zapisywanie zeby w razie bledu cofnac wszystko
    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "
        INSERT INTO zgloszenia (id_zglaszajacy, id_serwisant, id_urzadzenia, tytul, opis, status, priorytet, sla, data_utworzenia)
        VALUES (?, NULL, ?, ?, ?, 'NOWE', ?, ?, NOW())
    ");
    mysqli_stmt_bind_param($stmt, 'iisssi', $id_zglaszajacy, $id_urzadzenia, $tytul, $opis, $priorytet, $termin_sla);

    if (!mysqli_stmt_execute($stmt)) {
        $blad = mysqli_stmt_error($stmt);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    $id_zgloszenia = mysqli_insert_id($conn);

    // zapisujemy plik na dysku i w bazie jesli zostal dodany
    if ($jest_plik) {
        $folder = __DIR__ . '/uploads';
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }
        $nazwa_oryginalna = basename($plik['name']);
        $bezpieczna_nazwa = $id_zgloszenia . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $nazwa_oryginalna);
        $sciezka = 'uploads/' . $bezpieczna_nazwa;

        if (!move_uploaded_file($plik['tmp_name'], $folder . '/' . $bezpieczna_nazwa)) {
            mysqli_rollback($conn);
            odpowiedz(['status' => 'blad', 'wiadomosc' => 'Nie udalo sie zapisac pliku'], 500);
        }

        $rozmiar = (int)$plik['size'];
        $stmt_plik = mysqli_prepare($conn, "
            INSERT INTO zalaczniki (id_zgloszenia, nazwa_pliku, sciezka_pliku, rozmiar, data_dodania)
            VALUES (?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($stmt_plik, 'issi', $id_zgloszenia, $nazwa_oryginalna, $sciezka, $rozmiar);

        if (!mysqli_stmt_execute($stmt_plik)) {
            $blad = mysqli_stmt_error($stmt_plik);
            mysqli_rollback($conn);
            odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
        }
    }

    mysqli_commit($conn);
    odpowiedz([
        'status' => 'ok',
        'wiadomosc' => 'Zgloszenie zostalo dodane',
        'id_zgloszenia' => $id_zgloszenia,
        'sla_godziny' => $termin_sla
    ], 201);
}

// dodawanie komentarza do zgloszenia
elseif ($akcja == 'add_comment') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }

    $dane = pobierz_dane();
    $id_zgloszenia = (int)($dane['id_zgloszenia'] ?? 0);

    // bierzemy numer autora z danych albo z zalogowanego konta
    $id_uzytkownika = (int)($dane['id_uzytkownika'] ?? 0);
    if ($id_uzytkownika <= 0) {
        $id_uzytkownika = $zalogowany_id;
    }

    $tresc = trim((string)($dane['tresc'] ?? ''));

    $bledy = [];
    if ($id_zgloszenia <= 0 || !czy_istnieje($conn, 'zgloszenia', 'id_zgloszenia', $id_zgloszenia)) {
        $bledy[] = 'Takie zgloszenie nie istnieje';
    }
    if ($id_uzytkownika <= 0 || !czy_istnieje($conn, 'uzytkownicy', 'id_uzytkownika', $id_uzytkownika)) {
        $bledy[] = 'Zaloguj sie ponownie, nie znaleziono uzytkownika';
    }
    if (mb_strlen($tresc) < 2) {
        $bledy[] = 'Komentarz nie moze byc pusty';
    }
    if (count($bledy) > 0) {
        odpowiedz(['status' => 'blad', 'bledy' => $bledy], 400);
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO komentarze (id_zgloszenia, id_uzytkownika, tresc, data_dodania)
        VALUES (?, ?, ?, NOW())
    ");
    mysqli_stmt_bind_param($stmt, 'iis', $id_zgloszenia, $id_uzytkownika, $tresc);

    if (!mysqli_stmt_execute($stmt)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_stmt_error($stmt)], 500);
    }

    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Komentarz zostal dodany', 'id_komentarza' => mysqli_insert_id($conn)], 201);
}

// serwisant bierze zgloszenie do siebie albo przypisuje innemu
elseif ($akcja == 'assign_ticket') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola == 'KLIENT') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Brak uprawnien'], 403);
    }

    $dane = pobierz_dane();
    $id_zgloszenia = (int)($dane['id_zgloszenia'] ?? 0);

    // jesli wybrano przypisanie do siebie to bierzemy zalogowana osobe
    $do_mnie = (string)($dane['do_mnie'] ?? '');
    if ($do_mnie == '1') {
        $id_serwisant = $zalogowany_id;
    } else {
        $id_serwisant = (int)($dane['id_serwisant'] ?? 0);
    }

    if ($id_zgloszenia <= 0 || $id_serwisant <= 0) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Wybierz poprawne zgloszenie i serwisanta'], 400);
    }

    // sprawdzamy czy ta osoba ma uprawnienia serwisanta lub admina
    $stmt_rola = mysqli_prepare($conn, "SELECT rola FROM user_auth WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_rola, 'i', $id_serwisant);
    mysqli_stmt_execute($stmt_rola);
    $wiersz_roli = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_rola));

    if (!$wiersz_roli) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Taki serwisant nie istnieje'], 404);
    }

    $rola = strtoupper($wiersz_roli['rola']);
    if ($rola != 'SERWISANT' && $rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Ta osoba nie ma uprawnien serwisanta'], 403);
    }

    if (!czy_istnieje($conn, 'zgloszenia', 'id_zgloszenia', $id_zgloszenia)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Takie zgloszenie nie istnieje'], 404);
    }

    // zmieniamy status tylko jesli zgloszenie jest nadal nowe
    $stmt = mysqli_prepare($conn, "
        UPDATE zgloszenia
        SET status = 'W_TOKU', id_serwisant = ?
        WHERE id_zgloszenia = ? AND status = 'NOWE'
    ");
    mysqli_stmt_bind_param($stmt, 'ii', $id_serwisant, $id_zgloszenia);

    if (!mysqli_stmt_execute($stmt)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_stmt_error($stmt)], 500);
    }

    // sprawdzamy czy ktos inny juz tego nie przejal
    if (mysqli_stmt_affected_rows($stmt) == 0) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Zgloszenie zostalo juz przejete lub zamkniete'], 409);
    }

    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Zgloszenie zostalo przypisane do serwisanta']);
}

// serwisant zamyka zgloszenie i dodaje podsumowanie
elseif ($akcja == 'close_ticket') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola == 'KLIENT') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Brak uprawnien'], 403);
    }

    $dane = pobierz_dane();
    $id_zgloszenia = (int)($dane['id_zgloszenia'] ?? 0);

    // bierzemy numer serwisanta z danych albo z zalogowanego konta
    $id_serwisant = (int)($dane['id_serwisant'] ?? 0);
    if ($id_serwisant <= 0) {
        $id_serwisant = $zalogowany_id;
    }

    $podsumowanie = trim((string)($dane['podsumowanie'] ?? ''));

    if ($id_zgloszenia <= 0 || $id_serwisant <= 0 || mb_strlen($podsumowanie) < 5) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Wybierz zgloszenie i wpisz podsumowanie (min 5 znakow)'], 400);
    }

    // sprawdzamy czy osoba zamykajaca ma uprawnienia serwisanta lub admina
    $stmt_rola = mysqli_prepare($conn, "SELECT rola FROM user_auth WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_rola, 'i', $id_serwisant);
    mysqli_stmt_execute($stmt_rola);
    $wiersz_roli = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_rola));

    if (!$wiersz_roli || (strtoupper($wiersz_roli['rola']) != 'SERWISANT' && strtoupper($wiersz_roli['rola']) != 'ADMIN')) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Tylko serwisant albo admin moze zamknac zgloszenie'], 403);
    }

    $stmt_spr = mysqli_prepare($conn, "SELECT status FROM zgloszenia WHERE id_zgloszenia = ?");
    mysqli_stmt_bind_param($stmt_spr, 'i', $id_zgloszenia);
    mysqli_stmt_execute($stmt_spr);
    $wiersz = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_spr));

    if (!$wiersz) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Zgloszenie nie istnieje'], 404);
    }
    if ($wiersz['status'] == 'ZAKONCZONE') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'To zgloszenie jest juz zakonczone'], 409);
    }

    mysqli_begin_transaction($conn);

    $tresc_koncowa = '[ROZWIAZANIE] ' . $podsumowanie;
    $stmt_kom = mysqli_prepare($conn, "
        INSERT INTO komentarze (id_zgloszenia, id_uzytkownika, tresc, data_dodania)
        VALUES (?, ?, ?, NOW())
    ");
    mysqli_stmt_bind_param($stmt_kom, 'iis', $id_zgloszenia, $id_serwisant, $tresc_koncowa);

    if (!mysqli_stmt_execute($stmt_kom)) {
        $blad = mysqli_stmt_error($stmt_kom);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    $stmt_zmiana = mysqli_prepare($conn, "UPDATE zgloszenia SET status = 'ZAKONCZONE', id_serwisant = ? WHERE id_zgloszenia = ?");
    mysqli_stmt_bind_param($stmt_zmiana, 'ii', $id_serwisant, $id_zgloszenia);

    if (!mysqli_stmt_execute($stmt_zmiana)) {
        $blad = mysqli_stmt_error($stmt_zmiana);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    mysqli_commit($conn);
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Zgloszenie zostalo zamkniete']);
}

// dodawanie nowej firmy (tylko administrator)
elseif ($akcja == 'create_company') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Tylko administrator moze dodawac firmy'], 403);
    }

    $dane = pobierz_dane();
    $nazwa = trim((string)($dane['nazwa'] ?? ''));
    $adres = trim((string)($dane['adres'] ?? ''));
    $numer_kontaktowy = trim((string)($dane['numer_kontaktowy'] ?? ''));
    $nip = preg_replace('/[^0-9]/', '', (string)($dane['NIP'] ?? ''));

    $bledy = [];
    if (mb_strlen($nazwa) < 2) {
        $bledy[] = 'Nazwa firmy jest za krotka';
    }
    if (mb_strlen($adres) < 3) {
        $bledy[] = 'Podaj poprawny adres firmy';
    }
    if (mb_strlen($numer_kontaktowy) < 6) {
        $bledy[] = 'Podaj poprawny numer kontaktowy';
    }
    if (strlen($nip) != 10) {
        $bledy[] = 'NIP musi skladac sie z 10 cyfr';
    }
    if (count($bledy) > 0) {
        odpowiedz(['status' => 'blad', 'bledy' => $bledy], 400);
    }

    if (czy_istnieje($conn, 'firmy', 'NIP', $nip)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Firma z takim numerem NIP juz istnieje'], 409);
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO firmy (nazwa, adres, numer_kontaktowy, NIP)
        VALUES (?, ?, ?, ?)
    ");
    mysqli_stmt_bind_param($stmt, 'ssss', $nazwa, $adres, $numer_kontaktowy, $nip);

    if (!mysqli_stmt_execute($stmt)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_stmt_error($stmt)], 500);
    }

    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Firma zostala dodana', 'id_firmy' => mysqli_insert_id($conn)], 201);
}

// dodawanie nowego urzadzenia (tylko administrator)
elseif ($akcja == 'create_device') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Tylko administrator moze dodawac urzadzenia'], 403);
    }

    $dane = pobierz_dane();
    $id_firmy = (int)($dane['id_firmy'] ?? 0);
    $nazwa_sprzetu = trim((string)($dane['nazwa_sprzetu'] ?? ''));
    $typ = trim((string)($dane['typ'] ?? ''));
    $numer_seryjny = trim((string)($dane['numer_seryjny'] ?? ''));

    $bledy = [];
    if ($id_firmy <= 0 || !czy_istnieje($conn, 'firmy', 'id_firmy', $id_firmy)) {
        $bledy[] = 'Wybierz poprawna firme';
    }
    if (mb_strlen($nazwa_sprzetu) < 2) {
        $bledy[] = 'Nazwa sprzetu jest za krotka';
    }
    if (mb_strlen($typ) < 2) {
        $bledy[] = 'Podaj typ urzadzenia';
    }
    if (mb_strlen($numer_seryjny) < 2) {
        $bledy[] = 'Podaj numer seryjny urzadzenia';
    }
    if (count($bledy) > 0) {
        odpowiedz(['status' => 'blad', 'bledy' => $bledy], 400);
    }

    if (czy_istnieje($conn, 'urzadzenia', 'numer_seryjny', $numer_seryjny)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Urzadzenie z takim numerem seryjnym juz istnieje'], 409);
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO urzadzenia (id_firmy, nazwa_sprzetu, typ, numer_seryjny)
        VALUES (?, ?, ?, ?)
    ");
    mysqli_stmt_bind_param($stmt, 'isss', $id_firmy, $nazwa_sprzetu, $typ, $numer_seryjny);

    if (!mysqli_stmt_execute($stmt)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => mysqli_stmt_error($stmt)], 500);
    }

    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Urzadzenie zostalo dodane', 'id_urzadzenia' => mysqli_insert_id($conn)], 201);
}

// dodawanie nowego konta uzytkownika
elseif ($akcja == 'create_user') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }

    $dane = pobierz_dane();
    $id_firmy = (int)($dane['id_firmy'] ?? 0);

    $id_urzadzenia = null;
    if (isset($dane['id_urzadzenia']) && $dane['id_urzadzenia'] !== '') {
        $id_urzadzenia = (int)$dane['id_urzadzenia'];
    }

    $imie = trim((string)($dane['imie'] ?? ''));
    $nazwisko = trim((string)($dane['nazwisko'] ?? ''));
    $email = trim((string)($dane['email_login'] ?? ''));
    $haslo = (string)($dane['haslo'] ?? '');
    $rola = strtoupper(trim((string)($dane['rola'] ?? '')));

    $bledy = [];
    if ($id_firmy <= 0 || !czy_istnieje($conn, 'firmy', 'id_firmy', $id_firmy)) {
        $bledy[] = 'Wybierz poprawna firme';
    }
    if ($id_urzadzenia !== null && ($id_urzadzenia <= 0 || !czy_istnieje($conn, 'urzadzenia', 'id_urzadzenia', $id_urzadzenia))) {
        $bledy[] = 'Takie urzadzenie nie istnieje';
    }
    if (mb_strlen($imie) < 2 || mb_strlen($nazwisko) < 2) {
        $bledy[] = 'Imie i nazwisko sa za krotkie';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $bledy[] = 'Podaj poprawny adres email';
    }
    if (strlen($haslo) < 8) {
        $bledy[] = 'Haslo musi miec co najmniej 8 znakow';
    }
    if ($rola != 'KLIENT' && $rola != 'SERWISANT' && $rola != 'ADMIN') {
        $bledy[] = 'Wybierz role: KLIENT, SERWISANT albo ADMIN';
    }
    if (count($bledy) > 0) {
        odpowiedz(['status' => 'blad', 'bledy' => $bledy], 400);
    }

    if (czy_istnieje($conn, 'user_auth', 'email_login', $email)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Konto z tym adresem email juz istnieje'], 409);
    }

    // szyfrujemy haslo przed zapisem
    $zaszyfrowane_haslo = password_hash($haslo, PASSWORD_DEFAULT);

    mysqli_begin_transaction($conn);

    $stmt_u = mysqli_prepare($conn, "INSERT INTO uzytkownicy (id_firmy, id_urzadzenia, imie, nazwisko) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt_u, 'iiss', $id_firmy, $id_urzadzenia, $imie, $nazwisko);

    if (!mysqli_stmt_execute($stmt_u)) {
        $blad = mysqli_stmt_error($stmt_u);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    $id_uzytkownika = mysqli_insert_id($conn);

    $stmt_a = mysqli_prepare($conn, "INSERT INTO user_auth (id_uzytkownika, email_login, haslo_hash, rola) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt_a, 'isss', $id_uzytkownika, $email, $zaszyfrowane_haslo, $rola);

    if (!mysqli_stmt_execute($stmt_a)) {
        $blad = mysqli_stmt_error($stmt_a);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    mysqli_commit($conn);
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Konto zostalo utworzone', 'id_uzytkownika' => $id_uzytkownika], 201);
}

// zmiana danych i uprawnien uzytkownika
elseif ($akcja == 'update_user') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Tylko administrator moze edytowac konta'], 403);
    }

    $dane = pobierz_dane();
    $id_uzytkownika = (int)($dane['id_uzytkownika'] ?? 0);
    $imie = trim((string)($dane['imie'] ?? ''));
    $nazwisko = trim((string)($dane['nazwisko'] ?? ''));
    $rola = strtoupper(trim((string)($dane['rola'] ?? '')));

    if ($id_uzytkownika <= 0 || !czy_istnieje($conn, 'uzytkownicy', 'id_uzytkownika', $id_uzytkownika)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Taki uzytkownik nie istnieje'], 404);
    }
    if (mb_strlen($imie) < 2 || mb_strlen($nazwisko) < 2) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Imie i nazwisko sa za krotkie'], 400);
    }
    if ($rola != 'KLIENT' && $rola != 'SERWISANT' && $rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Wybierz role: KLIENT, SERWISANT albo ADMIN'], 400);
    }

    mysqli_begin_transaction($conn);

    $stmt_u = mysqli_prepare($conn, "UPDATE uzytkownicy SET imie = ?, nazwisko = ? WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_u, 'ssi', $imie, $nazwisko, $id_uzytkownika);

    if (!mysqli_stmt_execute($stmt_u)) {
        $blad = mysqli_stmt_error($stmt_u);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    $stmt_a = mysqli_prepare($conn, "UPDATE user_auth SET rola = ? WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_a, 'si', $rola, $id_uzytkownika);

    if (!mysqli_stmt_execute($stmt_a)) {
        $blad = mysqli_stmt_error($stmt_a);
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => $blad], 500);
    }

    mysqli_commit($conn);
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Dane uzytkownika zostaly zmienione']);
}

// usuwanie konta uzytkownika
elseif ($akcja == 'delete_user') {
    if ($metoda != 'POST') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Uzyj metody POST'], 405);
    }
    if ($zalogowana_rola != 'ADMIN') {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Tylko administrator moze usuwac konta'], 403);
    }

    $dane = pobierz_dane();
    $id_uzytkownika = (int)($dane['id_uzytkownika'] ?? 0);

    if ($id_uzytkownika <= 0 || !czy_istnieje($conn, 'uzytkownicy', 'id_uzytkownika', $id_uzytkownika)) {
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Taki uzytkownik nie istnieje'], 404);
    }

    mysqli_begin_transaction($conn);

    $stmt_a = mysqli_prepare($conn, "DELETE FROM user_auth WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_a, 'i', $id_uzytkownika);
    mysqli_stmt_execute($stmt_a);

    $stmt_u = mysqli_prepare($conn, "DELETE FROM uzytkownicy WHERE id_uzytkownika = ?");
    mysqli_stmt_bind_param($stmt_u, 'i', $id_uzytkownika);

    // jesli uzytkownik ma powiazane zgloszenia to baza zablokuje usuniecie
    if (!mysqli_stmt_execute($stmt_u)) {
        mysqli_rollback($conn);
        odpowiedz(['status' => 'blad', 'wiadomosc' => 'Nie mozna usunac uzytkownika ktory ma powiazane zgloszenia lub komentarze'], 409);
    }

    mysqli_commit($conn);
    odpowiedz(['status' => 'ok', 'wiadomosc' => 'Uzytkownik zostal usuniety']);
}

// gdy ktos poda nieznana nazwe akcji
else {
    odpowiedz(['status' => 'blad', 'wiadomosc' => 'Nieznana akcja'], 404);
}
