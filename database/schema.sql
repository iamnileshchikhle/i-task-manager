CREATE DATABASE IF NOT EXISTS i_task_manager
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE i_task_manager;

-- 1. Roles Table (Normalized RBAC)
CREATE TABLE roles (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE -- 'user', 'admin'
) ENGINE=InnoDB;

INSERT INTO roles (id, name) VALUES (1, 'user'), (2, 'admin');

-- 2. Users Table
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_users_role
        FOREIGN KEY (role_id) REFERENCES roles(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 3. Tasks Table
CREATE TABLE tasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    status ENUM('todo', 'in-progress', 'done') NOT NULL DEFAULT 'todo',
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    due_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_tasks_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,

    -- Supports regular-user lists with and without a status filter.
    INDEX idx_tasks_user_created (user_id, created_at),
    INDEX idx_tasks_user_status_created (user_id, status, created_at),

    -- Supports admin lists with and without a status filter.
    INDEX idx_tasks_created (created_at),
    INDEX idx_tasks_status_created (status, created_at)
) ENGINE=InnoDB;

-- 4. Bonus: Audit Logs Table (Tracks Admin actions on other users' tasks)
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    target_task_id INT UNSIGNED NOT NULL,
    action ENUM('UPDATE', 'DELETE') NOT NULL,
    changes JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_audit_logs_admin
        FOREIGN KEY (admin_id) REFERENCES users(id)
        ON DELETE RESTRICT,

    INDEX idx_audit_admin (admin_id, created_at)
) ENGINE=InnoDB;


USE i_task_manager;

-- 1. Seed Test Users (1 Admin + 2 Regular Users)
-- Plain-text password for all accounts: password
INSERT INTO users (id, role_id, name, email, password_hash) VALUES
(1, 2, 'Admin Manager', 'admin@goqii.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 1, 'Nilesh Chikhle', 'nilesh@goqii.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(3, 1, 'Rohan Sharma', 'rohan@goqii.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- 2. Seed Tasks (15 tasks across users & statuses to test pagination, filtering, and RBAC)
INSERT INTO tasks (user_id, title, description, status, priority, due_date) VALUES
-- Nilesh's Tasks (user_id = 2) -> 8 tasks (tests pagination when limit=5)
(2, 'Set up Docker Compose stack', 'Configure MySQL 8.0, PHP 8.2, and React containers', 'done', 'high', '2026-12-01'),
(2, 'Design normalized MySQL schema', 'Create roles, users, tasks, and audit_logs tables with FKs', 'done', 'high', '2026-12-02'),
(2, 'Implement JWT HttpOnly authentication', 'Build register, login, logout, and /me endpoints', 'in-progress', 'high', '2026-12-04'),
(2, 'Build Task CRUD REST endpoints', 'Support GET, POST, PUT, DELETE with mysqli prepared statements', 'in-progress', 'high', '2026-12-05'),
(2, 'Add status filter and pagination', 'Accept ?status= and ?page=&limit= query parameters', 'todo', 'medium', '2026-12-06'),
(2, 'Create React ProtectedRoute wrapper', 'Redirect unauthenticated users to /login automatically', 'todo', 'medium', '2026-12-07'),
(2, 'Build Create & Edit Task Modal', 'Add client-side validation and error banners', 'todo', 'low', '2026-12-08'),
(2, 'Run EXPLAIN query benchmarks', 'Document index usage for user, admin, and summary queries', 'todo', 'medium', '2026-12-09'),

-- Rohan's Tasks (user_id = 3) -> 4 tasks (tests 403 Forbidden if Nilesh tries to edit/delete these)
(3, 'Configure Vite proxy and Axios client', 'Enable withCredentials and 401 auto-logout interceptor', 'in-progress', 'high', '2026-12-04'),
(3, 'Design dashboard status badges', 'Color-code todo, in-progress, and done states', 'done', 'low', '2026-12-02'),
(3, 'Write API edge-case test cases', 'Verify 401, 403, 404, and 422 HTTP responses', 'todo', 'medium', '2026-12-07'),
(3, 'Prepare README documentation', 'Include setup commands, credentials, and architecture notes', 'todo', 'low', '2026-12-10'),

-- Admin's Own Tasks (user_id = 1) -> 3 tasks
(1, 'Review sprint velocity report', 'Check completion rates across all engineering users', 'in-progress', 'high', '2026-12-05'),
(1, 'Audit cross-user task modifications', 'Verify audit_logs table records admin edits accurately', 'todo', 'high', '2026-12-06'),
(1, 'Finalize GOQii assessment submission', 'Verify clean git commit history and Docker startup', 'todo', 'medium', '2026-12-11');