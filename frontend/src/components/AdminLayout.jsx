import { NavLink, Outlet } from 'react-router-dom';

export default function AdminLayout() {
  return (
    <section>
      <nav className="admin-nav" aria-label="Administration">
        <NavLink to="/admin" end>
          Dashboard
        </NavLink>
        <NavLink to="/admin/users">Users</NavLink>
        <NavLink to="/admin/advertisements">Advertisements</NavLink>
        <NavLink to="/admin/logs">Activity log</NavLink>
      </nav>
      <Outlet />
    </section>
  );
}
