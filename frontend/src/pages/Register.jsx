import { useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { describeError } from '../api/errors.js';
import { useAuth } from '../auth/useAuth.js';
import FormField from '../components/FormField.jsx';

const EMPTY = { name: '', email: '', phone: '', password: '', password_confirmation: '' };

export default function Register() {
  const { user, loading, register } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState({ message: '', fields: {} });
  const [submitting, setSubmitting] = useState(false);

  if (!loading && user) {
    return <Navigate to="/" replace />;
  }

  function handleChange(event) {
    setForm((previous) => ({ ...previous, [event.target.name]: event.target.value }));
  }

  async function handleSubmit(event) {
    event.preventDefault();
    setSubmitting(true);
    setErrors({ message: '', fields: {} });

    // An empty phone is sent as "not given", not as an empty text.
    const payload = { ...form, phone: form.phone.trim() === '' ? null : form.phone };

    try {
      await register(payload);
      navigate('/', { replace: true });
    } catch (error) {
      setErrors(describeError(error));
    } finally {
      setSubmitting(false);
    }
  }

  const f = errors.fields;

  return (
    <section className="card narrow">
      <h1>Create an account</h1>

      {errors.message && Object.keys(f).length === 0 && (
        <p className="alert" role="alert">
          {errors.message}
        </p>
      )}

      <form onSubmit={handleSubmit} noValidate>
        <FormField label="Full name" name="name" autoComplete="name" value={form.name} onChange={handleChange} error={f.name} required />
        <FormField label="Email" name="email" type="email" autoComplete="email" value={form.email} onChange={handleChange} error={f.email} required />
        <FormField
          label="Phone (optional)"
          name="phone"
          type="tel"
          autoComplete="tel"
          value={form.phone}
          onChange={handleChange}
          error={f.phone}
          hint="Digits, spaces, + - ( ) only"
        />
        <FormField
          label="Password"
          name="password"
          type="password"
          autoComplete="new-password"
          value={form.password}
          onChange={handleChange}
          error={f.password}
          hint="At least 8 characters, with letters and numbers"
          required
        />
        <FormField
          label="Repeat password"
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          value={form.password_confirmation}
          onChange={handleChange}
          error={f.password_confirmation}
          required
        />
        <p className="form-note">
          By registering you accept the <Link to="/terms">terms of use</Link>.
        </p>
        <button type="submit" className="button" disabled={submitting}>
          {submitting ? 'Creating account…' : 'Register'}
        </button>
      </form>

      <p className="muted">
        Already registered? <Link to="/login">Log in</Link>
      </p>
    </section>
  );
}
