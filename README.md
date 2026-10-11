# Unity SACCO Membership Records

Phase 1 foundation for the Digital Membership Records Management System for Unity SACCO, Kisumu County. This phase establishes the Laravel application, MySQL connection, core schema, role-aware authentication, initial staff screens, and automated tests. Member workflows and later modules are intentionally not implemented yet.

## Requirements

- XAMPP with PHP 8.2 or newer and MySQL/MariaDB
- Composer (this workspace was bootstrapped with a local `composer.phar`; install Composer or add the helper locally for a fresh checkout)
- PHP extensions: OpenSSL, PDO MySQL, Mbstring, Fileinfo, DOM/XML; load ZIP for Composer with `-d extension=zip` if the XAMPP PHP configuration does not enable it

The Phase 1 layout uses static CSS and JavaScript in `public/`, so Node/npm is not required to run this milestone. The project remains ready for Vite where later development needs it.

## Local setup

Start Apache and MySQL in the XAMPP Control Panel. Create the development database once:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' --host=127.0.0.1 --user=root --execute="CREATE DATABASE IF NOT EXISTS unity_sacco CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

For a fresh checkout, copy `.env.example` to `.env`, then configure `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for your local MySQL account. Set `SACCO_ADMIN_EMAIL` and `SACCO_ADMIN_PASSWORD` to the initial administrator credentials. Keep `.env` private; it is excluded from version control.

Install dependencies, generate the application key, apply migrations, and create the administrator:

```powershell
& 'C:\xampp\php\php.exe' -d extension=zip composer.phar install
& 'C:\xampp\php\php.exe' artisan key:generate
& 'C:\xampp\php\php.exe' artisan migrate --force
& 'C:\xampp\php\php.exe' artisan db:seed --force
```

Run the local server:

```powershell
& 'C:\xampp\php\php.exe' artisan serve
```

Open `http://127.0.0.1:8000`. The administrator email and password are the values in `.env`. Staff sign-up creates a pending account; an administrator approval workflow is planned for a later phase. Until approval, staff can see only the account-pending page.

## Tests

Run the Phase 1 test suite with:

```powershell
& 'C:\xampp\php\php.exe' vendor\bin\phpunit --testdox
```

Tests use an in-memory SQLite database and do not alter the local MySQL database.

## Phase 1 security foundation

Passwords use Laravel's hashed password cast. Authentication validates credentials, rotates the session identifier, records login/logout events, and rate-limits failed sign-ins. Five failed attempts lock a known account for 15 minutes. Sessions expire after 30 minutes of inactivity. Laravel web CSRF protection is enabled; security response headers are added; routes enforce administrator/staff roles; member documents are configured for private local storage. Public member verification is not exposed in this phase.

For HTTPS deployment, set `SESSION_SECURE_COOKIE=true` and keep debug mode off. The local XAMPP setup uses HTTP, so its local cookie is not marked Secure.

## Core database tables

`users`, `members`, `qr_codes`, `documents`, `duplicate_flags`, `audit_logs`, and `import_batches`, plus Laravel's `sessions`, `password_reset_tokens`, `cache`, and queue tables. Foreign keys and indexes support the approved relationships. Duplicate match weights and threshold are recorded in `config/duplicates.php` for the later deterministic detection service: name 70%, phone 30%, review threshold 85%.

## Phase 1 scope boundary

The Phase 1 foundation introduced shared staff/admin sign-in, staff access requests, account-pending status, and role-specific dashboard shells. Later phases add the member, staff, import, document, intelligence, and QR workflows described in their respective sections. Full reporting and automated backups remain outside the current implementation.

## Phase 6 — QR verification and membership cards

Approved administrators and staff can issue a member QR code, refresh its image without rotating its credential, revoke it, and issue a replacement after revocation. QR records store token hashes; replacement history remains in `qr_codes`. The public `/verify/{token}` page rate-limits page views and submissions, requires both the member number and national ID, returns a generic failure for invalid, revoked, or mismatched credentials, and displays the member's current active or inactive status only after successful verification.

The member profile links to a protected membership-card preview. Authorized users can print a CR80-size card through the browser's print dialog or download an SVG card. Both use the existing QR service and member-view policy. Card output contains only the member name, membership number, current status, and QR code; displaying or downloading a card does not issue, rotate, replace, or revoke a QR credential. The SVG embeds the existing QR image and escapes member text.

Relevant automated tests can be run with:

```powershell
& 'C:\xampp\php\php.exe' artisan test tests\Feature\MemberQrRefreshTest.php tests\Feature\MemberQrReplacementTest.php tests\Feature\MemberQrRevocationTest.php tests\Feature\PublicMemberVerificationTest.php tests\Feature\MemberCardTest.php
& 'C:\xampp\php\php.exe' artisan test
```

The PHPUnit configuration uses an in-memory SQLite database. SQLite test results do not verify MySQL-specific schema behavior; `MemberQrTimestampTest::test_mysql_generated_at_column_has_no_automatic_update_clause` requires a separate MySQL test environment and remains skipped under SQLite. HTTPS phone scanning with a temporary tunnel is a separate manual check.

## Phase 7 — Member CSV export

Approved administrators and staff can export the member register from the **Export CSV** action on the member list. The export uses the list's current search, status, and sort filters and returns all matching records in a streamed UTF-8 CSV download. It includes member number, name, national ID, phone, email, date of birth, gender, residence, join date, and status. It excludes internal account, audit, import, document, and QR credential fields.

CSV fields are written with PHP's CSV writer and quoted as needed. Text values beginning with a spreadsheet formula marker (`=`, `+`, `-`, or `@`), including when preceded by whitespace or control characters, are prefixed with an apostrophe in the raw CSV value to reduce formula execution risk in common spreadsheet software. Whether the apostrophe is visible or treated as a text marker depends on the spreadsheet application and its import settings. CSV formula handling can vary between applications, so exported files should still be treated as untrusted input. Exports include every record matching the selected filters; there is no pagination limit.

