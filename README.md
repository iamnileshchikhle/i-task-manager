# i-Task Manager

Full-stack Task Manager application built with **Docker**, **MySQL 8.0**, **PHP 8.2** (OOP REST API with `mysqli` and `firebase/php-jwt`), and **React + Vite**.

## Tech Stack

- **Database:** MySQL 8.0 (`InnoDB`, composite indexes, `audit_logs` with `JSON` changes)
- **Backend:** PHP 8.2 (`mysqli` prepared statements, `firebase/php-jwt` HS256 JWT in `HttpOnly` cookies, `password_hash` / `BCRYPT`, Role-Based Access Control) — *Note: PHP 8.2 security support runs until December 31, 2026.*
- **Frontend:** React + Vite, React Router, Axios (`withCredentials: true`), Lucide icons
- **Containerization:** Docker & Docker Compose (`db`, `backend`, `frontend`)

## Project Structure

```text
i-task-manager/
├── docker-compose.yml
├── README.md
├── database/
│   └── schema.sql              # DDL: tables, constraints, indexes, and sample seed data
├── backend/
│   ├── Dockerfile              # PHP 8.2 CLI setup with mysqli & firebase/php-jwt in /var/www
│   ├── composer.json           # Dependency declaration for local non-Docker setup
│   ├── index.php               # Entry point, CORS headers, autoloader fallback, route wiring
│   ├── config/
│   │   └── Database.php        # Singleton mysqli connection
│   ├── core/
│   │   ├── Request.php         # HTTP method, path, JSON payload parser
│   │   ├── Response.php        # JSON responses & HttpOnly cookie helper
│   │   └── Router.php          # Route registration & dynamic {id} matching
│   ├── middleware/
│   │   └── AuthMiddleware.php  # JWT cookie/header verification & session user
│   └── controllers/
│       ├── AuthController.php  # /api/register, /api/login, /api/logout, /api/me
│       └── TaskController.php  # Task CRUD, summary, pagination, RBAC, audit logs
└── frontend/
    ├── Dockerfile              # Node / Vite dev setup
    ├── package.json
    ├── vite.config.js
    ├── index.html
    └── src/
        ├── main.jsx
        ├── index.css
        ├── App.jsx
        ├── api/
        │   └── client.js       # Axios client with credentials & 401 handling
        ├── context/
        │   └── AuthContext.jsx # Auth state, login, register, logout
        ├── components/
        │   ├── ProtectedRoute.jsx
        │   ├── Navbar.jsx
        │   └── TaskModal.jsx
        └── pages/
            ├── LoginPage.jsx
            ├── RegisterPage.jsx
            └── DashboardPage.jsx
```

---

## Setup Guide

### Option A: Docker Setup (Recommended)

#### Prerequisites
- Docker Desktop or Docker Engine + Docker Compose v2 (`docker compose` command)
- Git

#### Steps
1. **Clone the repository:**
   ```bash
   git clone <your-repo-url> i-task-manager
   cd i-task-manager
   ```

2. **Build and start all containers (`db`, `backend`, `frontend`):**
   ```bash
   docker compose up -d --build
   ```
   During build and first startup:
   - `backend` installs `mysqli` and Composer dependencies into `/var/www` (outside `/var/www/html` so bind mounts do not shadow `vendor/`).
   - `db` initializes the database schema and sample data from `database/schema.sql` when the data volume is created for the first time.

3. **Verify running services:**
   ```bash
   docker compose ps
   curl http://localhost:8000/api/health
   ```

4. **Open the app:**
   - **Frontend UI:** `http://localhost:5173`
   - **Backend API:** `http://localhost:8000`

#### Resetting or Re-seeding the Database in Docker
MySQL only executes `database/schema.sql` when initializing a fresh volume. To wipe existing database data and re-run `schema.sql`:
```bash
docker compose down -v
docker compose up -d --build
```

---

### Option B: Local Setup (Running Outside Docker)

#### Prerequisites
- **PHP 8.2+** with `mysqli` and `json` extensions enabled
- **Composer** (`composer` CLI)
- **MySQL 8.0+** server running locally
- **Node.js (LTS)** and **npm**

#### Steps
1. **Clone the repository:**
   ```bash
   git clone <your-repo-url> i-task-manager
   cd i-task-manager
   ```

2. **Initialize the MySQL database:**
   Start your local MySQL 8.0 service and load `database/schema.sql`:
   ```bash
   mysql -u root -p < database/schema.sql
   ```
   This creates the database and demo accounts. The default password for seeded accounts is `password`.

