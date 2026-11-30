import { CheckSquare, LogOut, Shield } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

export default function Navbar() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  return (
    <header className="navbar">
      <div className="navbar-brand">
        <CheckSquare size={22} />
        <span>i-Task Manager</span>
      </div>

      {user && (
        <div className="navbar-right">
          <span style={{ fontSize: '0.9rem', fontWeight: 500 }}>{user.name}</span>
          <span className={`role-badge ${user.role === 'admin' ? 'role-admin' : 'role-user'}`}>
            {user.role === 'admin' ? (
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: '4px' }}>
                <Shield size={12} /> Admin
              </span>
            ) : (
              'User'
            )}
          </span>
          <button className="btn btn-outline btn-sm" onClick={handleLogout}>
            <LogOut size={15} />
            Logout
          </button>
        </div>
      )}
    </header>
  );
}