# FDSK – DSK Secure File Server

**FDSK** (DSK Secure File Server) — це захищений веб-сервер для локального зберігання та обміну файлами з розмежуванням прав доступу. Проєкт розроблений на PHP і призначений для використання у внутрішніх мережах, де важлива простота, безпека та контроль доступу.

## 🔐 Можливості

* **Ролі доступу:**

  * **Користувач** (пароль: `12345`):

    * Перегляд локальних файлів
    * Завантаження файлів
    * Вихід з облікового запису
  * **Адміністратор** (пароль задається у `inc/config.php`):

    * Усі можливості користувача
    * Завантаження нових файлів
    * Видалення існуючих файлів
    * Зміна паролів користувачів
    * Перегляд та керування анонімними формами

* **Анонімна передача файлів:**

  * Можливість надсилати файли без авторизації через `anon_form.php`
  * Перегляд усіх надісланих анонімних форм у `anon_list.php`

* **Безпека:**

  * Система фільтрації файлів (`global_filter.php`)
  * Блокування IP-адрес та користувачів (`banned.php`, `banned.txt`)
  * Сесії та базова авторизація без використання бази даних

## 📂 Структура

* `index.php` — сторінка входу
* `upload.php` — завантаження файлів (тільки для адміністратора)
* `download.php` — завантаження файлів
* `admin_panel.php` — адмін-панель
* `manage_users.php` — керування обліковими записами
* `anon_form.php` — форма для анонімного завантаження
* `anon_list.php` — список анонімних завантажень
* `banned.php` / `banned.txt` — система блокування
* `global_filter.php` — фільтрація потенційно шкідливих файлів
* `style.css` — стилі інтерфейсу
* `bg.js` — візуальні ефекти (фон та анімації)

## ⚙️ Встановлення

1. **Вимоги:**

   * PHP 8.0 або вище
   * Веб-сервер (Apache, Nginx тощо)
   * Внутрішня або локальна мережа (рекомендовано)

2. **Кроки:**

   * Склонуйте репозиторій:

     ```bash
     git clone https://github.com/Askisan/FDSK.git
     ```
   * Перенесіть файли до веб-каталогу вашого сервера
   * Надайте права на запис/читання, якщо потрібно

3. **Налаштування:**

   * За потреби змініть паролі у відповідних файлах
   * Додайте або змініть IP-адреси в `banned.txt`
   * Налаштуйте правила фільтрації в `global_filter.php`

## 🛡️ Налаштування безпеки (обов’язково)

1. **Пароль адміністратора.** Скопіюйте `inc/config.example.php` у `inc/config.php` і вставте хеш:
   ```bash
   php -r "echo password_hash('ВАШ_НАДІЙНИЙ_ПАРОЛЬ', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   Поки `inc/config.php` немає, вхід адміністратора вимкнено.
2. **Закриття службових каталогів.** `data/`, `users/`, `anon_forms/`, `anon_photos/`, `logs/`, `bans/`, `inc/`
   не повинні бути доступні з браузера. Для Apache це роблять файли `.htaccess` (потрібен `AllowOverride All`).
   Для **nginx** `.htaccess` не працює — додайте у конфіг:
   ```nginx
   location ~ ^/(.*/)?(data|users|anon_forms|anon_photos|logs|bans|inc)(/|$) { deny all; }
   location ~ /\. { deny all; }
   location ~ \.(json|txt|pass|log|iplog|md)$ { deny all; }
   ```
3. Паролі користувачів зберігаються як хеші (`password_hash`). Старі паролі у відкритому вигляді
   автоматично перетворюються на хеш при першому вході.

## 🧪 Як користуватися

* Перейдіть за адресою (наприклад: `http://localhost/FDSK/`)
* Увійдіть з обліковими даними:

  * Користувач: `user` / Пароль: `12345`
  * Адмін: пароль, хеш якого вказано в `inc/config.php`
* Користуйтеся можливостями відповідно до вашої ролі

## 📄 Ліцензія

Цей проєкт поширюється за ліцензією [GNU GPL-3.0](https://www.gnu.org/licenses/gpl-3.0.html). Ви можете вільно використовувати, змінювати та розповсюджувати програму відповідно до умов ліцензії.

---

# FDSK – DSK Secure File Server

**FDSK** (DSK Secure File Server) is a secure local web server for storing and managing files with role-based access control. This PHP-based project is designed for internal or private networks where simplicity, safety, and access control are required.

## 🔐 Features

* **Access Roles:**

  * **User** (password: `12345`):

    * View available files
    * Download files
    * Log out
  * **Administrator** (password set in `inc/config.php`):

    * All user permissions
    * Upload new files
    * Delete existing files
    * Change user and admin passwords
    * View and manage anonymous submissions

* **Anonymous Uploads:**

  * Upload files without logging in via `anon_form.php`
  * View anonymous uploads via `anon_list.php`

* **Security:**

  * File filtering via `global_filter.php`
  * IP/user banning system (`banned.php`, `banned.txt`)
  * Session handling and simple password authentication
  * No database required

## 📂 Project Structure

* `index.php` — login screen
* `upload.php` — upload files (admin only)
* `download.php` — file downloads
* `admin_panel.php` — admin dashboard
* `manage_users.php` — user management
* `anon_form.php` — anonymous upload form
* `anon_list.php` — list of anonymous files
* `banned.php` / `banned.txt` — banned IP list and logic
* `global_filter.php` — file type filtering
* `style.css` — UI styling
* `bg.js` — visual effects for background and transitions

## ⚙️ Installation

1. **Requirements:**

   * PHP 8.0 or newer
   * Web server (e.g., Apache, Nginx)
   * Local or internal network (recommended)

2. **Steps:**

   * Clone the repository:

     ```bash
     git clone https://github.com/Askisan/FDSK.git
     ```
   * Move the contents to your web server’s root directory
   * Ensure proper read/write permissions are set

3. **Configuration:**

   * Update login credentials if needed
   * Edit `banned.txt` to block specific IP addresses
   * Adjust file upload rules in `global_filter.php`

## 🛡️ Security setup (required)

1. **Admin password.** Copy `inc/config.example.php` to `inc/config.php` and paste the hash:
   ```bash
   php -r "echo password_hash('YOUR_STRONG_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   Admin login is disabled until `inc/config.php` exists.
2. **Block service directories.** `data/`, `users/`, `anon_forms/`, `anon_photos/`, `logs/`, `bans/`, `inc/`
   must not be reachable from the browser. On Apache the `.htaccess` files handle this (`AllowOverride All` is required).
   On **nginx** `.htaccess` is ignored — add the `location ... { deny all; }` rules shown in the Ukrainian section above.
3. User passwords are stored as hashes (`password_hash`); legacy plaintext passwords are rehashed on first login.

## 🧪 Usage

* Open your browser and go to `http://localhost/FDSK/` (or your server address)
* Log in using the provided credentials:

  * User: `user` / Password: `12345`
  * Admin: the password whose hash is set in `inc/config.php`
* Use the interface according to your role to manage or access files

## 📄 License

This project is licensed under the [GNU GPL-3.0](https://www.gnu.org/licenses/gpl-3.0.html). You are free to use, modify, and distribute the software in compliance with the license terms.
