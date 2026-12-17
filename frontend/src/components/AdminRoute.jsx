import { Link, Outlet } from 'react-router-dom';
import { useAuth } from '../auth/useAuth.js';

/**
 * Shows the admin pages only to administrators. Used inside ProtectedRoute,
 * so a user always exists here.
 *
 * Like every check in the browser, this is a convenience. The backend
 * refuses every /api/admin request from a non-administrator (403).
 */
export default function AdminRoute() {
  const { user } = useAuth();

  if (user.role !== 'admin') {
    return (
      <section>
        <h1>Not allowed</h1>
        <p className="muted">This area is only for administrators.</p>
        <Link to="/">Back to the home page</Link>
      </section>
    );
  }

  return <Outlet />;
}
