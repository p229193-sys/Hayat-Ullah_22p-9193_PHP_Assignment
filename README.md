# Book Request Management System

> A full-stack PHP/MySQL web application with multi-role access control.

## Tech Stack
- **Backend**: PHP 8+ (Core, no frameworks)
- **Database**: MySQL via PDO (prepared statements)
- **Frontend**: Vanilla HTML/CSS/JavaScript
- **Server**: XAMPP / WAMP (Apache + MySQL)

---

## Quick Setup

### 1. Copy project
Place the `web assignment/` folder inside:
```
C:\xampp\htdocs\
```

### 2. Import the database
- Open **phpMyAdmin** → `http://localhost/phpmyadmin`
- Create database **`book_request_system`** (or let the SQL do it)
- Import: `database/book_request_system.sql`

### 3. Set your API key
Open `config/config.php` and replace:
```php
define('GOOGLE_BOOKS_API_KEY', 'YOUR_GOOGLE_BOOKS_API_KEY_HERE');
```
Get a free key at: https://console.developers.google.com/

### 4. Seed passwords
Open in browser once:
```
http://localhost/web assignment/setup/seed_passwords.php
```
Then **delete** `setup/seed_passwords.php`.

### 5. Run the app
```
http://localhost/web assignment/
```

---

## Default Credentials (after seeding)

| Role        | Email                          | Password       |
|-------------|--------------------------------|----------------|
| Super Admin | superadmin@bookrequest.com     | SuperAdmin@123 |
| Admin       | admin@bookrequest.com          | Admin@123      |

---

## Project Structure

```
web assignment/
├── .htaccess                   # Apache security config
├── index.php                   # Login page
├── register.php                # User registration
├── logout.php                  # Session destroyer
│
├── config/
│   ├── config.php              # App constants (DB, API key, etc.)
│   └── db.php                  # PDO singleton getDB()
│
├── includes/
│   ├── session.php             # Session bootstrap & hardening
│   ├── auth.php                # Login/logout/role guards
│   ├── helpers.php             # XSS escape, flash, CSRF, pagination
│   ├── header.php              # Shared HTML header + nav
│   └── footer.php              # Shared HTML footer
│
├── user/
│   ├── dashboard.php           # User home — stats + recent requests
│   ├── books.php               # Browse/fetch books from Google API
│   └── requests.php            # All requests (filterable, paginated)
│
├── admin/
│   └── dashboard.php           # Admin home — read-only overview
│
├── superadmin/
│   ├── dashboard.php           # Super admin home — full stats
│   ├── requests.php            # Manage all requests (update/delete)
│   ├── users.php               # Manage users (delete/reset pw/deactivate)
│   └── admins.php              # Manage admin accounts (add/delete)
│
├── api/
│   ├── fetch_books.php         # Google Books API proxy (quota-checked)
│   ├── submit_request.php      # Submit a book request
│   └── cancel_request.php      # Cancel a pending request
│
├── assets/
│   ├── css/style.css           # Global dark-mode stylesheet
│   ├── js/main.js              # Global JavaScript
│   └── images/no-cover.png    # Placeholder book cover
│
├── database/
│   └── book_request_system.sql # Full schema + seed data
│
├── setup/
│   └── seed_passwords.php      # One-time password setup (delete after use)
│
└── logs/                       # Error log directory (auto-created by PHP)
```

---

## Security Features
- ✅ PDO prepared statements (no SQL injection)
- ✅ `password_hash()` / `password_verify()` (bcrypt, cost=12)
- ✅ `htmlspecialchars()` on all output (XSS prevention)
- ✅ CSRF token on every form
- ✅ Role-based access control (requireUser / requireAdmin / requireSuperAdmin)
- ✅ Session hardening (httpOnly, SameSite=Strict, inactivity timeout)
- ✅ Directory listing disabled (.htaccess)
- ✅ Sensitive folders blocked from public access

## Role Capabilities

| Feature                    | User | Admin | Super Admin |
|----------------------------|------|-------|-------------|
| Register/Login             | ✅   | ✅    | ✅          |
| Fetch books from API       | ✅   | ❌    | ❌          |
| Submit book request        | ✅   | ❌    | ❌          |
| Cancel own pending request | ✅   | ❌    | ❌          |
| View all requests          | ❌   | ✅    | ✅          |
| Update request status      | ❌   | ❌    | ✅          |
| Delete requests            | ❌   | ❌    | ✅          |
| Manage users               | ❌   | ❌    | ✅          |
| Add/delete admins          | ❌   | ❌    | ✅          |
