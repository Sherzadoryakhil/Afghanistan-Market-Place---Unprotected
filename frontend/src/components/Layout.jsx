import { useState } from 'react';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/useAuth.js';
import Footer from './Footer.jsx';
import ThemeToggle from './ThemeToggle.jsx';
import './../nav.css';

export default function Layout() {
  const { user, loading, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);

  async function handleLogout() {
    await logout();
    setOpen(false);
    navigate('/');
  }

  return (
    <>
      <header className="site-header" onKeyDown={(event) => event.key === 'Escape' && setOpen(false)}>
        <div className="container bar">
          <Link to="/" className="brand">
            {/* An eight-pointed star: two squares turned against each other */}
            <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round">
              <rect x="5" y="5" width="14" height="14" />
              <rect x="5" y="5" width="14" height="14" transform="rotate(45 12 12)" />
              <circle cx="12" cy="12" r="2" fill="var(--accent)" stroke="none" />
            </svg>
            <span className="brand-text">Afghanistan Marketplace</span>
          </Link>

          <nav
            id="main-nav"
            className={`nav${open ? ' nav-open' : ''}`}
            aria-label="Main"
            onClick={(event) => event.target.closest('a, button') && setOpen(false)}
          >
            <NavLink to="/" end>
              Home
            </NavLink>

            {!loading && user && (
              <>
                <NavLink to="/ads/new">Post an ad</NavLink>
                <NavLink to="/my-ads">My ads</NavLink>
                <NavLink to="/messages">Messages</NavLink>
                {user.role === 'admin' && <NavLink to="/admin">Admin</NavLink>}
                <NavLink to="/account">{user.name}</NavLink>
                <button type="button" className="link-button" onClick={handleLogout}>
                  Log out
                </button>
              </>
            )}

            {!loading && !user && (
              <>
                <NavLink to="/login">Log in</NavLink>
                <NavLink to="/register">Register</NavLink>
              </>
            )}
          </nav>

          <div className="bar-actions">
            <ThemeToggle />
            <button
              type="button"
              className="menu-button"
              aria-label={open ? 'Close menu' : 'Open menu'}
              aria-expanded={open}
              aria-controls="main-nav"
              onClick={() => setOpen(!open)}
            >
              <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                {open ? <path d="M6 6l12 12M18 6L6 18" /> : <path d="M4 7h16M4 12h16M4 17h16" />}
              </svg>
            </button>
          </div>
        </div>
      </header>

      <main className="container">
        <Outlet />
      </main>

      <Footer />
    </>
  );
}
