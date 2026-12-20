# Architecture

## Request flow

The Flutter app calls the PHP API through `ApiService`. `Router` dispatches requests to controllers. Controllers delegate validation and queue rules to services. Repositories perform PDO database operations.

`Flutter -> ApiService -> public/index.php -> Router -> Controller -> Service -> Repository -> PDO`

## Storage

SQLite is the default database. MySQL is supported through the same PDO repository layer. Database setup is the entry point for creating tables and sample data.

## Queue semantics

Waiting doubts are ordered by `created_at`, then by `id`. A student's position counts earlier waiting doubts in the same session. Taking a doubt changes it to `IN_PROGRESS`; solving or skipping changes it to a finished status. Closing a session closes the session and skips every remaining waiting doubt in one transaction.
