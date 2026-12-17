import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../auth/useAuth.js';

/**
 * Shows the nested pages only to a logged-in user; everyone else goes to
 * /login (and comes back here afterwards).
 *
 * This is a convenience for the visitor, NOT security. Anyone can edit
 * JavaScript in their own browser. Real protection is the backend:
 * every API route checks the session itself.
 */
export default function ProtectedRoute() {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) {
    return <p className="muted">Loading…</p>;
  }

  if (!user) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }

  return <Outlet />;
}
