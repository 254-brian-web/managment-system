# Unity SACCO Repair and Verification Report

**Date:** 13 October 2026 (Africa/Nairobi)
**Project:** `C:\Projects\system managment project`
**Branch:** `phase4/s04-member-intelligence`
**Scope:** Phases A–J from the supplied assignment

## Summary

I made two groups of repairs:

- Public/local security configuration now disables detailed debug responses, uses the stable local origin for `APP_URL`, and sets the session cookie Secure flag dynamically from HTTPS requests forwarded by the trusted loopback proxy. The loopback HTTP development flow keeps a non-Secure cookie.
- Successful member CSV exports, intelligence CSV exports, private document downloads, and SVG card downloads now create audit events with the actor, timestamp, action, and a non-sensitive record reference where applicable.
- The startup script now fails safely if a port-owning MariaDB process supplies a command-line data-directory override, which could supersede its verified configuration file.

I issued no stop, kill, or restart command for a live service. Port 8000 was left alone. The port-8002 listener PID changed from 5308 to 13072 between read-only snapshots; I do not know why, and cannot claim uninterrupted worker continuity. Port 8002 returned HTTP 200 at the final check, while the presentation MariaDB listener remained PID 13648. The presentation database was read and backed up; no migration or other data-changing statement was run against it. A separate restored test instance was initialized in a new private directory, verified, and shut down cleanly.

## Baseline and environment

- Windows PowerShell is `5.1.26100.9549`; PHP is `8.2.12`; Laravel is `12.69.3`.
- Port 8000 was owned by `C:\xampp\php\php.exe` running the separate Laravel server. It remained running.
- Port 8002 was owned by `C:\xampp\php\php.exe` serving this project. Local `GET /login` returned HTTP 200 after the repairs.
- Port 3307 was owned by `C:\xampp\mysql\bin\mysqld.exe`, PID 13648 during the database check, with the presentation `my.ini`, loopback bind, and presentation data directory in its startup arguments. A read-only SQL identity query returned database `unity_sacco_presentation`, data directory `C:\UnitySacco-Presentation-DB`, port 3307, and bind address `127.0.0.1`.
- The original XAMPP MariaDB process was separate and used its own `C:\xampp\mysql\bin\my.ini` argument. `C:\xampp\mysql\data` was not read or modified.
- The app’s configured connection successfully reported all 14 migrations as `Ran`. `artisan db:show --json` could not read `performance_schema.session_status` as `unity_app`; no privilege was added. The read-only identity query using the existing local root access confirmed the intended server and database.
- No configuration cache file was present under `bootstrap/cache`.
- Git branch and recent history were inspected. The only pre-existing workspace item was the untracked Python architecture report from the prior task; it was preserved.

## Phase B — Public security configuration

Updated the ignored `.env` keys as follows:

| Key | Result | Reason |
|---|---|---|
| `APP_DEBUG` | `false` | Prevent detailed exception output on the public tunnel while Laravel logs remain available locally. |
| `APP_ENV` | left `local` | Keeps the local deployment identity and avoids implying a production/stable-domain setup. |
| `APP_URL` | `http://127.0.0.1:8002` | This installation has no stable public domain. The temporary Quick Tunnel hostname remains sourced separately for QR URLs. |
| `SESSION_SECURE_COOKIE` | `null` | Allows HTTPS requests to receive Secure cookies and local HTTP requests to keep working. |

`bootstrap/app.php` now trusts only the loopback proxy address and only its forwarded-protocol header. This prevents an arbitrary remote client from asserting HTTPS. A feature test verifies plain HTTP, HTTPS forwarded from `127.0.0.1`, and an untrusted remote address. A live local request confirmed HTTP 200, expected CSP/nosniff/frame/referrer/permissions headers, no Secure attribute for local HTTP, and Secure for loopback-forwarded HTTPS.

HSTS was not enabled. The public endpoint is a temporary Quick Tunnel hostname and was unreachable from this environment; the app remains in `local` environment. A public HTTPS header/session test could not be completed. No authenticated production login was attempted because no credentials were supplied. Automated login/session tests passed using synthetic test users.

## Phase C — Database backup and restore readiness

- The presentation database is MariaDB `10.4.32`; all 15 base tables are InnoDB and total about 0.86 MB. The C: volume reported about 99.2 GB available.
- No project backup automation or backup schedule was found. No backup task was created.
- A consistent dump was created with `mysqldump --single-transaction --quick --routines --events --triggers --hex-blob` over loopback. The dump command exited 0.
- Backup: `C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250\unity_sacco_presentation-20261013-233250.sql`
- Size: 23,305 bytes. SHA-256: `FA11271F88022389476F5DB255C0C249FA24CBB070F9C5597CB40631ECE55A2F`.
- The containing backup directory has inheritance disabled and grants Full Control only to `Brian\brayo`, `SYSTEM`, and local Administrators. It is outside the web root and version control.
- The dump was restored into a newly verified-empty data directory at `C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250\restore-instance`, using a temporary MariaDB listener bound only to `127.0.0.1:3311`. The target was separate from both existing MariaDB data directories.
- Verification found matching exact row counts in all 15 tables, matching all 14 migration records, and matching representative member/creator, member/QR, member/document, and audit/user relationship counts. The restore import exited 0. The temporary listener was verified by PID, executable, and datadir, then shut down cleanly. The protected restored files are retained for inspection.

