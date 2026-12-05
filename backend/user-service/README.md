# User Management Service

Standalone PHP/PDO JSON API for user accounts, authentication, roles, and departments. The service uses only the `USER_SERVICE_DB_*` environment variables; it does not load the web app's database configuration.

## Configuration

Set `USER_SERVICE_DB_HOST`, `USER_SERVICE_DB_PORT` (optional; defaults to `3306`), `USER_SERVICE_DB_NAME`, `USER_SERVICE_DB_USER`, and `USER_SERVICE_DB_PASSWORD` in the service runtime. The database must already contain the schema described by the project SQL. This service does not create or migrate schemas. Until all required values are configured, API routes requiring the database return HTTP 503. Health check works without a database connection.

## Routes

Pass the route in the query string, for example `index.php?route=users`. Send and receive JSON. Successful responses wrap resources in `data`; errors return an `error` message.

| Method | Route | Access | Purpose |
|---|---|---|---|
| GET | `?route=health` | Public | Liveness check |
| POST | `?route=users` | Public registration; Admin for managed creation | Self-registration always creates an inactive Employee account. Admin may set role/status. |
| POST | `?route=login` | Public | Authenticate active account; starts a PHP session |
| POST | `?route=logout` | Session | End session |
| GET | `?route=users` | Admin | List accounts |
| GET | `?route=users/{id}` | Admin | Read one account |
| PATCH / PUT | `?route=users/{id}` | Admin | Update account, role, status, or password |
| GET | `?route=departments` | Signed-in user | List departments |
| POST | `?route=departments` | Admin | Create department |
| GET | `?route=departments/{id}` | Admin | Read department |
| PATCH / PUT | `?route=departments/{id}` | Admin | Update department |
| DELETE | `?route=departments/{id}` | Admin | Delete department (database foreign keys set linked department IDs to NULL) |

Login request example:

```json
{"email":"eddy@example.com","password":"your-password"}
```

Registration requires `first_name`, `last_name`, `email`, and a password of at least 10 characters; `department_id` and `phone` are optional. Self-registration is inactive until an Admin updates `status` to `active`. Roles are `admin`, `technician`, and `employee`; statuses are `active` and `inactive`.

Authentication uses PHP sessions, so clients must retain and send the session cookie returned by login. Admin authorization is checked against the current account record on every protected request, so deactivation takes effect immediately.
