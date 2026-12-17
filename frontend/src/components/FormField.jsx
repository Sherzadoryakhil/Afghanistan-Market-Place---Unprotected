/**
 * One labelled input with its error message underneath.
 * Error text is rendered as text by React, so it can never run as HTML.
 */
export default function FormField({ label, name, error, hint, ...inputProps }) {
  const errorId = `${name}-error`;

  return (
    <div className="field">
      <label htmlFor={name}>{label}</label>
      <input
        id={name}
        name={name}
        aria-invalid={error ? 'true' : undefined}
        aria-describedby={error ? errorId : undefined}
        {...inputProps}
      />
      {hint && !error && <small className="muted">{hint}</small>}
      {error && (
        <small id={errorId} className="error-text" role="alert">
          {error}
        </small>
      )}
    </div>
  );
}
