# Історія змін / Changelog

## 2.1.0

- **Ролі (групи)** з назвою та кольором, як у Discord; людині можна видати кілька ролей. / **Roles (groups)** with a name and color, like Discord; a person can have several roles.
- Доступ до папок видається ролям. / Folder access is granted to roles.
- Ролі обираються під час створення облікового запису, у картці користувача (+ / ×) і на сторінці ролі. / Roles are picked when creating an account, on the user card (+ / ×) and on the role page.
- Фільтр користувачів за роллю; ролі в команді модератора та в меню користувача. / Filter users by role; roles in the moderator's team and the user menu.
- **Майстер оновлення `upd.php`**: замініть файли, увійдіть адміністратором, відкрийте `/upd`. / **Update wizard `upd.php`**: replace the files, sign in as administrator, open `/upd`.
- Виправлено: після бездіяльності адміністратор повторно входить паролем і 2FA (раніше сайт просив FIDO-ключ). / Fixed: after inactivity the administrator signs in again with password and 2FA (previously the site asked for a FIDO key).
- Обмеження частоти запитів входу за ключем. / Rate limit for FIDO sign-in requests.

## 2.0.0

- Повна переробка: вхід FIDO2, адміністратор із 2FA, заявки, шифрування, контроль завантажень, дві мови. / Complete rewrite: FIDO2 sign-in, administrator with 2FA, applications, encryption, download control, two languages.