3. **Configure local backend settings:**
   ```bash
   cd backend
   cp .env.example .env
   ```
   Edit `.env` and set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` to match your local MySQL server. Replace `JWT_SECRET` with a long random value. The backend loads these values from `.env` using `vlucas/phpdotenv`.

4. **Install backend dependencies and start the PHP server:**
   ```bash
   composer install
   php -S 0.0.0.0:8000 index.php
   ```
   `backend/index.php` automatically falls back to `./vendor/autoload.php` when `/var/www/vendor/autoload.php` is not present.

5. **Install frontend dependencies and start Vite (in a separate terminal):**
   ```bash
   cd frontend
   npm install
   npm run dev
   ```

6. **Open the app:**
   - **Frontend UI:** `http://localhost:5173`
   - **Backend API:** `http://localhost:8000/api/health`

---

## Demo Accounts

Default password for seeded accounts: `password`

| Role | Name | Email | Access Scope |
| :--- | :--- | :--- | :--- |
| **Admin** | Admin User | `admin@goqii.com` | Views/manages all tasks; cross-user edits/deletes record entries in `audit_logs` |
| **User** | Nilesh Chikhle | `nilesh@goqii.com` | Views/manages own tasks only |
| **User** | Rohan Sharma | `rohan@goqii.com` | Views/manages own tasks only |

## API Endpoints

- `GET /api/health` — Service health check
- `POST /api/register` — Register a new user and set `HttpOnly` JWT cookie
- `POST /api/login` — Authenticate user and set `HttpOnly` JWT cookie
- `POST /api/logout` — Clear `auth_token` cookie
- `GET /api/me` — Fetch current authenticated user from JWT
- `GET /api/tasks/summary` — Task counts by status (`total`, `todo`, `in-progress`, `done`)
- `GET /api/tasks?page=1&limit=5&status=todo` — Paginated and status-filtered task list
- `POST /api/tasks` — Create a new task
- `PUT /api/tasks/{id}` — Update an existing task (owner or admin)
- `DELETE /api/tasks/{id}` — Delete a task (owner or admin)
- `GET /api/audit-logs` — Admin-only list of cross-user `UPDATE` and `DELETE` actions

## Database Design & Query Optimization

The schema is defined in `database/schema.sql`. Roles are normalized into their own table; each user has one role, and each task has one owning user.

```mermaid
erDiagram
    ROLES ||--o{ USERS : assigns
    USERS ||--o{ TASKS : owns
    USERS ||--o{ AUDIT_LOGS : performs
    ROLES {
        tinyint id PK
        varchar name UK
    }
    USERS {
        int id PK
        tinyint role_id FK
        varchar email UK
    }
    TASKS {
        int id PK
        int user_id FK
        varchar title
        enum status
        enum priority
        date due_date
        timestamp created_at
    }
    AUDIT_LOGS {
        bigint id PK
        int admin_id FK
        int target_task_id
        enum action
        json changes
    }
```

### Constraints and indexes

- `users.email` and `roles.name` are unique. `users.role_id` references `roles.id` with `ON DELETE RESTRICT`.
- `tasks.user_id` references `users.id` with `ON DELETE CASCADE`. Task status and priority are constrained by `ENUM`; task titles allow 255 characters to match backend and frontend validation.
- `audit_logs.admin_id` references the acting user. `target_task_id` intentionally has no foreign key, so a delete audit record can remain after its task is deleted.
- `users.email` has a unique index for login lookup.
- `idx_tasks_user_created (user_id, created_at)` supports a user's unfiltered task list in newest-first order.
- `idx_tasks_user_status_created (user_id, status, created_at)` supports a user's status-filtered list and status summary. The leading `user_id` column scopes the lookup; `status` narrows it further.
- `idx_tasks_created (created_at)` supports the admin's unfiltered newest-first list.
- `idx_tasks_status_created (status, created_at)` supports admin status filtering and the organization-wide status summary.
- `idx_audit_admin (admin_id, created_at)` supports audit lookups by admin and timestamp.

The list endpoints order by `created_at DESC, id DESC`. InnoDB appends the primary key to secondary indexes, and the plans below show a backward index scan satisfying this ordering.
These indexes trade additional storage and write work for faster common list and summary reads.

### Queries used by the API

These are the query shapes used by `TaskController`. Values are bound as parameters in PHP; the admin task-list query omits its `WHERE` clause when no status filter is selected.

