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