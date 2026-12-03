# ADET Final Project API

The PHP API for the [ADET Final Project Template](https://github.com/gebeOCC/adet-final-project-template) (the React Native / Expo app). It handles login, register, logout and "who is logged in", using **mysqli** and a MySQL database in XAMPP.

```
Expo app (phone)  --fetch-->  this PHP API (XAMPP htdocs)  --mysqli-->  MySQL database
```

This repo and the Expo app are **two separate projects**:
- **This API** goes inside `C:\xampp\htdocs\` (Apache only runs PHP from there).
- **The Expo app** goes anywhere else on your PC, and runs with `npx expo start`.

---

## Setup

### 1. Clone into `htdocs`

```powershell
git clone https://github.com/gebeOCC/adet-final-project-api.git "C:\xampp\htdocs\Student profiling"
```

The folder name becomes part of the address: `http://<your-pc-ip>/Student%20profiling/api/`. (`%20` is how a space is written in a web address.)

### 2. Start XAMPP

Open the XAMPP Control Panel and start **Apache** and **MySQL**.

### 3. Create the database

1. Open http://localhost/phpmyadmin
2. Click **Import**, choose `student_profiling.sql`, and click **Import**.

This creates the `student_profiling` database with 5 sample students. **All of them use the password `password123`.**

| Username | Name | Course |
|---|---|---|
| `juan` | Juan Dela Cruz | BSIT 2-A |
| `maria` | Maria Santos | BSCS 3-B |
| `angela` | Angela Reyes | BSIT 1-C |
| `mark` | Mark Villanueva | BSCS 4-A |
| `kristine` | Kristine Bautista | BSIS 2-B |

### 4. Check that it works

Open http://localhost/Student%20profiling/api/me.php. You should see:

```json
{"success":false,"message":"Not logged in"}
```

That means the API works. You're just not logged in from a browser.

Now set up the [Expo app](https://github.com/gebeOCC/adet-final-project-template) and put your PC's IP address in its `src/config.ts`.

---

## Files

```
Student profiling\
├── student_profiling.sql    ← creates the database, tables and 5 sample students
└── api\
    ├── db.php               ← database connection + helpers (currentUser, respond, ...)
    ├── mobile_login.php     ← login: checks the password, gives back a token
    ├── mobile_register.php  ← creates a new account (hashes the password)
    ├── me.php               ← "who is logged in?" (needs the token)
    ├── logout.php           ← deletes the token of this device
    └── .htaccess            ← lets PHP read the Authorization header
```

## Endpoints

| File | Method | Send | Gets back |
|---|---|---|---|
| `mobile_login.php` | POST | `{ "username", "password" }` (username **or** email) | `{ "success": true, "token": "..." }` |
| `mobile_register.php` | POST | `{ "username", "email", "password" }` | `{ "success": true, "message": "Account created..." }` |
| `me.php` | GET | header `Authorization: Bearer <token>` | `{ "success": true, "profile": { ... } }` |
| `logout.php` | POST | header `Authorization: Bearer <token>` | `{ "success": true }` |

When something is wrong you get `"success": false` and a `"message"`, with a status code: **401** (wrong password or not logged in), **409** (username or email taken), **422** (missing or invalid input).

---

## How the token works

PHP sessions (`$_SESSION`) use browser cookies, which don't work reliably in a phone app. So this API uses **tokens**:

1. `mobile_login.php` checks the password with `password_verify()`, makes a random token, saves its **hash** in the `user_tokens` table, and sends the token to the app.
2. The app saves the token and sends it with every request: `Authorization: Bearer <token>`.
3. `currentUser($conn)` in `db.php` hashes that token, looks it up in `user_tokens`, and returns the logged-in user (or `null`).
4. `logout.php` deletes that one token, so only this device is logged out.

Tokens expire after **30 days**. Several devices can be logged in at the same time.

### Making your own endpoint for logged-in users

```php
<?php
require __DIR__ . '/db.php';

$user = currentUser($conn);           // 1. who is asking?
if (!$user) {
    respond(401, ['success' => false, 'message' => 'Not logged in']);
}

// 2. Only get THIS user's data, using $user['id'] (never an id sent by the app)
$stmt = $conn->prepare('SELECT subject, grade FROM grades WHERE user_id = ?');
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$grades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

respond(200, ['success' => true, 'grades' => $grades]);
```

> ⚠️ Use `$user['id']` from the token, **not** a user id the app sends. Otherwise anyone could change the id and see another student's data.

Always use **prepared statements** (`prepare` + `bind_param`) when a query uses input from the app.

---

## Using your own database

`student_profiling` is only a **sample**. For your project:

1. **Set your database name** in `api/db.php`:
   ```php
   $conn = new mysqli('localhost', 'root', '', 'your_database_name');
   ```
2. **Add the `user_tokens` table (required).** Without it, login fails with *"The user_tokens table is missing"*. Point `user_id` at your login table's id:
   ```sql
   CREATE TABLE user_tokens (
     id          INT AUTO_INCREMENT PRIMARY KEY,
     user_id     INT NOT NULL,
     token_hash  CHAR(64) NOT NULL UNIQUE,
     expires_at  TIMESTAMP NOT NULL,
     FOREIGN KEY (user_id) REFERENCES your_login_table(your_id_column) ON DELETE CASCADE
   );
   ```
3. **If your login table isn't `users`**, change the queries in `mobile_login.php`, `mobile_register.php` and `currentUser()` in `db.php`. Use `AS id` and `AS password` so the rest of the code keeps working:
   ```php
   $stmt = $conn->prepare('SELECT account_id AS id, pass AS password FROM accounts WHERE email = ?');
   ```
4. **Change the profile query** in `getStudentProfile()` in `db.php` to your own profile table.
5. **Passwords must be hashed** with `password_hash()`. Plain-text passwords (like `12345`) always fail login. Use `mobile_register.php` to create accounts.

The [Expo app's README](https://github.com/gebeOCC/adet-final-project-template#using-your-own-database) explains each step in more detail.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| 404 Not Found | Is the folder inside `C:\xampp\htdocs\`? Does the folder name match the address? |
| "Database connection failed" | Is MySQL running? Is the database name in `api/db.php` correct? |
| "The user_tokens table is missing" | Create it (see [Using your own database](#using-your-own-database)). |
| "Invalid username or password" | Wrong password, or the password in the database isn't hashed. |
| `me.php` always says "Not logged in" | Check that `.htaccess` is in `api/`, and that the app sends `Authorization: Bearer <token>`. |
| Phone can't connect, PC can | Allow **Apache HTTP Server** in Windows Defender Firewall for **Private networks**. Phone and PC must be on the same Wi-Fi. |
