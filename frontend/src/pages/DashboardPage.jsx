import { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import apiClient from '../api/client';
import Navbar from '../components/Navbar';
import TaskModal from '../components/TaskModal';
import { useAuth } from '../context/AuthContext';

const STATUS_TABS = [
  { key: '', label: 'All Tasks' },
  { key: 'todo', label: 'To Do' },
  { key: 'in-progress', label: 'In Progress' },
  { key: 'done', label: 'Done' },
];

export default function DashboardPage() {
  const { user } = useAuth();
  const isAdmin = user?.role === 'admin';

  const [tasks, setTasks] = useState([]);
  const [summary, setSummary] = useState({ total: 0, todo: 0, 'in-progress': 0, done: 0 });
  const [statusFilter, setStatusFilter] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({
    page: 1,
    limit: 5,
    total_items: 0,
    total_pages: 1,
  });

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editingTask, setEditingTask] = useState(null);
  const [auditLogs, setAuditLogs] = useState([]);
  const [showAudit, setShowAudit] = useState(false);

  const fetchDashboardData = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const params = { page, limit: 5 };
      if (statusFilter) {
        params.status = statusFilter;
      }

      const requests = [
        apiClient.get('/tasks', { params }),
        apiClient.get('/tasks/summary'),
      ];
      if (isAdmin) {
        requests.push(apiClient.get('/audit-logs'));
      }

      const [tasksRes, summaryRes, auditRes] = await Promise.all(requests);
      setTasks(tasksRes.data.tasks);
      setPagination(tasksRes.data.pagination);
      setSummary(summaryRes.data.summary);
      if (auditRes) {
        setAuditLogs(auditRes.data.audit_logs);
      }
    } catch (err) {
      setError(err.response?.data?.error || 'Failed to load tasks.');
    } finally {
      setLoading(false);
    }
  }, [page, statusFilter]);

  useEffect(() => {
    fetchDashboardData();
  }, [fetchDashboardData]);

  const handleFilterChange = (newStatus) => {
    setStatusFilter(newStatus);
    setPage(1);
  };

  const handleOpenCreate = () => {
    setEditingTask(null);
    setModalOpen(true);
  };

  const handleOpenEdit = (task) => {
    setEditingTask(task);
    setModalOpen(true);
  };

  const handleSaveTask = async (payload) => {
    if (editingTask) {
      await apiClient.put(`/tasks/${editingTask.id}`, payload);
    } else {
      await apiClient.post('/tasks', payload);
    }
    await fetchDashboardData();
  };

  const handleQuickStatusChange = async (task, newStatus) => {
    try {
      await apiClient.put(`/tasks/${task.id}`, { status: newStatus });
      await fetchDashboardData();
    } catch (err) {
      setError(err.response?.data?.error || 'Failed to update status.');
    }
  };

  const handleDeleteTask = async (taskId) => {
    if (!window.confirm('Delete this task permanently?')) return;
    try {
      await apiClient.delete(`/tasks/${taskId}`);
      if (tasks.length === 1 && page > 1) {
        setPage((p) => p - 1);
      } else {
        await fetchDashboardData();
      }
    } catch (err) {
      setError(err.response?.data?.error || 'Failed to delete task.');
    }
  };

  return (
    <div>
      <Navbar />

      <main className="container">
        <div className="kpi-grid">
          <div className="kpi-card">
            <div className="kpi-label">{isAdmin ? 'All Org Tasks' : 'My Total Tasks'}</div>
            <div className="kpi-value">{summary.total}</div>
          </div>
          <div className="kpi-card">
            <div className="kpi-label">To Do</div>
            <div className="kpi-value" style={{ color: '#475569' }}>{summary.todo}</div>
          </div>
          <div className="kpi-card">
            <div className="kpi-label">In Progress</div>
            <div className="kpi-value" style={{ color: '#d97706' }}>{summary['in-progress']}</div>
          </div>
          <div className="kpi-card">
            <div className="kpi-label">Completed</div>
            <div className="kpi-value" style={{ color: '#16a34a' }}>{summary.done}</div>
          </div>
        </div>

        <div className="toolbar">
          <div className="filter-tabs">
            {STATUS_TABS.map((tab) => (
              <button
                key={tab.key}
                className={`tab-btn ${statusFilter === tab.key ? 'active' : ''}`}
                onClick={() => handleFilterChange(tab.key)}
              >
                {tab.label}
              </button>
            ))}
          </div>

          <div style={{ display: 'flex', gap: '0.6rem' }}>
            {isAdmin && (
              <button
                className="btn btn-outline"
                onClick={() => setShowAudit((prev) => !prev)}
              >
                {showAudit ? 'Hide Audit Logs' : `Audit Logs (${auditLogs.length})`}
              </button>
            )}
            <button className="btn btn-primary" onClick={handleOpenCreate}>
              <Plus size={16} />
              New Task
            </button>
          </div>
        </div>

        {error && <div className="error-banner">{error}</div>}

        <div className="card">
          {loading ? (
            <div style={{ padding: '2rem', textAlign: 'center', color: '#64748b' }}>
              Loading tasks...
            </div>
          ) : tasks.length === 0 ? (
            <div style={{ padding: '2.5rem', textAlign: 'center', color: '#64748b' }}>
              No tasks found for this filter.
            </div>
          ) : (
            <div style={{ overflowX: 'auto' }}>
              <table className="task-table">
                <thead>
                  <tr>
                    <th>Task</th>
                    {isAdmin && <th>Owner</th>}
                    <th>Status</th>
                    <th>Priority</th>
                    <th>Due Date</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {tasks.map((task) => (
                    <tr key={task.id}>
                      <td>
                        <div className="task-title">{task.title}</div>
                        {task.description && (
                          <div className="task-desc">{task.description}</div>
                        )}
                      </td>

                      {isAdmin && (
                        <td>
                          <div style={{ fontWeight: 500 }}>{task.owner_name}</div>
                          <div style={{ fontSize: '0.78rem', color: '#64748b' }}>
                            {task.owner_email}
                          </div>
                        </td>
                      )}

                      <td>
                        <select
                          className={`badge status-${task.status}`}
                          style={{ border: 'none', cursor: 'pointer' }}
                          value={task.status}
                          onChange={(e) => handleQuickStatusChange(task, e.target.value)}
                        >
                          <option value="todo">To Do</option>
                          <option value="in-progress">In Progress</option>
                          <option value="done">Done</option>
                        </select>
                      </td>

                      <td>
                        <span className={`priority-${task.priority}`}>
                          {task.priority.charAt(0).toUpperCase() + task.priority.slice(1)}
                        </span>
                      </td>

                      <td>{task.due_date || '—'}</td>

                      <td>
                        <div className="actions-cell">
                          <button
                            className="btn btn-outline btn-sm"
                            title="Edit task"
                            onClick={() => handleOpenEdit(task)}
                          >
                            <Pencil size={14} />
                          </button>
                          <button
                            className="btn btn-danger btn-sm"
                            title="Delete task"
                            onClick={() => handleDeleteTask(task.id)}
                          >
                            <Trash2 size={14} />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          <div className="pagination">
            <span>
              Showing page <strong>{pagination.page}</strong> of{' '}
              <strong>{pagination.total_pages}</strong> ({pagination.total_items} total tasks)
            </span>
            <div style={{ display: 'flex', gap: '0.5rem' }}>
              <button
                className="btn btn-outline btn-sm"
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
              >
                Previous
              </button>
              <button
                className="btn btn-outline btn-sm"
                disabled={page >= pagination.total_pages}
                onClick={() => setPage((p) => p + 1)}
              >
                Next
              </button>
            </div>
          </div>
        </div>
        {isAdmin && showAudit && (
          <div className="card" style={{ marginTop: '1.5rem' }}>
            <div style={{ padding: '1rem', borderBottom: '1px solid var(--border)', fontWeight: 700 }}>
              Admin Cross-User Audit Trail
            </div>
            {auditLogs.length === 0 ? (
              <div style={{ padding: '1.5rem', textAlign: 'center', color: '#64748b' }}>
                No cross-user admin actions recorded yet.
              </div>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="task-table">
                  <thead>
                    <tr>
                      <th>Admin</th>
                      <th>Action</th>
                      <th>Task ID</th>
                      <th>Changes</th>
                      <th>Timestamp</th>
                    </tr>
                  </thead>
                  <tbody>
                    {auditLogs.map((log) => (
                      <tr key={log.id}>
                        <td>{log.admin_name}</td>
                        <td>
                          <span className={`badge ${log.action === 'DELETE' ? 'btn-danger' : 'status-in-progress'}`}>
                            {log.action}
                          </span>
                        </td>
                        <td>#{log.target_task_id}</td>
                        <td style={{ fontSize: '0.82rem', color: '#475569' }}>
                          <code>{JSON.stringify(log.changes)}</code>
                        </td>
                        <td>{log.created_at}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        )}
      </main>

      <TaskModal
        isOpen={modalOpen}
        onClose={() => setModalOpen(false)}
        onSave={handleSaveTask}
        initialTask={editingTask}
      />
    </div>
  );
}