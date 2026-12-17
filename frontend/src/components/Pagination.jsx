/**
 * Previous / next buttons for a Laravel paginated answer (its "meta" part).
 */
export default function Pagination({ meta, onPage }) {
  if (!meta || meta.last_page <= 1) return null;

  return (
    <nav className="pagination" aria-label="Pages">
      <button type="button" className="button button-secondary" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
        Previous
      </button>
      <span className="muted">
        Page {meta.current_page} of {meta.last_page}
      </span>
      <button type="button" className="button button-secondary" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
        Next
      </button>
    </nav>
  );
}
