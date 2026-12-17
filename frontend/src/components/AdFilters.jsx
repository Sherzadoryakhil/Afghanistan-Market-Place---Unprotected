import { useState } from 'react';

const SORTS = [
  { value: 'newest', label: 'Newest first' },
  { value: 'oldest', label: 'Oldest first' },
  { value: 'price_asc', label: 'Price: low to high' },
  { value: 'price_desc', label: 'Price: high to low' },
];

/**
 * Search box and filters (REQ-12, REQ-13, REQ-14).
 * Nothing is sent until the visitor presses "Search". The backend validates
 * every value again, so these inputs are for convenience only.
 */
export default function AdFilters({ initial, categories, locations, errors, onApply, onReset }) {
  const [form, setForm] = useState({
    q: initial.q ?? '',
    type: initial.type ?? '',
    category_id: initial.category_id ?? '',
    location_id: initial.location_id ?? '',
    min_price: initial.min_price ?? '',
    max_price: initial.max_price ?? '',
    sort: initial.sort ?? 'newest',
  });

  function change(event) {
    const { name, value } = event.target;

    setForm((previous) => {
      const next = { ...previous, [name]: value };

      // Changing the type clears a category that belongs to the other type.
      if (name === 'type' && value) {
        const chosen = categories.find((category) => String(category.id) === String(previous.category_id));
        if (chosen && chosen.type !== value) next.category_id = '';
      }

      return next;
    });
  }

  function submit(event) {
    event.preventDefault();
    onApply(form);
  }

  const visibleCategories = form.type ? categories.filter((category) => category.type === form.type) : categories;

  return (
    <form className="filters" onSubmit={submit} role="search" noValidate>
      <div className="filters-row">
        <input
          type="search"
          name="q"
          value={form.q}
          onChange={change}
          placeholder="Search title or description"
          aria-label="Search"
          maxLength={100}
          className="search-input"
        />
        <button type="submit" className="button">
          Search
        </button>
      </div>

      <div className="filters-grid">
        <label>
          Type
          <select name="type" value={form.type} onChange={change}>
            <option value="">All</option>
            <option value="product">Products</option>
            <option value="service">Services</option>
          </select>
        </label>

        <label>
          Category
          <select name="category_id" value={form.category_id} onChange={change}>
            <option value="">All categories</option>
            {visibleCategories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </select>
        </label>

        <label>
          Province
          <select name="location_id" value={form.location_id} onChange={change}>
            <option value="">All of Afghanistan</option>
            {locations.map((location) => (
              <option key={location.id} value={location.id}>
                {location.province}
              </option>
            ))}
          </select>
        </label>

        <label>
          Min price
          <input type="number" name="min_price" min="0" step="any" inputMode="decimal" value={form.min_price} onChange={change} />
          {errors?.min_price && <small className="error-text">{errors.min_price}</small>}
        </label>

        <label>
          Max price
          <input type="number" name="max_price" min="0" step="any" inputMode="decimal" value={form.max_price} onChange={change} />
          {errors?.max_price && <small className="error-text">{errors.max_price}</small>}
        </label>

        <label>
          Sort by
          <select name="sort" value={form.sort} onChange={change}>
            {SORTS.map((sort) => (
              <option key={sort.value} value={sort.value}>
                {sort.label}
              </option>
            ))}
          </select>
        </label>
      </div>

      <button type="button" className="link-button" onClick={onReset}>
        Clear all filters
      </button>
    </form>
  );
}
