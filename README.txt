CUSTOMER IDENTITY MANAGER — POSTGRESQL / RENDER
================================================

What is included
----------------
- PHP 8.3 + Apache Docker image
- PostgreSQL storage using PDO_PGSQL
- Find Customer: searches first name, surname or partial identity number
- All Customers: list and filter records
- Register Customer: add records
- Edit, delete and copy identity number
- Login gate using Render environment variables
- Database table is created automatically on first connection

RENDER DEPLOYMENT
-----------------
1. Push the contents of this project to your GitHub repository.
2. In Render, create a NEW Web Service from that repository.
3. Choose Docker as the runtime/language (not Node).
4. Dockerfile Path: ./Dockerfile
5. Docker Context Directory: .
6. Leave Docker Command / Start Command empty; Dockerfile CMD starts Apache.
7. Create a Render PostgreSQL database.
8. In the database page, copy its INTERNAL DATABASE URL.
9. In the Web Service, open Environment and add:
      DATABASE_URL = [paste the Internal Database URL]
      ADMIN_USERNAME = [choose a private username]
      ADMIN_PASSWORD = [choose a long unique password]
10. Deploy the Web Service.

Do not put database credentials in GitHub or in source code.
Use the Internal Database URL when the web service and database are in the same Render region.
The application creates its "customers" table automatically.

LOCAL RUN WITH DOCKER
---------------------
Create a .env file only for local use, containing:
DATABASE_URL=postgresql://postgres:yourpassword@host.docker.internal:5432/customer_identity
ADMIN_USERNAME=admin
ADMIN_PASSWORD=change-this-password

Then run:
docker build -t customer-identity-manager .
docker run --rm -p 8080:80 --env-file .env customer-identity-manager

Open http://localhost:8080

SECURITY
--------
Identity card numbers are sensitive personal data. This starter app includes a login gate,
CSRF protection, prepared SQL statements and HTTPS-ready secure session cookies.
Use a strong unique admin password, restrict access, keep database backups, and comply
with applicable privacy/data-protection requirements. Do not use sample credentials.
This version stores identity numbers as plaintext in PostgreSQL; database access and
backups must therefore be tightly protected. For stronger protection, add field-level
encryption and a managed key before storing real customer identity records.

NOTES
-----
- The app expects Render's DATABASE_URL environment variable.
- If DATABASE_URL is not set, local PGHOST/PGPORT/PGDATABASE/PGUSER/PGPASSWORD variables
  can be used instead.
- No docker-compose.yml is required by Render. The Dockerfile is sufficient.
