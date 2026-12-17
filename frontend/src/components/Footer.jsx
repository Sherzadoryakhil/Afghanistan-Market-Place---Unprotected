import { Link } from 'react-router-dom';
import { useAuth } from '../auth/useAuth.js';
import { SOCIAL_LINKS } from '../social.js';
import SocialIcon from './SocialIcon.jsx';
import './../footer.css';

export default function Footer() {
  const { user, loading } = useAuth();

  return (
    <footer className="site-footer">
      <div className="container footer-grid">
        <div className="footer-about">
          <p className="footer-brand">Afghanistan Marketplace</p>
          <p className="footer-text">Buy, sell and offer services across Afghanistan. Post a free advertisement and message people directly.</p>
        </div>

        <nav className="footer-col" aria-label="Footer">
          <h2 className="footer-title">Explore</h2>
          <ul className="footer-list">
            <li><Link to="/">Home</Link></li>
            <li><Link to="/ads/new">Post an ad</Link></li>
            <li><Link to="/terms">Terms of use</Link></li>
            {!loading && user && (
              <>
                <li><Link to="/my-ads">My ads</Link></li>
                <li><Link to="/messages">Messages</Link></li>
              </>
            )}
            {!loading && !user && (
              <>
                <li><Link to="/login">Log in</Link></li>
                <li><Link to="/register">Register</Link></li>
              </>
            )}
          </ul>
        </nav>

        <div className="footer-col">
          <h2 className="footer-title">Follow us</h2>
          <ul className="social-list">
            {SOCIAL_LINKS.map((item) => (
              <li key={item.id}>
                <a className="social-link" href={item.url} target="_blank" rel="noopener noreferrer" aria-label={`${item.label} (opens in a new tab)`} title={item.label}>
                  <SocialIcon name={item.id} />
                </a>
              </li>
            ))}
          </ul>
        </div>
      </div>

      <div className="container footer-bottom">
        <span>University project: Secure Afghanistan Marketplace and Services Platform</span>
        <span>© {new Date().getFullYear()} Afghanistan Marketplace</span>
      </div>
    </footer>
  );
}