Recovery guidance: verify the dump SHA-256 before use; restore first to an isolated database or temporary instance; compare table counts, migration records, and representative foreign-key relationships before considering recovery. Do not import over the live database while it is serving requests. A live replacement requires an approved maintenance window and a separate rollback plan. Recommend encrypted daily backups retained for 7 days, weekly copies for 4 weeks, and monthly copies for 12 months, with at least one protected copy outside the machine. No retention job is configured or claimed.

## Phase D — Startup and recovery

The startup script already had a listener ownership check before SQL readiness: it resolves the port-3307 listener PID, verifies executable path and startup arguments, checks the sole `[mysqld]` datadir in `my.ini`, requires loopback binding, and rechecks ownership after `SELECT 1`. I added one targeted fail-safe condition: if the owning process command line contains `--datadir` or `--data-dir`, the script aborts instead of trusting a config file whose datadir could be overridden.

- Script changed: `C:\Users\brayo\AppData\Local\UnitySacco\start-unity-sacco.ps1`.
- Timestamped original: `C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250\start-unity-sacco.ps1`.
- Parsed the complete script with Windows PowerShell 5.1 after the edit: **0 parser errors**.
- Static check: one MariaDB startup block, one listener identity helper, and the MariaDB block precedes Laravel’s `/login` health check.
- Diff review: only the command-line datadir-override guard was added.
- Scheduled task `Unity SACCO Auto Start` exists at `\`, state `Ready`, runs as `brayo` with an interactive logon trigger and limited run level. Its action invokes the startup script with `-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden`; the task working-directory field is blank, while the script uses explicit project paths and sets child-process working directories. Its execution limit is five minutes. Task Scheduler reported last result `0` at 21:58 on 13 October 2026, before the added guard. No task settings were changed.
- A live startup/failure simulation and a cold-start/reboot test were not run. No current service was interrupted.

## Phase E — Authentication and authorization

Source and feature tests cover password hashing, session regeneration, logout invalidation, five-attempt rate/account lockout, pending/inactive account enforcement, and role/policy checks. The full suite passed these tests.

Password-reset routes and UI are absent. The token table/configuration exists, but the current mailer is `log`, not a delivery service. I did not invent mail credentials or claim delivery works; recovery by email remains unimplemented pending a confirmed mail transport and acceptance criteria.

## Phase F — Members and duplicate review

Registration, listing/search, updates, status enforcement, duplicate calculations, and CSV/member validation tests passed. No member records were added, changed, merged, or removed in the live database.

The intelligence page computes duplicate groups dynamically. `duplicate_flags` and its model/relationships exist, but repository references show no code that creates persistent flags or resolves/reviews them. Name grouping is exact normalized-name equality, not fuzzy similarity. The remaining work is a persistent flag-generation and review/resolution workflow. It is left open because matching semantics and resolution policy must not be inferred from exact-match results or weights alone; shared contact details are not proof of fraud. The existing read-only intelligence findings remain available.

## Phase G — QR codes and membership cards

The full QR, public verification, replacement, revocation, timestamp, and card test groups passed. No QR token or scanning code changed. Current QR public URL resolution reads the separate Quick Tunnel hostname file; the saved host could not be reached from this environment. Thus automated URL construction is verified, but actual phone scanning over the current public HTTPS tunnel is not.

## Phase H — CSV, documents, dashboards, auditing

CSV import/export, formula neutralization, document type/size/private storage/access controls, dashboard metrics, and audit display tests passed. Successful downloads now log these actions without putting export filters, member fields, national IDs, document names, or document contents in the event details:

- `members.csv_exported`
- `member.intelligence_exported`
- `member.document_downloaded` (member reference and document ID only)
- `member.card_downloaded` (member reference only)

Each event uses the existing audit logger for actor, time, IP, and user agent. Tests cover the new event writes. These events record an authorized export/download request after its access checks; they do not prove a recipient saved the complete streamed file.

## Phase I — Python quality analysis

Source inspection confirms the existing bounded Python workflow is integrated through `MemberQualityAnalysisService`; its Laravel integration tests use a faked subprocess and verify the data contract, limits, safe errors, and fallback behavior. The running Laravel page was not invoked because it would pass member identifiers to Python.

The documented Python unit command was attempted, but `python.exe` and `py.exe` resolve to Windows app-execution aliases that the system reports it cannot access. No usable interpreter was found in common install locations, and no package was installed. Therefore the Python unit suite and a real subprocess integration remain **untested in this environment**. The Laravel integration tests passed, but their subprocess is faked.

## Phase J — Verification results

- Full Laravel suite after repairs: **145 passed, 1 skipped, 935 assertions**. The skipped check requires MySQL; PHPUnit is configured for isolated in-memory SQLite.
- PHP syntax checks: **10 changed PHP source/test files passed**.
- `git diff --check`: passed.
- `artisan route:list --except-vendor`: succeeded and listed 40 routes.
- Live `artisan migrate:status`: all 14 migrations reported `Ran`; no migrations were executed.
- Live local login endpoint: HTTP 200. Security headers and HTTP/proxied-cookie behavior verified.
- Python unit test command: unable to launch the Windows app alias; **not passed**.
- Public HTTPS/tunnel check: no successful response from the saved hostname in this environment; public login/session/QR scan behavior remains unverified.
- Startup script parser and static-order checks: passed as listed in Phase D.

## Changed files

Workspace files:

- `.env` (ignored by Git; only `APP_DEBUG`, `APP_URL`, and `SESSION_SECURE_COOKIE` changed)
- `bootstrap/app.php`
- `app/Http/Controllers/MemberController.php`
- `app/Http/Controllers/MemberIntelligenceController.php`
- `app/Http/Controllers/MemberDocumentController.php`
- `app/Http/Controllers/MemberCardController.php`
- `tests/Feature/AuthenticationFlowTest.php`
- `tests/Feature/MemberCsvExportTest.php`
- `tests/Feature/MemberIntelligenceExportTest.php`
- `tests/Feature/MemberPhaseThreeTest.php`
- `tests/Feature/MemberCardTest.php`
- `docs/complete-repair-verification.md` (this report)

External startup file:

- `C:\Users\brayo\AppData\Local\UnitySacco\start-unity-sacco.ps1`

The prior `docs/python-architecture-report.md` was not changed. No source changes were committed.

## Backups and rollback

Private backup directory: `C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250`.

It contains the original `.env`, each changed PHP source/test file, the original startup script, and the SQL dump. To roll back all workspace code/config edits, run this from PowerShell; it restores only the files changed in this assignment and leaves both reports intact:

```powershell
$backup = 'C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250'
$project = 'C:\Projects\system managment project'
Copy-Item -LiteralPath "$backup\.env" -Destination "$project\.env" -Force
Copy-Item -LiteralPath "$backup\bootstrap-app.php" -Destination "$project\bootstrap\app.php" -Force
Copy-Item -LiteralPath "$backup\MemberController.php" -Destination "$project\app\Http\Controllers\MemberController.php" -Force
Copy-Item -LiteralPath "$backup\MemberIntelligenceController.php" -Destination "$project\app\Http\Controllers\MemberIntelligenceController.php" -Force
Copy-Item -LiteralPath "$backup\MemberDocumentController.php" -Destination "$project\app\Http\Controllers\MemberDocumentController.php" -Force
Copy-Item -LiteralPath "$backup\MemberCardController.php" -Destination "$project\app\Http\Controllers\MemberCardController.php" -Force
Copy-Item -LiteralPath "$backup\AuthenticationFlowTest.php" -Destination "$project\tests\Feature\AuthenticationFlowTest.php" -Force
Copy-Item -LiteralPath "$backup\MemberCsvExportTest.php" -Destination "$project\tests\Feature\MemberCsvExportTest.php" -Force
Copy-Item -LiteralPath "$backup\MemberIntelligenceExportTest.php" -Destination "$project\tests\Feature\MemberIntelligenceExportTest.php" -Force
Copy-Item -LiteralPath "$backup\MemberPhaseThreeTest.php" -Destination "$project\tests\Feature\MemberPhaseThreeTest.php" -Force
Copy-Item -LiteralPath "$backup\MemberCardTest.php" -Destination "$project\tests\Feature\MemberCardTest.php" -Force
```

To roll back the startup guard, run this separately in an elevated PowerShell because the startup script is outside the workspace:

```powershell
Copy-Item -LiteralPath 'C:\Users\brayo\AppData\Local\UnitySacco\repair-backups\20261013-233250\start-unity-sacco.ps1' -Destination 'C:\Users\brayo\AppData\Local\UnitySacco\start-unity-sacco.ps1' -Force
```

These restores overwrite only the files listed above; preserve the repair report and Python architecture report. The database dump and isolated restore are recovery artifacts; neither is imported over the live database.

## Remaining limits and approvals

- No reboot or cold-start success is claimed. A manual cold-start test still needs to be scheduled with approval before any action that stops live services or changes public access.
- The Quick Tunnel hostname could not be verified externally, so no public HTTPS/login/session/phone scan result is claimed. The current local app remains responsive.
- Python needs an installed, accessible Python 3.10+ interpreter before its unit suite and real child-process path can be verified.
- Persistent duplicate-flag review and password reset remain unimplemented for the reasons above.
- No automated database backup schedule exists; creating one or changing machine-level task settings requires separate approval.
- `artisan db:show` needs broader `performance_schema` read privileges than the app account has. The app database works; no privilege expansion was made.
