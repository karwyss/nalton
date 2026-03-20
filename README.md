# Nalton Wadowice – Instrukcja wdrożenia
## Formularz kontaktowy + MySQL + Panel admina

---

## 📁 Struktura plików

```
nalton-backend/
├── index.html          ← strona główna (skopiuj tu plik ze strony)
├── submit.php          ← obsługa formularza (backend)
├── config.php          ← konfiguracja DB i maila
├── schema.sql          ← schemat bazy danych (uruchom raz)
├── .htaccess           ← bezpieczeństwo i cache
└── admin/
    ├── index.php       ← panel zarządzania zapytaniami
    └── export.php      ← eksport do CSV
```

---

## 🖥️ LOKALNIE (XAMPP) – krok po kroku

### 1. Zainstaluj XAMPP
- Pobierz: https://www.apachefriends.org/
- Zainstaluj, uruchom **Apache** i **MySQL** z panelu XAMPP Control Panel

### 2. Skopiuj pliki projektu
```
C:\xampp\htdocs\nalton-backend\
```
Wklej tu wszystkie pliki z tego folderu **włącznie z index.html**.

### 3. Utwórz bazę danych
1. Otwórz: http://localhost/phpmyadmin
2. Kliknij „Nowa" (lewy panel)
3. Nazwa bazy: `nalton_db`
4. Kodowanie: `utf8mb4_unicode_ci`
5. Kliknij „Utwórz"
6. Wybierz bazę → zakładka **SQL**
7. Wklej zawartość pliku `schema.sql` → kliknij „Wykonaj"

### 4. Sprawdź config.php
Plik `config.php` jest domyślnie ustawiony na lokalne XAMPP:
```php
define('ENV', 'local');
// DB_HOST = localhost, DB_NAME = nalton_db, DB_USER = root, DB_PASS = ''
```
Nie musisz nic zmieniać dla XAMPP z domyślnymi ustawieniami.

### 5. Uruchom stronę
- Otwórz: http://localhost/nalton-backend/
- Wypełnij formularz – pojawi się komunikat sukcesu
- Sprawdź bazę: http://localhost/phpmyadmin → tabela `zapytania`

### 6. Panel admina
- URL: http://localhost/nalton-backend/admin/
- Login: `admin`
- Hasło: `nalton2025`
- **Zmień hasło** w pliku `admin/index.php` (linia `ADMIN_PASS`) przed wdrożeniem!

---

## 🌐 HOSTINGER – wdrożenie produkcyjne

### 1. Utwórz bazę MySQL w hPanel
1. Zaloguj się do Hostinger → hPanel
2. Sekcja **Bazy danych → Zarządzanie bazami danych MySQL**
3. Kliknij „Utwórz bazę danych"
4. Zanotuj:
   - Nazwa bazy: np. `u123456789_nalton`
   - Nazwa użytkownika: np. `u123456789_nalton_user`
   - Hasło (ustaw silne!)

### 2. Wgraj schemat bazy
1. hPanel → Bazy danych → **phpMyAdmin**
2. Wybierz swoją bazę
3. Zakładka SQL → wklej zawartość `schema.sql` → Wykonaj

### 3. Zaktualizuj config.php
```php
define('ENV', 'production');

// W bloku production:
define('DB_NAME', 'u123456789_nalton');      // ← Twoja baza
define('DB_USER', 'u123456789_nalton_user'); // ← Twój użytkownik
define('DB_PASS', 'TwojeHasloMySQL');        // ← Twoje hasło

define('MAIL_TO', 'twoj@email.pl');          // ← E-mail powiadomień
define('ALLOWED_ORIGIN', 'https://nalton-wadowice.pl'); // ← Twoja domena
```

### 4. Wgraj pliki przez File Manager lub FTP
1. hPanel → File Manager → `public_html`
2. Wgraj wszystkie pliki projektu do `public_html/`
   - lub do podkatalogu jeśli strona jest w subfolderze

### 5. Sprawdź uprawnienia plików
```
config.php  → 640 (odczyt tylko przez właściciela)
submit.php  → 644
admin/      → 750
.htaccess   → 644
```
W hPanel File Manager: prawy klik → Change Permissions

### 6. Zaktualizuj URL submit.php w index.html
W pliku `index.html` znajdź w sekcji JS:
```javascript
const resp = await fetch(form.action || '/', {
```
I zmień atrybut `action` formularza na:
```html
<form id="contactForm" action="/submit.php" ...>
```

### 7. Konfiguracja e-mail (Hostinger)
Hostinger blokuje standardową funkcję `mail()` PHP.
Zalecane: użyj **PHPMailer przez SMTP**.

W `submit.php` znajdź zakomentowany blok `PHPMailer` i:
1. Przez SSH/terminal w katalogu projektu:
   ```bash
   composer require phpmailer/phpmailer
   ```
   Lub pobierz ręcznie: https://github.com/PHPMailer/PHPMailer
2. Odkomentuj blok PHPMailer w `submit.php`
3. Uzupełnij dane SMTP z hPanel → Email → Ustawienia SMTP:
   - Host: `smtp.hostinger.com`
   - Port: `587`
   - User: Twój adres e-mail na domenie
   - Pass: Hasło do skrzynki

---

## 🔒 Bezpieczeństwo – checklist przed wdrożeniem

- [ ] Zmień hasło admina w `admin/index.php` (linia `ADMIN_PASS`)
- [ ] Ustaw `ENV = 'production'` w `config.php`
- [ ] Uzupełnij prawdziwe dane DB w `config.php`
- [ ] Uzupełnij `MAIL_TO` i `ALLOWED_ORIGIN`
- [ ] Ustaw prawa dostępu do plików (640 dla config.php)
- [ ] Dodaj HTTPS (darmowy certyfikat SSL w hPanel)
- [ ] Zmień `action` formularza w index.html na `/submit.php`

---

## 📊 Podpięcie Google Analytics / Google Ads

W pliku `index.html` znajdź sekcję `TRACKING & ANALYTICS`:
1. Zastąp `G-XXXXXXXXXX` swoim ID z Google Analytics 4
2. Zastąp `AW-XXXXXXXXX` swoim ID Google Ads
3. Zastąp `GTM-XXXXXXX` swoim ID Google Tag Manager
4. Odkomentuj odpowiednie bloki `<script>`

---

## 🆘 Typowe problemy

| Problem | Rozwiązanie |
|---|---|
| `Connection refused` na XAMPP | Uruchom MySQL w XAMPP Control Panel |
| `Access denied for user 'root'` | Sprawdź hasło w config.php (lokalnie puste) |
| Formularz nie wysyła | Sprawdź czy `action="/submit.php"` w HTML |
| Mail nie dochodzi na Hostinger | Użyj PHPMailer/SMTP zamiast `mail()` |
| Biała strona PHP | Włącz `display_errors` lub sprawdź logi w hPanel |
