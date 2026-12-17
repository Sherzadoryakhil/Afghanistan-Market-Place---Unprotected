import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { fetchAdminAds, removeAdvertisement, restoreAdvertisement } from '../../api/admin.js';
import { describeError } from '../../api/errors.js';
import Pagination from '../../components/Pagination.jsx';
import { useRequest } from '../../hooks/useRequest.js';
import { formatDate, formatPrice, typeLabel } from '../../utils/format.js';

export default function AdminAds() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [form, setForm] = useState({
    q: searchParams.get('q') ?? '',
    status: searchParams.get('status') ?? '',
    type: searchParams.get('type') ?? '',
  });
  const [removing, setRemoving] = useState(null); // id of the ad whose reason box is open
  const [reason, setReason] = useState('');
  const [rowErrors, setRowErrors] = useState({});
  const [busyId, setBusyId] = useState(null);

  const { loading, data: result, error, mutate } = useRequest((signal) => fetchAdminAds(Object.fromEntries(searchParams), signal), searchParams.toString());
  const state = error ? 'error' : loading ? 'loading' : 'ready';
  const message = error ? describeError(error).message : '';
  const ads = result?.data ?? [];

  function search(event) {
    event.preventDefault();
    const next = {};
    for (const [name, value] of Object.entries(form)) if (value) next[name] = value;
    setSearchParams(next);
  }

  function replaceRow(updated) {
    mutate((previous) => ({ ...previous, data: previous.data.map((row) => (row.id === updated.id ? updated : row)) }));
  }

  async function confirmRemove(ad) {
    setBusyId(ad.id);
    setRowErrors((previous) => ({ ...previous, [ad.id]: '' }));

    try {
      replaceRow(await removeAdvertisement(ad.id, reason));
      setRemoving(null);
      setReason('');
    } catch (failure) {
      const { message: text, fields } = describeError(failure);
      setRowErrors((previous) => ({ ...previous, [ad.id]: fields.reason || fields.advertisement || text }));
    } finally {
      setBusyId(null);
    }
  }

  async function restore(ad) {
    if (!window.confirm(`Restore "${ad.title}"? It becomes visible to everybody again.`)) return;

    setBusyId(ad.id);
    setRowErrors((previous) => ({ ...previous, [ad.id]: '' }));

    try {
      replaceRow(await restoreAdvertisement(ad.id));
    } catch (failure) {
      const { message: text, fields } = describeError(failure);
      setRowErrors((previous) => ({ ...previous, [ad.id]: fields.advertisement || text }));
    } finally {
      setBusyId(null);
    }
  }

  return (
    <div>
      <h1>Advertisements</h1>

      <form className="admin-filters" onSubmit={search} role="search">
        <input type="search" placeholder="Title or description" aria-label="Search advertisements" value={form.q} maxLength={100} onChange={(e) => setForm({ ...form, q: e.target.value })} />
        <select aria-label="Status" value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
          <option value="">Any status</option>
          <option value="active">Active</option>
          <option value="sold">Sold</option>
          <option value="removed">Removed</option>
        </select>
        <select aria-label="Type" value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
          <option value="">Any type</option>
          <option value="product">Products</option>
          <option value="service">Services</option>
        </select>
        <button type="submit" className="button">
          Search
        </button>
      </form>

      {state === 'error' && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}
      {state === 'loading' && <p className="muted">Loading…</p>}
      {state === 'ready' && ads.length === 0 && <p className="muted">No advertisements match.</p>}

      {state === 'ready' && ads.length > 0 && (
        <ul className="mod-list">
          {ads.map((ad) => (
            <li key={ad.id} className="mod-item">
              <div className="mod-main">
                <h2 className="ad-title">
                  {ad.status === 'removed' ? ad.title : <Link to={`/ads/${ad.id}`}>{ad.title}</Link>}
                </h2>
                <p className="ad-meta">
                  <span className={`pill pill-${ad.type}`}>{typeLabel(ad.type)}</span>
                  <span className={`pill status-${ad.status}`}>{ad.status}</span>
                  <span>{formatPrice(ad.price)}</span>
                  <span>Posted {formatDate(ad.created_at)}</span>
                </p>
                <p className="muted">
                  Owner: {ad.owner?.name} ({ad.owner?.email})
                </p>
                {ad.status === 'removed' && ad.removed_reason && <p className="alert">Reason: {ad.removed_reason}</p>}
              </div>

              <div className="mod-actions">
                {ad.status === 'removed' ? (
                  <button type="button" className="link-button" disabled={busyId === ad.id} onClick={() => restore(ad)}>
                    Restore
                  </button>
                ) : removing === ad.id ? null : (
                  <button
                    type="button"
                    className="link-button danger"
                    onClick={() => {
                      setRemoving(ad.id);
                      setReason('');
                    }}
                  >
                    Remove
                  </button>
                )}
              </div>

              {removing === ad.id && (
                <form
                  className="mod-reason"
                  onSubmit={(event) => {
                    event.preventDefault();
                    confirmRemove(ad);
                  }}
                >
                  <label htmlFor={`reason-${ad.id}`}>Why is this advertisement removed? The owner will see this.</label>
                  <input id={`reason-${ad.id}`} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} autoFocus />
                  <span className="row-actions">
                    <button type="submit" className="button" disabled={busyId === ad.id}>
                      Remove advertisement
                    </button>
                    <button type="button" className="link-button" onClick={() => setRemoving(null)}>
                      Cancel
                    </button>
                  </span>
                </form>
              )}

              {rowErrors[ad.id] && (
                <small className="error-text mod-error" role="alert">
                  {rowErrors[ad.id]}
                </small>
              )}
            </li>
          ))}
        </ul>
      )}

      <Pagination meta={result?.meta ?? null} onPage={(next) => setSearchParams({ ...Object.fromEntries(searchParams), page: String(next) })} />
    </div>
  );
}
