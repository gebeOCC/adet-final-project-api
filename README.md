# ADET Final Project API

The PHP API for the [ADET Final Project Template](https://github.com/gebeOCC/adet-final-project-template) (the Expo app). It handles **token login** with **mysqli** and a MySQL database in XAMPP.

```
Expo app (phone)  --fetch-->  this PHP API (XAMPP htdocs)  --mysqli-->  MySQL database
```

This README explains **how the token login works on the server**. How the app saves the token and protects its screens is in the **[Expo README](https://github.com/gebeOCC/adet-final-project-template#readme)**.

---

## Setup

1. Clone this repo into `htdocs` (Apache only runs PHP from there):

   ```powershell
   git clone https://github.com/gebeOCC/adet-final-project-api.git "C:\xampp\htdocs\Student profiling"
   ```

2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click **Import**, and import `student_profiling.sql`. It creates a **sample** database with 5 students (`juan`, `maria`, `angela`, `mark`, `kristine`), all with the password **`password123`**.
4. Open http://localhost/Student%20profiling/api/me.php. If you see `{"success":false,"message":"Not logged in"}`, the API works.

---

## Files

```
Student profiling\
├── student_profiling.sql    ← sample database (users, students, user_tokens)
└── api\
    ├── db.php               ← database connection + helpers (currentUser, respond, ...)
    ├── mobile_login.php     ← checks the password, gives back a token
    ├── mobile_register.php  ← creates an account (hashes the password)
    ├── me.php               ← "who is logged in?" (needs the token)
    ├── logout.php           ← deletes the token of this device
    └── .htaccess            ← lets PHP read the Authorization header
```

---

## How the token works

PHP doesn't remember who logged in: **every request is new**. A website would use `$_SESSION` (cookies), but cookies don't work reliably in a phone app. So instead:

1. **Login:** `mobile_login.php` checks the password, makes a random **token**, saves its hash in `user_tokens`, and sends the token to the app.
2. **Every request after that:** the app sends the token in a header: `Authorization: Bearer <token>`.
3. **Who is asking?** `currentUser($conn)` looks the token up in `user_tokens` and returns the user, or `null`.
4. **Logout:** `logout.php` deletes that token.

You can watch it happen: log in, open `user_tokens` in phpMyAdmin, and a new row appears. Press Logout and it disappears.

### The `user_tokens` table

One row = one logged-in device.

| Column | What it stores |
|---|---|
| `user_id` | Who logged in |
| `token_hash` | The **hash** of the token, not the token itself. If someone sees the table, they still can't log in. |
| `expires_at` | When the login stops working (30 days after login) |

Each login adds its own row, so a phone and a tablet can be logged in at the same time, and logging out of one doesn't log out the other.

### 1. Login (`mobile_login.php`)

The important part (the error checks are left out to keep it short):

```php
// Find the user by username or email
$stmt = $conn->prepare('SELECT id, password FROM users WHERE username = ? OR email = ?');
$stmt->bind_param('ss', $username, $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Check the password against the saved hash
if (!$user || !password_verify($password, $user['password'])) {
    respond(401, ['success' => false, 'message' => 'Invalid username or password']);
}

// New token for this device; other devices stay logged in
$token = bin2hex(random_bytes(32));
$hash = hash('sha256', $token);
$stmt = $conn->prepare(
    'INSERT INTO user_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
);
$stmt->bind_param('is', $user['id'], $hash);
$stmt->execute();

// Give the token to the app. The app gets the profile later from me.php.
respond(200, ['success' => true, 'token' => $token]);
```

- `random_bytes(32)` makes a random code that nobody can guess. `bin2hex` turns it into 64 letters and numbers.
- Only the `sha256` **hash** is saved. The real token is only on the phone.

### 2. Who is logged in? (`currentUser()` in `db.php`)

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

It returns `null` when the token is missing, wrong, deleted (logged out) or expired (`expires_at > NOW()`).

Apache doesn't always pass the `Authorization` header to PHP. `api/.htaccess` fixes that:

```
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

### 3. Protecting an endpoint (`me.php`)

An endpoint that needs a logged-in user calls `currentUser()` first. No user → **401**.

```php
<?php
require __DIR__ . '/db.php';

$user = currentUser($conn);
if (!$user) {
    respond(401, ['success' => false, 'message' => 'Not logged in']);
}

respond(200, ['success' => true, 'profile' => getStudentProfile($conn, $user['id'])]);
```

The **401** is important: when the app gets it, it removes its saved token and goes back to the login screen.

### Making your own endpoint for logged-in users

Copy the same pattern. For example, `api/my-grades.php`:

```php
<?php
require __DIR__ . '/db.php';

$user = currentUser($conn);           // 1. who is asking?
if (!$user) {
    respond(401, ['success' => false, 'message' => 'Not logged in']);
}

// 2. Only get THIS user's data, using $user['id']
$stmt = $conn->prepare('SELECT subject, grade FROM grades WHERE user_id = ?');
if (!$stmt) queryFailed($conn, 'my-grades.php');
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$grades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

respond(200, ['success' => true, 'grades' => $grades]);
```

> ⚠️ Use `$user['id']` from the token, **never** a user id sent by the app. Otherwise anyone could change the id and see another student's data.

### 4. Logout (`logout.php`)

```php
$user = currentUser($conn);
if ($user) {
    $stmt = $conn->prepare('DELETE FROM user_tokens WHERE id = ?');
    $stmt->bind_param('i', $user['token_id']);
    $stmt->execute();
}

respond(200, ['success' => true]);
```

It deletes only **this** token (`token_id`), so other devices stay logged in.

---

## Using your own database

`student_profiling` is only a sample. The token login works with your own database if you do these steps.

### Step 1: Connect to your database

In `api/db.php`:

```php
$conn = new mysqli('localhost', 'root', '', 'your_database_name');
```

### Step 2: Change the login query

Your login table needs a number id, something to log in with (username, email, student no.), and a **hashed** password. If your names are different, change the query in `mobile_login.php`, and use `AS id` and `AS password` so the rest of the file stays the same:

```php
// Example: table "accounts", logs in with email, id column "account_id", password column "pass"
$stmt = $conn->prepare('SELECT account_id AS id, pass AS password FROM accounts WHERE email = ?');
$stmt->bind_param('s', $username);
```

### Step 3: Add the `user_tokens` table (required)

**Every project needs this table.** Without it, login fails with *"The user_tokens table is missing"*. Point `user_id` to **your** login table:

```sql
CREATE TABLE user_tokens (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  TIMESTAMP NOT NULL,
  FOREIGN KEY (user_id) REFERENCES your_login_table(your_id_column) ON DELETE CASCADE
);
```

If your login table isn't called `users`, also change the `JOIN` in `currentUser()` in `db.php`:

```php
// Example for "accounts":
$stmt = $conn->prepare(
    'SELECT a.account_id AS id, a.email, t.id AS token_id
     FROM user_tokens t JOIN accounts a ON a.account_id = t.user_id
     WHERE t.token_hash = ? AND t.expires_at > NOW()'
);
```

Keep `AS id` and `t.id AS token_id`. The other files use `$user['id']` and `$user['token_id']`.

To show your own profile data, change the query in `getStudentProfile()` in `db.php`.

### Step 4: Make sure passwords are hashed

`password_verify()` only works with passwords saved by `password_hash()`. If your table has **plain-text passwords** (like `12345`), login always says *"Invalid username or password"*.

- New accounts made with `mobile_register.php` are hashed automatically.
- To fix an existing one, make a file `api/hash.php` with `<?php echo password_hash('password123', PASSWORD_DEFAULT);`, open it in the browser, and paste the result into the password column. Delete `hash.php` afterwards.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Is MySQL running? Is the database name in `api/db.php` correct? |
| "The user_tokens table is missing" | Create it. See [Step 3](#step-3-add-the-user_tokens-table-required). |
| "Invalid username or password" | Wrong password, or the password isn't hashed. See [Step 4](#step-4-make-sure-passwords-are-hashed). |
| `me.php` always says "Not logged in" | Check that `.htaccess` is in `api/`, and that the app sends `Authorization: Bearer <token>`. |
| "Query failed in ..." | The message says which file and what's wrong (usually a table or column name). |
| Phone can't connect, PC can | Allow **Apache HTTP Server** in Windows Defender Firewall for **Private networks**. Phone and PC must be on the same Wi-Fi. |
