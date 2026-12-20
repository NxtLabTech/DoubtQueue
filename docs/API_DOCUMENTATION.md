# API documentation

The DoubtQueue API uses JSON for request and response bodies.

## Create a session

`POST /api/sessions`

```json
{"title":"PHP Basics","mentor_name":"Priya"}
```

Returns the created session.

## List sessions

`GET /api/sessions`

Use `?status=OPEN` or `?status=CLOSED` to filter results.

## Join a session

`POST /api/sessions/{id}/doubts`

```json
{
  "student_name":"Asha",
  "student_email":"asha@example.com",
  "topic":"Arrays",
  "question":"How do I loop over an associative array?"
}
```

The response includes the student's queue `position`.

## Queue and mentor actions

- `GET /api/sessions/{id}/queue` - oldest waiting doubts first
- `GET /api/sessions/{id}/current` - current in-progress doubt, or `null`
- `POST /api/sessions/{id}/next` - start the oldest waiting doubt
- `PATCH /api/doubts/{id}/solved` - finish an in-progress doubt as solved
- `PATCH /api/doubts/{id}/skipped` - finish an in-progress doubt as skipped
- `PATCH /api/sessions/{id}/close` - close a session and skip waiting and in-progress doubts

## Errors

Errors use a JSON status and message:

```json
{"status":404,"message":"Session with id 9 not found"}
```

Wrong methods return `405 Method not allowed` and an `Allow` header listing valid methods.
Request bodies larger than 65,536 bytes return `413 Payload Too Large`.

## Production access

Set `APP_ENV=production` and configure `MENTOR_API_TOKEN` on the backend. The following actions require `Authorization: Bearer <token>`:

- `GET /api/mentor/verify` - verify the token without requiring an open session
- Creating and closing sessions
- Reading queue, current-doubt, and statistics endpoints
- Taking the next doubt or marking an in-progress doubt solved/skipped

The mentor dashboard accepts the token at runtime and keeps it in memory only. There are no mentor or student accounts. Student joining and reading one doubt's public status remain unauthenticated; the public doubt response omits the student's email address.

Set `CORS_ORIGINS` to a comma-separated list of exact frontend origins. The default allows only local Flutter web development origins. Serve production API traffic over HTTPS and configure release Flutter builds with an HTTPS `API_BASE_URL`.
