# Pewniaczki v4 — wersja XAMPP, instalacja jednym kliknięciem

**Wersja edukacyjna: wydarzenia sportowe, prywatne notatki, konta i panel administratora.** Zestawienie zawiera **fikcyjne wskaźniki DEMO** – bez kursów bukmacherskich, zakładów i odsyłaczy do obstawiania.

## Najważniejsze: uruchomienie na NOWYM komputerze Windows

1. Zainstaluj XAMPP (Apache Friends). Nie potrzebujesz Node.js, npm, Prisma ani Visual Studio Code do samego uruchomienia.
2. Otwórz **XAMPP Control Panel** i kliknij **Start** przy **MySQL**. Apache może działać, ale nie jest wymagany przez uruchamiany osobno lokalny serwer PHP.
3. Rozpakuj cały projekt ZIP w dowolnym folderze (np. `Pulpit\Pewniaczki_v4`).
4. Kliknij dwa razy **`START_PEWNIACZKI.bat`**. Poczekaj aż pojawi się komunikat `GOTOWE`.
5. Przeglądarka otworzy aplikację: **http://127.0.0.1:8088**. Jeśli nie, wpisz adres ręcznie.
6. Zaloguj się jako **admin**. Hasło pierwszego logowania odczytaj z **`private\ADMIN_PIERWSZE_LOGOWANIE.txt`**. Jest losowo tworzone tylko podczas pierwszej instalacji; nie ma stałego hasła w kodzie.

**Nie otwieraj pliku `public/index.html` przez dwuklik!** Formularz jest połączony z API i wymaga uruchomionego serwera.

### Co robi przy pierwszym uruchomieniu

- znajduje `php.exe` z XAMPP;
- łączy się z lokalnym MySQL na `127.0.0.1:3306` (domyślne XAMPP: root bez hasła);
- automatycznie tworzy bazę `pewniaczki_school_v4` oraz konto MySQL `pewniaczki_v4_app` z losowym hasłem;
- wprowadza migrację `database/migrations/001_init.sql` (8 tabel aplikacji + `schema_migrations`);
- dodaje 2 dyscypliny, 3 ligi, 18 drużyn i 9 wydarzeń testowych;
- tworzy konto administratora z bezpiecznie zahashowanym, losowym hasłem;
- uruchamia PHP REST API i interfejs pod jednym lokalnym adresem.

**Kolejne uruchomienia nie kasują danych i nie zmieniają hasła admina.** Nie importuj starego pliku SQL v2 – powtórzyłby problemy migracji.

## Jeśli XAMPP MySQL `root` ma hasło

W domyślnym, świeżym XAMPP konto root jest zazwyczaj bez hasła. Jeśli własnoręcznie nadałeś hasło, uruchom projekt z wiersza poleceń CMD w jego katalogu:

```bat
set "MYSQL_ROOT_PASSWORD=twoje_tajne_haslo"
START_PEWNIACZKI.bat
```

Ta zmienna jest potrzebna wyłącznie podczas **pierwszego** tworzenia bazy. Przy kolejnych startach używane jest odrębne konto aplikacji. Nie udostępniaj hasła ani pliku `private/config.local.php`.

Jeśli XAMPP jest w niestandardowym folderze, uruchom z CMD:

```bat
set "XAMPP_PHP=D:\narzedzia\xampp\php\php.exe"
START_PEWNIACZKI.bat
```

## Struktura projektu

- `public/` – HTML, CSS, JavaScript i router HTTP (frontend).
- `private/api.php` – REST API (logowanie, rejestracja, wydarzenia, zapisane, admin, synchronizacja).
- `private/common.php` – połączenie MySQL, sesje, funkcje API.
- `tools/setup.php` – tworzenie bazy, migracje i dane pokazowe.
- `tools/backup.php` – eksport kopii bazy.
- `database/migrations/001_init.sql` – deklaracja całej struktury i relacji.
- `START_PEWNIACZKI.bat` – automatyczne przygotowanie i uruchomienie.
- `EKSPORT_BAZY.bat` – opcjonalna kopia zapasowa SQL w `backup/`.

