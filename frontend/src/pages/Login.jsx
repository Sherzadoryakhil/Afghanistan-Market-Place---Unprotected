import { useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { describeError } from '../api/errors.js';
import { useAuth } from '../auth/useAuth.js';
import FormField from '../components/FormField.jsx';

export default function Login() {
  const { user, loading, login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [form, setForm] = useState({ email: '', password: '' });
  const [errors, setErrors] = useState({ message: '', fields: {} });
  const [submitting, setSubmitting] = useState(false);

  // Already logged in: nothing to do here.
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

    try {
      await login(form);
      navigate(location.state?.from ?? '/', { replace: true });
    } catch (error) {
      setErrors(describeError(error));
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <section className="card narrow">
      <h1>Log in</h1>

      {errors.message && !errors.fields.email && (
        <p className="alert" role="alert">
          {errors.message}
        </p>
      )}

      <form onSubmit={handleSubmit} noValidate>
        <FormField
          label="Email"
          name="email"
          type="email"
          autoComplete="email"
          value={form.email}
          onChange={handleChange}
          error={errors.fields.email}
          required
        />
        <FormField
          label="Password"
          name="password"
          type="password"
          autoComplete="current-password"
          value={form.password}
          onChange={handleChange}
          error={errors.fields.password}
          required
        />
        <button type="submit" className="button" disabled={submitting}>
          {submitting ? 'Logging in…' : 'Log in'}
        </button>
      </form>

      <p className="muted">
        No account? <Link to="/register">Register</Link>
      </p>
    </section>
  );
}
