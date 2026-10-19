# MySQL-specific tests

The regular suite in `phpunit.xml` uses an in-memory SQLite database. The test
`MemberQrTimestampTest::test_mysql_generated_at_column_has_no_automatic_update_clause`
is intentionally skipped on SQLite: it queries MySQL's `information_schema`
and checks that `qr_codes.generated_at` has a default but no `ON UPDATE` clause.
SQLite does not expose or emulate that MySQL column metadata.

## Run the MySQL schema assertion safely

Run MySQL-specific tests only against a dedicated, disposable test database.
The `RefreshDatabase` trait runs Laravel's `migrate:fresh` command on the
configured connection before the test, which drops tables in that database.
Never select the Unity SACCO application database, a presentation database, or
any database with data to preserve.

1. Have the database administrator provide a separate, disposable MariaDB
   instance (not the Unity SACCO application or presentation server), create a
   new empty database named `unity_sacco_test`, and create a test-only user
   restricted to that database. Independently verify the server identity, the
   database name, and the user's grants before running tests.
2. In a separate PowerShell process, set the connection values for that
   disposable database and run only the relevant class:

   ```powershell
   $env:APP_ENV = 'testing'
   $env:DB_CONNECTION = 'mysql'
   $env:DB_HOST = '127.0.0.1'
   $env:DB_PORT = '<dedicated test instance port>'
   $env:DB_DATABASE = 'unity_sacco_test'
   $env:DB_USERNAME = '<test-only username>'
   $env:DB_PASSWORD = '<test-only password>'
   $env:DB_URL = ''

   & 'C:\xampp\php\php.exe' vendor/bin/phpunit --configuration phpunit.xml --filter MemberQrTimestampTest
   ```

   `phpunit.xml` uses non-forced environment defaults, so values set in the
   process take precedence over its SQLite defaults. Close that PowerShell
   process when finished so these connection values do not persist in the
   current shell. Do not run the full suite against MySQL unless its effects on
   this disposable database are understood and intended.

The two database-independent tests in `MemberQrTimestampTest` continue to run
under SQLite. This MySQL-specific test passes only when it actually executes
against MySQL and its metadata assertions succeed; the SQLite skip is retained.