## REST API

| Metoda | Ścieżka | Działanie |
|---|---|---|
| GET | `/api/health` | Stan aplikacji i MySQL |
| POST | `/api/auth/register` | Rejestracja i zapis hasha |
| POST | `/api/auth/login` | Logowanie i sesja |
| GET | `/api/auth/me` | Zalogowane konto |
| POST | `/api/auth/logout` | Wylogowanie |
| GET | `/api/sports` | Lista dyscyplin |
| GET | `/api/leagues` | Lista lig |
| GET | `/api/events` | Lista wydarzeń z filtrami |
| GET | `/api/favorites` | Zapisane mecze użytkownika |
| POST | `/api/favorites` | Dodawanie zapisanego meczu |
| PUT | `/api/favorites/{id}` | Edycja notatki |
| DELETE | `/api/favorites/{id}` | Usunięcie zapisanego meczu |
| GET | `/api/admin/users` | Lista użytkowników (admin) |
| PATCH | `/api/admin/users/{id}/status` | Blokowanie / odblokowywanie (admin) |
| POST | `/api/admin/sync` | Opcjonalna synchronizacja terminarza przez TheSportsDB (admin) |

Rejestracja, CRUD i panel admina działają lokalnie bez dostępu do internetu. Synchronizacja z TheSportsDB jest **opcjonalna**, limitowana do 7 sekund. Backend sprawdza dane przychodzące, a w przypadku awarii serwisu zewnętrznego pozostawia dane testowe bez zmian.

## Bezpieczeństwo

- Domyślnie nasłuchuje **wyłącznie `127.0.0.1`**, nie udostępnia kont w sieci lokalnej.
- Baza używa dedykowanego konta, a nie konta root aplikacji.
- Hasła w `users.password_hash` powstają przez PHP `password_hash`.
- Sesje mają tokeny generowane kryptograficznie, a w MySQL jest tylko SHA-256 tokenu; ciasteczko jest HttpOnly, SameSite=Strict.
- `private/`, `database/` i `tools/` są **poza katalogiem publicznym** serwera.
- Hasła lokalne i kopie bazy nie powinny trafiać do publicznego repozytorium ani być przesyłane innym osobom.
- Projekt ma charakter szkolny, nie jest systemem wdrożonym do Internetu.

## Jeśli pojawia się błąd

- **Brak `php.exe`** → zainstaluj XAMPP lub ustaw `XAMPP_PHP`.
- **MySQL connection refused** → uruchom MySQL w XAMPP, sprawdź port 3306.
- **Access denied** → lokalny root ma hasło; użyj `MYSQL_ROOT_PASSWORD` przed pierwszym startem.
- **Nie można otworzyć strony** → sprawdź, czy port 8088 nie jest zajęty i czy okno serwera PHP nadal działa.
- **Nie możesz się zalogować** → odczytaj plik `private/ADMIN_PIERWSZE_LOGOWANIE.txt` i użyj hasła z tej konkretnej instalacji albo zarejestruj osobne konto.
- **Błąd sieciowy w formularzu** → nie otwieraj pliku HTML osobno; używaj adresu `http://127.0.0.1:8088` uruchomionego przez BAT.

**Migracje v2 z błędem P3009 nie są tutaj używane.** Baza v4 ma nową nazwę, więc dotychczasowa baza `pewniaczki` pozostaje nietknięta.

### Testy przed prezentacją

1. `http://127.0.0.1:8088/api/health` → `ok: true` i `db: connected`.
2. Zarejestruj użytkownika, wyloguj się i zaloguj ponownie.
3. Zapisz mecz, dodaj notatkę i sprawdź ją po odświeżeniu strony.
4. Zaloguj się jako admin, przejdź do panelu i sprawdź zarządzanie kontami.
5. Uruchom ponownie skrypt BAT — konta i notatki pozostaną w bazie.
