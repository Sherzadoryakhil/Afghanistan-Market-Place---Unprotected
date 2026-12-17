import { useState } from 'react';
import { describeError } from '../api/errors.js';
import { changePassword, updateProfile } from '../api/profile.js';
import { useAuth } from '../auth/useAuth.js';
import FormField from '../components/FormField.jsx';

/** REQ-15 view own profile, REQ-16 update it, REQ-17 change password. */
export default function Account() {
  const { user, setCurrentUser } = useAuth();

  return (
    <div className="account">
      <h1>My account</h1>
      <ProfileForm user={user} onSaved={setCurrentUser} />
      <PasswordForm />
    </div>
  );
}

function ProfileForm({ user, onSaved }) {
  const [form, setForm] = useState({ name: user.name, phone: user.phone ?? '' });
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [saved, setSaved] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  function change(event) {
    setSaved(false);
    setForm((previous) => ({ ...previous, [event.target.name]: event.target.value }));
  }

  async function submit(event) {
    event.preventDefault();
    setSubmitting(true);
    setSaved(false);
    setProblem({ message: '', fields: {} });

    try {
      const updated = await updateProfile({ name: form.name, phone: form.phone.trim() === '' ? null : form.phone });
      onSaved(updated);
      setSaved(true);
    } catch (error) {
      setProblem(describeError(error));
    } finally {
      setSubmitting(false);
    }
  }

  const f = problem.fields;

  return (
    <section className="card form-page">
      <h2 className="section-title">Profile</h2>

      {problem.message && Object.keys(f).length === 0 && (
        <p className="alert" role="alert">
          {problem.message}
        </p>
      )}
      {saved && (
        <p className="success" role="status">
          Profile saved.
        </p>
      )}

      <dl className="details">
        <dt>Email</dt>
        <dd>{user.email}</dd>
        <dt>Role</dt>
        <dd>{user.role}</dd>
      </dl>
      <p className="muted">Your email cannot be changed.</p>

      <form onSubmit={submit} noValidate>
        <FormField label="Full name" name="name" autoComplete="name" value={form.name} onChange={change} error={f.name} required />
        <FormField
          label="Phone (optional)"
          name="phone"
          type="tel"
          autoComplete="tel"
          value={form.phone}
          onChange={change}
          error={f.phone}
          hint="Digits, spaces, + - ( ) only. Other users never see it."
        />
        <button type="submit" className="button" disabled={submitting}>
          {submitting ? 'Saving…' : 'Save profile'}
        </button>
      </form>
    </section>
  );
}

const EMPTY_PASSWORDS = { current_password: '', password: '', password_confirmation: '' };

function PasswordForm() {
  const [form, setForm] = useState(EMPTY_PASSWORDS);
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [done, setDone] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  function change(event) {
    setDone(false);
    setForm((previous) => ({ ...previous, [event.target.name]: event.target.value }));
  }

  async function submit(event) {
    event.preventDefault();
    setSubmitting(true);
    setDone(false);
    setProblem({ message: '', fields: {} });

    try {
      await changePassword(form);
      setForm(EMPTY_PASSWORDS); // never keep passwords in the page longer than needed
      setDone(true);
    } catch (error) {
      setProblem(describeError(error));
    } finally {
      setSubmitting(false);
    }
  }

  const f = problem.fields;

  return (
    <section className="card form-page">
      <h2 className="section-title">Change password</h2>

      {problem.message && Object.keys(f).length === 0 && (
        <p className="alert" role="alert">
          {problem.message}
        </p>
      )}
      {done && (
        <p className="success" role="status">
          Password changed.
        </p>
      )}

      <form onSubmit={submit} noValidate>
        <FormField
          label="Current password"
          name="current_password"
          type="password"
          autoComplete="current-password"
          value={form.current_password}
          onChange={change}
          error={f.current_password}
          required
        />
        <FormField
          label="New password"
          name="password"
          type="password"
          autoComplete="new-password"
          value={form.password}
          onChange={change}
          error={f.password}
          hint="At least 8 characters, with letters and numbers, different from the current one"
          required
        />
        <FormField
          label="Repeat new password"
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          value={form.password_confirmation}
          onChange={change}
          error={f.password_confirmation}
          required
        />
        <button type="submit" className="button" disabled={submitting}>
          {submitting ? 'Changing…' : 'Change password'}
        </button>
      </form>
    </section>
  );
}
