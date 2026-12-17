import { useState } from 'react';
import { Link } from 'react-router-dom';

/**
 * The form for creating and editing an advertisement.
 *
 * lockedType : true when editing. The type of an existing ad cannot change.
 * extra      : extra form parts (the photo picker) shown above the button.
 * Validation happens on the server; its messages appear under the fields.
 */
export default function AdForm({ initial, categories, locations, lockedType, errors, formError, submitting, submitLabel, onSubmit, extra }) {
  const [form, setForm] = useState({
    type: initial.type ?? 'product',
    title: initial.title ?? '',
    description: initial.description ?? '',
    price: initial.price === null || initial.price === undefined ? '' : String(Number(initial.price)),
    category_id: initial.category_id ?? '',
    location_id: initial.location_id ?? '',
  });

  function change(event) {
    const { name, value } = event.target;

    setForm((previous) => {
      const next = { ...previous, [name]: value };
      if (name === 'type') next.category_id = ''; // categories belong to one type
      return next;
    });
  }

  function submit(event) {
    event.preventDefault();

    const values = {
      title: form.title,
      description: form.description,
      // An empty price means "no price" (allowed for services only; the server decides).
      price: form.price.trim() === '' ? null : form.price,
      category_id: form.category_id === '' ? null : Number(form.category_id),
      location_id: form.location_id === '' ? null : Number(form.location_id),
    };
    if (!lockedType) values.type = form.type;

    onSubmit(values);
  }

  const visibleCategories = categories.filter((category) => category.type === form.type);
  const isService = form.type === 'service';

  function field(name, label, control, hint) {
    const error = errors?.[name];
    return (
      <div className="field">
        <label htmlFor={name}>{label}</label>
        {control}
        {hint && !error && <small className="muted">{hint}</small>}
        {error && (
          <small className="error-text" role="alert">
            {error}
          </small>
        )}
      </div>
    );
  }

  return (
    <form onSubmit={submit} noValidate>
      {formError && (
        <p className="alert" role="alert">
          {formError}
        </p>
      )}

      {!lockedType && (
        <fieldset className="type-choice">
          <legend>What do you want to post?</legend>
          <label>
            <input type="radio" name="type" value="product" checked={form.type === 'product'} onChange={change} /> A product to sell
          </label>
          <label>
            <input type="radio" name="type" value="service" checked={form.type === 'service'} onChange={change} /> A service I offer
          </label>
          {errors?.type && <small className="error-text">{errors.type}</small>}
        </fieldset>
      )}

      {field('title', 'Title', <input id="title" name="title" value={form.title} onChange={change} maxLength={150} required />, '3 to 150 characters')}

      {field(
        'description',
        'Description',
        <textarea id="description" name="description" rows={6} value={form.description} onChange={change} maxLength={5000} required />,
        '10 to 5000 characters',
      )}

      {field(
        'price',
        isService ? 'Price in AFN (optional)' : 'Price in AFN',
        <input id="price" name="price" type="number" min="0" step="0.01" inputMode="decimal" value={form.price} onChange={change} required={!isService} />,
        isService ? 'Leave empty to show "Contact seller". Use 0 for free.' : 'Use 0 for free.',
      )}

      {field(
        'category_id',
        'Category',
        <select id="category_id" name="category_id" value={form.category_id} onChange={change} required>
          <option value="">Choose a category</option>
          {visibleCategories.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>,
      )}

      {field(
        'location_id',
        'Province',
        <select id="location_id" name="location_id" value={form.location_id} onChange={change} required>
          <option value="">Choose a province</option>
          {locations.map((location) => (
            <option key={location.id} value={location.id}>
              {location.province}
            </option>
          ))}
        </select>,
      )}

      {extra}

      <p className="form-note">
        You are responsible for what you publish. See the <Link to="/terms">terms of use</Link>.
      </p>

      <button type="submit" className="button" disabled={submitting}>
        {submitting ? 'Saving…' : submitLabel}
      </button>
    </form>
  );
}
