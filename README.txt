CUSTOMER IDENTITY MANAGER
=========================

Requirements
------------
- PHP 8.0 or later.
- No database, Composer packages or JavaScript packages are required.

Run locally
-----------
1. Keep this folder on your computer.
2. Open Command Prompt / PowerShell in this folder.
3. Run: php -S 127.0.0.1:8000
4. Open: http://127.0.0.1:8000

Stop the local server with Ctrl+C.

Storage
-------
Customer records are stored in data/customers.txt as JSON-formatted text.
The application creates the file automatically on first run.

Important privacy notes
----------------------
- Keep this application on a trusted computer.
- Do not expose the PHP server to your network or the internet.
- Do not place this folder inside a publicly accessible website directory.
- Back up data/customers.txt securely.
- Protect your Windows user account with a password and device encryption.
- The application does not encrypt the identity numbers inside the text file.
  Anyone who can access the file can read its contents.
- Clipboard copy requires a browser clipboard permission; localhost is treated
  as a secure context by modern browsers.

The first time you use the app, the directory will be empty.