### CSV import

Administrators and staff with member-import permission can upload a `.csv` file up to 10 MB. The file must be valid UTF-8 text CSV, may include a UTF-8 BOM, and may contain at most 5,000 data rows. The required headers are `member_number`, `full_name`, `national_id`, `phone`, and `joined_at`. The only other accepted headers are `email`, `date_of_birth`, `gender`, `residence`, and `status`; duplicate, unknown, or missing headers are rejected. Blank optional cells are allowed, and a blank status defaults to `active`.

Uploading stages the file and validates the rows for review before importing. File/header problems are reported during upload; row-level validation errors and duplicates are shown in the review and final error report, with row numbers referring to the source file including its header. Rows with a member number or national ID already present in the file or register are marked duplicate; malformed rows are marked invalid. Only valid rows are included when an authorized user explicitly confirms the batch. Duplicate and invalid rows are skipped and included in the final error report. Import confirmation runs as a database transaction, so an import failure rolls back the batch's member changes. Staged files expire after 30 days; expired files are cleaned up when a later CSV upload is processed. Batch review and confirmation are limited to administrators and the batch's uploader.

### Member documents

Administrators and staff with member-view permission can upload PDF, JPG/JPEG, or PNG documents up to 5 MB and download documents for members they are authorized to view. Files are stored on Laravel's private `local` disk under member-scoped, generated filenames; downloads pass through the authenticated application route and are not served as public assets. Only administrators can delete a document. Uploading another document is supported, but replacing an existing document is not currently supported.

Deletion removes the document metadata and records an audit event before attempting to delete the private file. If physical deletion fails, the application logs the failure and reports that the record was removed but file cleanup failed; no automatic retry or cleanup process is currently provided. The unreferenced file remains under private storage until an authorized operator handles it.

## Phase 8 — Dashboard and audit logs

The administrator and staff dashboards show member totals, active members, duplicate and incomplete-record counts, a 12-month registration trend, and the five latest audit events. Approved administrators and staff can open the read-only **Audit Logs** page, which supports actor-name, event/action, entity, and date-range filters with 25 events per page. The page shows timestamp, actor, event, affected entity, and a limited summary of allowlisted details. It does not expose raw audit JSON, IP addresses, user agents, credentials, tokens, or document contents. Audit records are append-only through the application interface; no edit or delete controls are provided.

## Phase 9 — Member intelligence CSV report

Approved administrators and staff can download a CSV from the **Download CSV report** action on the Member Intelligence page. The streamed report uses the same findings and matching calculations shown on that page: duplicate member numbers and national IDs, shared email and phone matches, possible name matches, and incomplete records. Each row identifies the finding and member, includes only the member number and name shown in the report, masks national IDs to their last two characters, and lists missing required fields for incomplete records. Shared email addresses and phone numbers are not included. Empty reports contain the CSV header only. Formula-like text is prefixed with an apostrophe; CSV files should still be treated as untrusted input because spreadsheet applications handle formula markers differently. The report is a point-in-time export and is not a replacement for reviewing member profiles.

### Local Python data-quality analysis

The authorized Member Intelligence page also runs a small local Python check for nonblank national IDs and phone numbers that do not match the existing registration formats in `MemberRequest`: 7–8 ASCII digits for a national ID, and the accepted Kenyan mobile-number formats for a phone. This is useful for reviewing legacy records that predate current validation. Laravel continues to own database access, missing-field and duplicate analysis, authorization, and HTTP responses. Python does not repeat those existing intelligence rules and does not validate email, change member data, or access the database.

The integration uses only the Python standard library. Python 3.10 or newer is required. Install Python separately and make its executable available as `python` on Windows or `python3` on other platforms, or configure `MEMBER_QUALITY_PYTHON` to the interpreter executable path/name for the application process. In Windows PowerShell, an explicit interpreter can be selected for the current session with `$env:MEMBER_QUALITY_PYTHON = 'C:\Path\to\python.exe'`; deployment services should set the same variable in their own environment. No dependency installation is performed by the project. The Laravel Process API invokes the fixed `python/member_quality.py` script in isolated mode with an argument array, passes JSON over standard input, uses a five-second timeout, and supplies only the interpreter search path and required operating-system environment values. The Python code reads standard input and writes JSON to standard output; it does not read `.env`, application secrets, member files, or arbitrary paths, and it writes no member data to logs or temporary files.

The version 1 input object is `{ "version": 1, "records": [...] }`; each record contains only a numeric `record_ref`, `national_id`, and `phone`. Input is capped at 5,000 records, 1 MiB, and 20 characters per field. The version 1 result contains `summary` counts and findings with only the record reference, safe field name, and stable code (`invalid_national_id_format` or `invalid_phone_format`). It does not return the supplied ID or phone values. Invalid JSON, structure, version, types, or limits produce a safe JSON error and a nonzero process exit. Laravel validates result shape and size, limits output to 1 MiB, logs only a failure reason and exception type, and displays a generic unavailable message if the interpreter fails or returns invalid output. Existing Laravel findings and the intelligence CSV download remain available when Python analysis is unavailable. Datasets above the record limit do not invoke Python; the existing Laravel report remains unchanged. The report service and page still materialize their findings in memory, so very large registers may require a later, separately designed scalability change.

Run the Python unit tests from the repository root with Windows PowerShell:

```powershell
python -m unittest discover -s python/tests -v
```

Laravel feature tests fake the subprocess and prevent stray processes. The full Laravel suite continues to use in-memory SQLite as configured in `phpunit.xml`.
