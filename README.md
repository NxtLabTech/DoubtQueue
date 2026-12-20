# DoubtQueue

DoubtQueue is a small app for mentor office hours. A mentor opens a session, students join the queue with their question, and the mentor takes the students one by one.

Students can see their position in the queue and whether their doubt was solved or skipped. Student accounts are not required. Mentor actions use a shared bearer token in production.

## Features

- Mentors can create, select, and close office-hour sessions
- Students can join a session and track their queue position
- Mentors can take the oldest student, then mark doubts solved or skipped
- Waiting and in-progress doubts are automatically skipped when their session closes
- The interface adapts to desktop and mobile widths and enlarged text

## Technology

- Backend: plain PHP 8.2+, PDO, SQLite (default), MySQL (optional), Composer, PHPUnit
- App: Flutter (stable), Dart 3, Material 3, `http` package

## Requirements

- PHP 8.2 or newer with the `pdo_sqlite`, `mbstring`, `openssl`, `xml`, `dom` and `zip` extensions
- Composer
- Flutter stable SDK
- Chrome, to run the app in the browser

## Backend setup

```
cd backend
composer install
composer start
```

The API runs at `http://localhost:8000`. On the first request it creates the SQLite database at `backend/data/doubtqueue.sqlite` and adds sample data. The database file is ignored by Git.

The default CORS allowlist includes `http://localhost:5000` and `http://127.0.0.1:5000`. If Flutter Web starts on another port, add the exact origin to `CORS_ORIGINS`.

## Flutter setup

Start the backend first, then:

```
cd app
flutter pub get
flutter run -d chrome
```

### Android emulator

The emulator reaches your computer at `10.0.2.2`:

```
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000
```

Plain HTTP is allowed only in the Android debug manifest (`app/android/app/src/debug/AndroidManifest.xml`). Release builds do not allow it.

### Real phone

Use the local IP address of your computer, for example:

```
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000
```

The phone and the computer must be on the same network. Start the backend so it accepts outside connections:

```
php -S 0.0.0.0:8000 -t public public/index.php
```

### Production deployment

Set `APP_ENV=production` and configure a long, unique `MENTOR_API_TOKEN` on the backend. Requests that create or manage sessions, read the mentor queue, or change doubt status require `Authorization: Bearer <token>`. Enter the token in the mentor dashboard; it remains in memory only and is not embedded in the app. Do not commit the token or put it in `--dart-define`.

Set `CORS_ORIGINS` to a comma-separated list of exact frontend origins (including scheme and port), for example `https://queue.example.com`. The default only allows the local Flutter web development origins. Serve the backend over HTTPS and build the app with `--dart-define=API_BASE_URL=https://api.example.com`; release builds reject non-HTTPS API URLs.

The shared token protects mentor operations, but it does not create per-mentor accounts or identify students. Student joining and reading an individual doubt remain public; the individual doubt response does not expose the student's email address. Use HTTPS and deploy only in a trusted environment.

To sign an Android release, create `app/android/key.properties` locally with `storeFile`, `storePassword`, `keyAlias`, and `keyPassword`. The file and Android keystores are ignored by Git. Without this file, release builds are not signed with the debug key.

## Running tests

```
cd backend
composer test

cd ../app
flutter analyze
flutter test
```

## API endpoints

| Method | Path | Description |
| --- | --- | --- |
| POST | `/api/sessions` | Create a session (`title`, `mentor_name`) |
| GET | `/api/sessions` | List sessions, optional `?status=OPEN` |
| GET | `/api/sessions/{id}` | Get one session |
| PATCH | `/api/sessions/{id}/close` | Close a session |
| POST | `/api/sessions/{id}/doubts` | Join a session (`student_name`, `student_email`, `topic`, `question`) |
| GET | `/api/sessions/{id}/queue` | Waiting doubts, oldest first |
| POST | `/api/sessions/{id}/next` | Take the oldest waiting doubt |
| GET | `/api/sessions/{id}/current` | Get the active doubt |
| GET | `/api/sessions/{id}/stats` | Doubt counts by status |
| GET | `/api/mentor/verify` | Verify mentor token |
| GET | `/api/doubts/{id}` | Get one doubt, with `position` while it is waiting |
| PATCH | `/api/doubts/{id}/solved` | Mark an in-progress doubt as solved |
| PATCH | `/api/doubts/{id}/skipped` | Mark an in-progress doubt as skipped |

Errors are returned as JSON:

```
{
  "status": 404,
  "message": "Session with id 9 not found"
}
```

In production, mentor-only endpoints are session creation/close, queue/current/stats reads, taking the next doubt, and marking doubts solved or skipped. They require the configured bearer token. Session listing/details, student joining, and an individual doubt's public status remain unauthenticated.

## MySQL (optional)

SQLite is the default. MySQL can be used by setting environment variables before starting the backend:

```
DB_DRIVER=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=doubtqueue
DB_USERNAME=root
DB_PASSWORD=root
```

Create the `doubtqueue` database first. The tables are created on the first request from `backend/database/schema-mysql.sql`. Enable the `pdo_mysql` PHP extension.

The defaults above are for local development only. Use your own credentials and never commit them.

MySQL support is optional and has not been tested locally. The tests use SQLite only.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| The app shows "Could not reach the server" | Make sure the backend is running and `API_BASE_URL` points to the correct address. |
| Android emulator cannot connect | Use `http://10.0.2.2:8000`, not `localhost`. |
| A real phone cannot connect | Put the phone and computer on the same network, use the computer's LAN IP, and start PHP with `-S 0.0.0.0:8000`. |
| `composer install` says the zip extension is missing | Enable `extension=zip` in `php.ini`, then restart the terminal. |
| PHP reports "could not find driver" | Enable `extension=pdo_sqlite` in `php.ini`. |
| Requests stay on a loading spinner | Requests time out after 15 seconds. Check backend logs and network access, then retry. |
| Sample data is wrong | Stop the backend and remove `backend/data/doubtqueue.sqlite`; it is recreated on the next start. |

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
