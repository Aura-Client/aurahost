# AuraHost – Your server. Your control.

Platforma sprzedaży hostingu Minecraft (PHP 8.3, MySQL, Pterodactyl, Stripe).

## Uruchomienie
1. `composer install`
2. Utwórz bazę i zaimportuj kolejno `database/migrations/001_schema.sql` oraz `database/migrations/002_wallet.sql` (portfel i kategorie pakietów).
3. `cp .env.example .env` i uzupełnij (baza, Pterodactyl, Stripe)
4. Docroot serwera WWW ustaw na katalog `public/` (zalecane). Katalogi `app/`, `storage/`, `database/`, `vendor/`, `.env` muszą być poza docroot.
   Jeśli docroot = katalog główny projektu, działa `.htaccess` (Apache).
5. Administrator: `php database/seeders/make_admin.php mail@domena.pl 'HasloMin10Znakow' 'Nazwa'`
6. Cron co 5 min: `php database/cron.php` (zawieszanie wygasłych serwerów, ponawianie nieudanych realizacji)
7. Stripe: webhook na `https://TWOJA-DOMENA/api/stripe/webhook.php`, zdarzenia:
   `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`
8. Zaloguj się jako admin → `Panel admina → Pakiety` i dodaj pakiety (strona główna pobiera je z bazy).

## Pterodactyl – wymagane ustawienia
- `PTERO_APP_KEY` – klucz Application API (uprawnienia: users, servers, nodes, allocations, nests/eggs – odczyt/zapis).
- `PTERO_CLIENT_KEY` – klucz Client API konta **administratora** Pterodactyla. AuraHost sam sprawdza właściciela serwera w swojej bazie przy każdej operacji.
- `PTERO_EGG_*` – ID eggów dla oferowanych typów oprogramowania. Puste = oprogramowanie niedostępne przy zamówieniu.
- Nazwy zmiennych wersji w eggu: `MINECRAFT_VERSION`, `VANILLA_VERSION` lub `MC_VERSION` (inne egg-i wymagają dopasowania w `app/services/Provisioner.php`).
- Konsola i wysyłanie plików łączą się z przeglądarki bezpośrednio z Wings: w `config.yml` Wings dodaj domenę AuraHost do `allowed_origins`.

## Stan funkcji
Aktywne: rejestracja/logowanie/reset hasła/weryfikacja e-mail, dashboard, lista serwerów, konsola WebSocket, menedżer plików z edytorem, START/STOP/RESTART/KILL, statystyki i wykres, backupy, bazy danych, zmiana nazwy, tickety, zamówienia, Stripe Checkout + webhook, automatyczne tworzenie serwera, portfel (doładowania Stripe, historia operacji, zakupy z salda), kategorie pakietów, panel admina (klienci, serwery, pakiety, kody, zamówienia, tickety, infrastruktura).
W trakcie wdrażania (oznaczone w UI jako nieaktywne): zmiana oprogramowania/wersji na istniejącym serwerze, harmonogramy, użytkownicy serwera, zakładka Sieć.
Nie ma: automatycznego odnawiania (płatność jest jednorazowa na 30 dni), faktur PDF (tabela `invoices` czeka), kopii zapasowych bazy AuraHost (użyj mysqldump w cronie).

## Uwaga
Kod nie był uruchamiany na prawdziwym Pterodactylu ani Stripe. Przetestuj najpierw na środowisku testowym (Stripe test mode + `stripe listen`).
