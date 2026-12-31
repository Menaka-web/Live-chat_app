# Live Chat App

A modern, responsive real-time chat application built with **HTML5, CSS3, JavaScript (Fetch & Async/Await), PHP (PDO), and MySQL**, supporting **Google OAuth 2.0**, **SimGate Android SMS OTP**, and **Email & Password** authentication.

## Key Features

- **Real-Time Chatting**
  - Asynchronous message polling (`fetch.php`) and sending (`send.php`) with no page reloads.
  - Displays user avatars, sender names, timestamps, and styled message bubbles.
  - Smart auto-scroll that respects when users scroll up to read history.
- **Google / Gmail OAuth 2.0**
  - One-click login and automatic registration via native PHP cURL (no Composer SDK required).
  - CSRF `state` + OIDC `nonce` protection.
  - Server-side **ID Token (JWT) verification** via Google's public **JWKS** (`RS256` signature, issuer, audience, expiry, nonce, and verified email).
  - Automatic account linking when an existing email matches.
- **Mobile OTP via SimGate (Android SIM Gateway)**
  - Sends real 6-digit SMS OTPs through your own registered Android device using the [SimGate API](https://simgate.app/).
  - Includes a **Username** field on Step 1 for seamless new-user registration alongside returning-user login.
  - Dedicated setup page (`sms-setup.php`) with live device connection status check (`GET /v1/devices/{deviceId}/status`).
  - Hashed OTP storage (`password_hash`) with expiry, resend cooldown, and brute-force attempt limits.
- **Standard Email & Password Auth**
  - Full registration and login with `bcrypt` password hashing.
- **Profile Management & Avatar Cropping**
  - Interactive profile editor (`profile.php`) with 1:1 circular avatar crop, zoom, rotate, and live preview using **Cropper.js**.
  - Update display name, bio/status, and verified mobile number.
- **Security Best Practices**
  - Secrets stored **outside the web root** (`C:\wamp64\secrets\chat_app.php`).
  - PDO prepared statements against SQL injection and `htmlspecialchars` escaping against XSS.
  - CSRF tokens on forms, OTP endpoints, and OAuth flows.
  - Rate limiting tables (`login_attempts`, `otp_request_log`).

## Project Structure

```text
chat_app/
├── config.php            # Secrets loader, PDO connection, auto-migration, SimGate & OAuth helpers
├── database.sql          # Standalone MySQL schema (optional manual import)
├── index.php             # Auth UI (Google Sign-In, Mobile OTP with Username, Email & Password)
├── chat.php              # Real-time chat room UI
├── profile.php           # Profile editor with interactive avatar crop modal
├── update-profile.php    # Handles cropped avatar uploads and profile updates
├── google-login.php      # Initiates Google OAuth 2.0 with state & nonce
├── google-callback.php   # Exchanges code, verifies JWT via JWKS, links/creates user
├── send-otp.php          # Generates hashed OTP and dispatches SMS via SimGate
├── verify-otp.php        # Verifies 6-digit OTP and registers/logs in user
├── sms-setup.php         # SimGate API Key / Device ID setup & live status check
├── fetch.php             # JSON endpoint to fetch chat messages
├── send.php              # JSON endpoint to insert chat messages
├── logout.php            # Destroys session and redirects to sign-in
├── otp-helper.js         # Shared 6-digit OTP input & resend countdown widget
├── script.js             # Client-side chat polling and DOM updates
├── style.css             # Responsive UI styles
└── uploads/avatars/      # Uploaded cropped user avatars (gitignored)
```

## Local Setup (WampServer)

1. **Clone / copy** this folder into `C:\wamp64\www\chat_app`.
2. **Start WampServer** (Apache + MySQL).
3. **Create the secrets file outside the web root** at `C:\wamp64\secrets\chat_app.php`:
   ```php
   <?php
   return [
       'db_host'              => 'localhost',
       'db_name'              => 'chat_app',
       'db_user'              => 'chat_app',
       'db_pass'              => 'YOUR_DB_PASSWORD',
       'google_client_id'     => 'YOUR_CLIENT_ID.apps.googleusercontent.com',
       'google_client_secret' => 'YOUR_CLIENT_SECRET',
       'google_redirect_uri'  => 'http://localhost/chat_app/google-callback.php',
       'sms_provider'         => 'simgate',
       'simgate_api_key'      => 'YOUR_SIMGATE_API_KEY',
       'simgate_device_id'    => 'YOUR_SIMGATE_DEVICE_ID',
   ];
   ```
4. **Create the MySQL database & user** (or import `database.sql` in phpMyAdmin):
   ```sql
   CREATE DATABASE IF NOT EXISTS chat_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER IF NOT EXISTS 'chat_app'@'localhost' IDENTIFIED BY 'YOUR_DB_PASSWORD';
   GRANT ALL PRIVILEGES ON chat_app.* TO 'chat_app'@'localhost';
   FLUSH PRIVILEGES;
   ```
   Tables (`users`, `messages`, `otp_verifications`, `login_attempts`, `otp_request_log`) are created automatically on first load.
5. **Configure Google Cloud Console** (optional, for Google Sign-In):
   - Authorized JavaScript origin: `http://localhost`
   - Authorized redirect URI: `http://localhost/chat_app/google-callback.php`
6. **Configure SimGate** (optional, for real SMS OTP):
   - Open `http://localhost/chat_app/sms-setup.php` to save your SimGate API Key and Device ID and verify your Android device is **Online**.
7. Open **`http://localhost/chat_app/`** in your browser.

## Tech Stack

- **Frontend:** HTML5, CSS3, Bootstrap 5.3, Bootstrap Icons, JavaScript (Fetch API), Cropper.js
- **Backend:** PHP 8.x (PDO, cURL, OpenSSL)
- **Database:** MySQL 8.x / MariaDB
- **Auth & SMS:** Google OAuth 2.0 (OpenID Connect + JWKS), SimGate SMS API
