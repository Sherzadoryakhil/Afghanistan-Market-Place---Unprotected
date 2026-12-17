import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { fetchStats } from '../../api/admin.js';
import { describeError } from '../../api/errors.js';

export default function AdminDashboard() {
  const [stats, setStats] = useState(null);
  const [message, setMessage] = useState('');

  useEffect(() => {
    const controller = new AbortController();

    fetchStats(controller.signal)
      .then(setStats)
      .catch((error) => {
        if (!controller.signal.aborted) setMessage(describeError(error).message);
      });

    return () => controller.abort();
  }, []);

  return (
    <div>
      <h1>Administration</h1>

      {message && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}
      {!stats && !message && <p className="muted">Loading…</p>}

      {stats && (
        <ul className="stat-grid">
          <Stat label="Users" value={stats.users.total} />
          <Stat label="Active users" value={stats.users.active} />
          <Stat label="Suspended users" value={stats.users.suspended} />
          <Stat label="Blocked users" value={stats.users.blocked} />
          <Stat label="Advertisements" value={stats.advertisements.total} />
        </ul>
      )}

      <p>
        <Link to="/admin/users">Manage users</Link> · <Link to="/admin/advertisements">Moderate advertisements</Link> ·{' '}
        <Link to="/admin/logs">Read the activity log</Link>
      </p>
    </div>
  );
}

function Stat({ label, value }) {
  return (
    <li className="stat">
      <span className="stat-value">{value}</span>
      <span className="muted">{label}</span>
    </li>
  );
}
