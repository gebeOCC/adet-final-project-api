# ADET Final Project API

The PHP API for the [ADET Final Project Template](https://github.com/gebeOCC/adet-final-project-template) (the React Native / Expo app). It handles login, register, logout and "who is logged in", using **mysqli** and a MySQL database in XAMPP.

```
Expo app (phone)  --fetch-->  this PHP API (XAMPP htdocs)  --mysqli-->  MySQL database
```

The app **cannot** connect to MySQL directly. It always goes through these PHP files.

This repo and the Expo app are **two separate projects**:
- **This API** goes inside `C:\xampp\htdocs\`, because Apache only runs PHP from there.
- **The [Expo app](https://github.com/gebeOCC/adet-final-project-template)** goes anywhere else on your PC, and runs with `npx expo start`.

---

## Setup

### 1. Clone into `htdocs`

```powershell
git clone https://github.com/gebeOCC/adet-final-project-api.git "C:\xampp\htdocs\Student profiling"
```

(No git? Click **Code → Download ZIP** on this page, extract it, and rename the folder to `Student profiling` inside `C:\xampp\htdocs\`.)

The folder name becomes part of the address: `http://<your-pc-ip>/Student%20profiling/api/`. (`%20` is how a space is written in a web address.)

### 2. Start XAMPP

Open the XAMPP Control Panel and start **Apache** and **MySQL**.

### 3. Create the sample database

1. Open http://localhost/phpmyadmin
2. Click **Import**, choose `student_profiling.sql`, and click **Import**.

This creates the `student_profiling` database with 5 sample students. **All of them use the password `password123`**, and you can log in with the username **or** the email.

| Username | Email | Name | Course |
|---|---|---|---|
| `juan` | juan@example.com | Juan Dela Cruz | BSIT 2-A |
| `maria` | maria@example.com | Maria Santos | BSCS 3-B |
| `angela` | angela@example.com | Angela Reyes | BSIT 1-C |
| `mark` | mark@example.com | Mark Villanueva | BSCS 4-A |
| `kristine` | kristine@example.com | Kristine Bautista | BSIS 2-B |

> 💡 This database is **only a sample** so you can try the app right away. For your project, see [Using your own database](#using-your-own-database).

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

Every PHP file starts with `require __DIR__ . '/db.php';`, so it can use `$conn` and the helper functions:

| Helper (in `db.php`) | What it does |
|---|---|
| `jsonInput()` | Reads the JSON the app sent, as an array. |
| `respond($status, $body)` | Sends JSON back to the app and stops. |
| `currentUser($conn)` | Returns the logged-in user from the token, or `null`. |
| `queryFailed($conn, $where)` | Stops with a readable error when a query fails, saying where. |
| `getStudentProfile($conn, $userId)` | Loads the student profile (sample database). |

## Endpoints

| File | Method | Send | Gets back |
|---|---|---|---|
| `mobile_login.php` | POST | `{ "username", "password" }` (username **or** email) | `{ "success": true, "token": "..." }` |
| `mobile_register.php` | POST | `{ "username", "email", "password" }` | `{ "success": true, "message": "Account created..." }` |
| `me.php` | GET | header `Authorization: Bearer <token>` | `{ "success": true, "profile": { ... } }` |
| `logout.php` | POST | header `Authorization: Bearer <token>` | `{ "success": true }` |

When something is wrong you get `"success": false` and a `"message"`, with a status code:

| Code | Meaning |
|---|---|
| **401** | Wrong password, or not logged in (token missing, wrong or expired) |
| **409** | Username or email is already taken |
| **422** | Missing or invalid input |
| **500** | Server problem, e.g. database not running or a query failed |

---

## How the token works

After login, PHP doesn't remember the user by itself. **Every request is new.** So the app sends a **token** with each request, and the API looks it up to know who is asking.

1. `mobile_login.php` checks the password with `password_verify()`, makes a random token, saves its **hash** in the `user_tokens` table, and sends the token to the app.
2. The app saves the token and sends it with every request: `Authorization: Bearer <token>`.
3. `currentUser($conn)` in `db.php` hashes that token, looks it up in `user_tokens`, and returns the logged-in user (or `null`).
4. `logout.php` deletes that one token, so only this device is logged out.

You can watch it happen: log in, open `user_tokens` in phpMyAdmin and a new row appears. Press Logout and the row disappears.

### Why not just use `$_SESSION`?

PHP sessions use browser cookies, and those don't work reliably in a phone app. With tokens:

- **Several devices can be logged in at once.** A phone and a tablet each get their own token.
- **Logout only affects one device.** Only that device's row is deleted.
- **Logins expire.** A token stops working after **30 days** (`expires_at`).
- **Leaked tokens can't be used.** The table stores a **hash** of the token, not the token itself.

### Login, step by step (`mobile_login.php`)

The important part of the file (the error checks are left out to keep it short):

```php
// 1. Find the user (by username or email). Prepared statement = safe from SQL injection.
$stmt = $conn->prepare('SELECT id, password FROM users WHERE username = ? OR email = ?');
$stmt->bind_param('ss', $username, $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// 2. Check the password against the saved hash
if (!$user || !password_verify($password, $user['password'])) {
    respond(401, ['success' => false, 'message' => 'Invalid username or password']);
}

// 3. Make a random token (64 characters) for this login
$token = bin2hex(random_bytes(32));

// 4. Save only its HASH in user_tokens, valid for 30 days
$hash = hash('sha256', $token);
$stmt = $conn->prepare(
    'INSERT INTO user_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
);
$stmt->bind_param('is', $user['id'], $hash);
$stmt->execute();

// 5. Give the real token to the app. It gets the profile later from me.php.
respond(200, ['success' => true, 'token' => $token]);
```

Login only gives back the token, so `mobile_login.php` doesn't need to know about your profile table.

### Finding who is logged in (`currentUser()` in `db.php`)

```php
function currentUser($conn) {
    $token = bearerToken();          // reads "Authorization: Bearer <token>"
    if (!$token) return null;

    // Hash it the same way mobile_login.php did, then look it up
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare(
        'SELECT u.id, u.username, u.email, t.id AS token_id
         FROM user_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW()'
    );
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();   // the user, or null
}
```

`.htaccess` makes sure Apache passes the `Authorization` header to PHP:

```
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

### Making your own endpoint for logged-in users

Every endpoint that needs to know **who** is asking follows the same pattern. For example, `api/my-grades.php`:

```php
<?php
require __DIR__ . '/db.php';

$user = currentUser($conn);           // 1. who is asking?
if (!$user) {
    respond(401, ['success' => false, 'message' => 'Not logged in']);
}

// 2. Only get THIS user's data, using $user['id'] (never an id sent by the app)
$stmt = $conn->prepare('SELECT subject, grade FROM grades WHERE user_id = ?');
if (!$stmt) queryFailed($conn, 'my-grades.php');
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$grades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

respond(200, ['success' => true, 'grades' => $grades]);
```

> ⚠️ Use `$user['id']` from the token, **not** a user id the app sends. Otherwise anyone could change the id and see another student's data.

Always use **prepared statements** (`prepare` + `bind_param`) when a query uses input from the app.

---

## Creating accounts

### Register (`mobile_register.php`)

The app sends `{ "username", "email", "password" }`. The file:

1. checks the input (required fields, valid email, password at least 6 characters, lengths that fit the columns),
2. makes sure the username and email are not taken yet (**409** if they are),
3. hashes the password with `password_hash()`. **Never save the plain password.**
4. saves the new row in `users`.

```php
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare('INSERT INTO users (username, email, password) VALUES (?, ?, ?)');
$stmt->bind_param('sss', $username, $email, $hash);
```

This sample only creates the **login** (the `users` row). A new account has no row in `students` yet, so the app's Profile tab shows "No profile yet". In your project, you can also take profile details on register and `INSERT` them into your profile table, using the new id from `$conn->insert_id`.

The Expo README shows [how to call it from the app](https://github.com/gebeOCC/adet-final-project-template#a-register-screen).

### Adding a user by hand in phpMyAdmin

Passwords must be hashed. Make a file `api/hash.php`:

```php
<?php echo password_hash('password123', PASSWORD_DEFAULT);
```

Open it in the browser, copy the result, and paste it into the `password` column when you insert the user. Delete `hash.php` afterwards.

---

## The sample database

`student_profiling.sql` creates three tables:

| Table | What it stores |
|---|---|
| `users` | Login info: `id`, `username`, `email`, `password` (hashed) |
| `students` | Profile info, linked by `user_id`: student no., name, sex, birthdate, contact, address, course, year, section, guardian |
| `user_tokens` | Who is logged in: one row per login / device (`user_id`, `token_hash`, `expires_at`) |

`student_profiling.sql` uses `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE`, so importing it twice is safe.

---

## Using your own database

`student_profiling` is only a sample. Your project will have its own tables and column names. The login works with any database as long as you follow these steps.

### Step 1: Connect to your database

In `api/db.php`, change the database name:

```php
$conn = new mysqli('localhost', 'root', '', 'your_database_name');
```

### Step 2: Check your login table

You need **one table that people log in with**. It doesn't have to be called `users`. It needs:

| Needs | Example in the sample | Could be in your project |
|---|---|---|
| A number id (primary key) | `users.id` | `accounts.account_id`, `students.student_id` |
| Something to log in with | `username` or `email` | `email`, `student_no` |
| A **hashed** password | `password` | `password`, `pass` |

If your names are different, change this query in `mobile_login.php`:

```php
// Sample:
$stmt = $conn->prepare('SELECT id, password FROM users WHERE username = ? OR email = ?');
$stmt->bind_param('ss', $username, $username);

// Example for a table "accounts" that logs in with email, id column "account_id", password column "pass":
$stmt = $conn->prepare('SELECT account_id AS id, pass AS password FROM accounts WHERE email = ?');
$stmt->bind_param('s', $username);
```

Using `AS id` and `AS password` lets the rest of the file stay the same. Change the queries in `mobile_register.php` the same way.

### Step 3: Add the `user_tokens` table (required)

**Every project needs this table.** Without it, login fails with **"The user_tokens table is missing"**.

Make `user_id` point to **your** login table and its id column:

```sql
CREATE TABLE user_tokens (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  TIMESTAMP NOT NULL,
  FOREIGN KEY (user_id) REFERENCES your_login_table(your_id_column) ON DELETE CASCADE
);
```

For example, `REFERENCES accounts(account_id)`.

If your login table **isn't** called `users`, also change the `JOIN` in `currentUser()` in `db.php`:

```php
// Sample:
$stmt = $conn->prepare(
    'SELECT u.id, u.username, u.email, t.id AS token_id
     FROM user_tokens t JOIN users u ON u.id = t.user_id
     WHERE t.token_hash = ? AND t.expires_at > NOW()'
);

// Example for "accounts":
$stmt = $conn->prepare(
    'SELECT a.account_id AS id, a.email, t.id AS token_id
     FROM user_tokens t JOIN accounts a ON a.account_id = t.user_id
     WHERE t.token_hash = ? AND t.expires_at > NOW()'
);
```

Keep `AS id` and `t.id AS token_id`. Other files use `$user['id']` and `$user['token_id']`.

### Step 4: Show your own data

`me.php` gets the profile from `getStudentProfile()` in `db.php`. Change its query to **your** table, using the logged-in id:

```php
$stmt = $conn->prepare('SELECT * FROM your_profile_table WHERE account_id = ?');
if (!$stmt) queryFailed($conn, 'getStudentProfile() in db.php');
$stmt->bind_param('i', $userId);
```

If the query is wrong, `me.php` answers with the exact problem, for example *"Query failed in getStudentProfile() in db.php: Table 'your_db.students' doesn't exist"*.

Then update the app to show your columns. See [Using your own database](https://github.com/gebeOCC/adet-final-project-template#using-your-own-database) in the Expo README.

### Step 5: Make sure passwords are hashed

`password_verify()` only works with passwords saved by `password_hash()`. If your table has **plain-text passwords** (like `12345`), login will always say "Invalid username or password".

To fix one, make the hash with [`hash.php`](#adding-a-user-by-hand-in-phpmyadmin) and paste it into the password column. For new accounts, use [`mobile_register.php`](#register-mobile_registerphp).

---

## Troubleshooting

| Problem | Fix |
|---|---|
| 404 Not Found | Is the folder inside `C:\xampp\htdocs\`? Does the folder name match the address? |
| "Database connection failed" | Is MySQL running? Is the database name in `api/db.php` correct? |
| "Query failed in ..." | The message says which file and what's wrong (usually a table or column name). Fix that query. |
| "The user_tokens table is missing" | Create it. See [Step 3](#step-3-add-the-user_tokens-table-required). |
| "Invalid username or password" | Wrong password, or the password in the database isn't hashed. See [Step 5](#step-5-make-sure-passwords-are-hashed). |
| `me.php` always says "Not logged in" | Check that `.htaccess` is in `api/`, and that the app sends `Authorization: Bearer <token>`. |
| Phone can't connect, PC can | Allow **Apache HTTP Server** in Windows Defender Firewall for **Private networks**. Phone and PC must be on the same Wi-Fi. |

The messages include MySQL's error text so you can debug. On a real public server you would hide those details.
