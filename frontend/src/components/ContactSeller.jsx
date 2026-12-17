import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { describeError } from '../api/errors.js';
import { sendMessageAboutAd } from '../api/messages.js';
import { useAuth } from '../auth/useAuth.js';

const MAX = 2000;

/**
 * "Contact the seller" (decision D-1: this is how a buyer buys).
 * The buyer is whoever is logged in; the seller is the ad's owner.
 * The browser only sends the text; the server decides everything else.
 */
export default function ContactSeller({ adId }) {
  const { user, loading } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [text, setText] = useState('');
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [sending, setSending] = useState(false);

  if (loading) return null;

  if (!user) {
    return (
      <p className="contact-box">
        <Link to="/login" state={{ from: location.pathname }}>
          Log in
        </Link>{' '}
        to message the seller.
      </p>
    );
  }

  async function handleSubmit(event) {
    event.preventDefault();
    setSending(true);
    setProblem({ message: '', fields: {} });

    try {
      const message = await sendMessageAboutAd(adId, text);
      navigate(`/messages/${message.conversation_id}`);
    } catch (error) {
      setProblem(describeError(error));
      setSending(false);
    }
  }

  const bodyError = problem.fields.body;
  const generalError = problem.message && Object.keys(problem.fields).length === 0 ? problem.message : '';

  return (
    <form className="contact-box" onSubmit={handleSubmit} noValidate>
      <h2 className="section-title">Message the seller</h2>

      {generalError && (
        <p className="alert" role="alert">
          {generalError}
        </p>
      )}

      <div className="field">
        <label htmlFor="contact-body">Your message</label>
        <textarea
          id="contact-body"
          rows={4}
          value={text}
          maxLength={MAX}
          onChange={(event) => setText(event.target.value)}
          aria-invalid={bodyError ? 'true' : undefined}
          placeholder="Hello, is this still available?"
        />
        <small className="muted">
          {text.length} / {MAX}
        </small>
        {bodyError && (
          <small className="error-text" role="alert">
            {bodyError}
          </small>
        )}
        {problem.fields.advertisement && (
          <small className="error-text" role="alert">
            {problem.fields.advertisement}
          </small>
        )}
      </div>

      <button type="submit" className="button" disabled={sending}>
        {sending ? 'Sending…' : 'Send message'}
      </button>
    </form>
  );
}
