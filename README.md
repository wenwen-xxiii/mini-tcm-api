# Mini TCM API (Laravel + PostgreSQL)

Backend REST API for the **Mini Test Case Manager**, built with Laravel, PostgreSQL, Laravel Sanctum (SPA cookie authentication), and database-backed queues for simulated test runs.

## Requirements

- PHP 8.2+
- Composer
- PostgreSQL 14+

## Setup

1. **Install dependencies**

   ```bash
   composer install
   ```

2. **Configure environment**

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Update `.env` with your PostgreSQL credentials and Sanctum SPA settings:

   ```env
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=mini_tcm
   DB_USERNAME=postgres
   DB_PASSWORD=your_password

   SESSION_DRIVER=database
   SESSION_DOMAIN=localhost
   QUEUE_CONNECTION=database
   ```

3. **Create the database, run migrations, and seed sample data**

   ```bash
   php artisan migrate:fresh --seed
   ```

   This seeds:
   - Demo user: `demo@example.com` / `password`
   - 5 application components (`Login Form`, `Registration Form`, `Dashboard`, `Checkout Page`, `Profile Page`)
   - 4–6 realistic test cases per component (covering `approved`, `draft`, and `rejected` statuses)
   - Sample historical test runs

## Running Locally

Start both the API server and the queue worker (in two separate terminals):

```bash
php artisan serve
```

```bash
php artisan queue:work
```

The API will be available at `http://localhost:8000/api`.

## API Endpoints

All `/api/*` endpoints (except `POST /api/login`) require Sanctum SPA authentication (`auth:sanctum`).

| Method | Endpoint | Purpose |
| ------ | -------- | ------- |
| `GET` | `/sanctum/csrf-cookie` | Initialize CSRF cookie for SPA auth |
| `POST` | `/api/login` | Authenticate user session |
| `POST` | `/api/logout` | End user session |
| `GET` | `/api/user` | Get currently authenticated user |
| `GET` | `/api/stats` | Dashboard statistics (`GROUP BY` status/result) |
| `GET` | `/api/components` | Paginated (`10/page`) & searchable (`?search=`) components with counts |
| `POST` | `/api/components` | Create a component |
| `GET` | `/api/components/{id}` | View a component with its test cases and test runs |
| `PUT` | `/api/components/{id}` | Update a component |
| `DELETE` | `/api/components/{id}` | Delete a component (cascades test cases and runs) |
| `GET` | `/api/components/{id}/test-cases` | List test cases (optional `?status=draft\|approved\|rejected`) |
| `POST` | `/api/components/{id}/test-cases` | Create a test case |
| `PATCH` | `/api/test-cases/{id}` | Update a test case (title, steps, expected result, status) |
| `DELETE` | `/api/test-cases/{id}` | Delete a test case |
| `GET` | `/api/components/{id}/runs` | List test run history for a component |
| `POST` | `/api/components/{id}/runs` | Queue a simulated test run (`RunTestsJob`) |
| `GET` | `/api/runs/{id}` | Get test run status and pass/fail counts |