**1. User's tasks filtered by status, including owner details**

```sql
SELECT t.id, t.user_id, u.name AS owner_name, u.email AS owner_email,
       t.title, t.description, t.status, t.priority, t.due_date,
       t.created_at, t.updated_at
FROM tasks t
INNER JOIN users u ON t.user_id = u.id
WHERE t.user_id = ? AND t.status = ?
ORDER BY t.created_at DESC, t.id DESC
LIMIT ? OFFSET ?;
```

The endpoint also runs a matching `COUNT(*)` query, using the same filters, to build pagination metadata:

```sql
SELECT COUNT(*) AS total
FROM tasks
WHERE user_id = ? AND status = ?;
```

**2. Admin's tasks filtered by status, including owner details**

```sql
SELECT t.id, t.user_id, u.name AS owner_name, u.email AS owner_email,
       t.title, t.description, t.status, t.priority, t.due_date,
       t.created_at, t.updated_at
FROM tasks t
INNER JOIN users u ON t.user_id = u.id
WHERE t.status = ?
ORDER BY t.created_at DESC, t.id DESC
LIMIT ? OFFSET ?;
```

**3. Counts by status for one user's tasks**

```sql
SELECT status, COUNT(*) AS cnt
FROM tasks
WHERE user_id = ?
GROUP BY status;
```

The admin summary uses the same grouping without the `WHERE user_id = ?` condition. The app reports counts by status for the current user or organization; it does not currently provide a cross-user count leaderboard.

### EXPLAIN results

Plans were checked with MySQL 8.0.46 after `ANALYZE TABLE tasks, users;`. `rows` is the optimizer's estimate for the local data, not a guaranteed count. The relevant `EXPLAIN` fields are summarized below:

| Query shape | Table | Access type | Chosen key | Estimated rows | Extra |
|---|---|---|---|---:|---|
| User task list without status | `tasks` | `ref` | `idx_tasks_user_created` | 8 | `Backward index scan` |
| User task list without status | `users` | `const` | `PRIMARY` | 1 | — |
| User task list with status | `tasks` | `ref` | `idx_tasks_user_status_created` | 4 | `Using where; Backward index scan` |
| User task list with status | `users` | `const` | `PRIMARY` | 1 | — |
| User pagination count | `tasks` | `ref` | `idx_tasks_user_status_created` | 4 | `Using where; Using index` |
| Admin task list with status | `tasks` | `ref` | `idx_tasks_status_created` | 7 | `Using where; Backward index scan` |
| Admin task list with status | `users` | `eq_ref` | `PRIMARY` | 1 | — |
| Admin pagination count | `tasks` | `ref` | `idx_tasks_status_created` | 7 | `Using where; Using index` |
| Admin task list without status | `tasks` | `index` | `idx_tasks_created` | 5 | `Backward index scan` |
| Admin task list without status | `users` | `eq_ref` | `PRIMARY` | 1 | — |
| User status summary | `tasks` | `ref` | `idx_tasks_user_status_created` | 8 | `Using index` |
| Admin status summary | `tasks` | `index` | `idx_tasks_status_created` | 16 | `Using index` |

`ref` indicates an indexed lookup using the filter value; `eq_ref` is a single-row lookup through a unique key; and `index` scans an index. `Using index` means the summary can be answered from the index. The backward scans show the list queries can return newest-first rows without a separate filesort on this test data.

The index definitions were aligned with the API's actual `created_at` ordering (the earlier schema indexed `due_date`, which the list queries do not order by). The `EXPLAIN` row estimates depend on table size and statistics; re-run the plans with representative production-sized data before making further tuning decisions.

## Security & Architecture Notes

- **JWT Storage:** Tokens are stored in `HttpOnly`, `SameSite=Lax` cookies rather than `localStorage` to reduce XSS token exposure.
- **SQL Safety:** All database queries use `mysqli` prepared statements (`prepare` + `bind_param`).
- **Audit Trail:** When an admin updates or deletes a task owned by another user, `TaskController` logs `admin_id`, `target_task_id`, `action` (`UPDATE` or `DELETE`), and `changes` (`JSON`) into `audit_logs`.

## Verification & Linting

- **PHP syntax check (inside Docker):**
  ```bash
  docker compose exec backend sh -c 'find . -name "*.php" -not -path "./vendor/*" -exec php -l {} +'
  ```
- **API smoke check:**
  ```bash
  curl http://localhost:8000/api/health
  ```