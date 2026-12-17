import { useCallback, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { deleteAd, fetchMyAds } from '../api/ads.js';
import { describeError } from '../api/errors.js';
import Pagination from '../components/Pagination.jsx';
import { useRequest } from '../hooks/useRequest.js';
import { formatDate, formatPrice, typeLabel } from '../utils/format.js';

const STATUS_LABEL = { active: 'Active', sold: 'Sold', removed: 'Removed by an administrator' };

export default function MyAds() {
  const [searchParams, setSearchParams] = useSearchParams();
  const page = searchParams.get('page') ?? '1';

  const [actionMessage, setActionMessage] = useState('');

  const { loading, data: result, error, reload } = useRequest((signal) => fetchMyAds({ page }, signal), page);
  const status = error ? 'error' : loading ? 'loading' : 'ready';
  const message = actionMessage || (error ? describeError(error).message : '');
  const ads = result?.data ?? [];

  const handleDelete = useCallback(async (ad) => {
    if (!window.confirm(`Delete "${ad.title}"? It will disappear from the marketplace.`)) return;

    try {
      await deleteAd(ad.id);
      setActionMessage('');
      reload();
    } catch (failure) {
      setActionMessage(describeError(failure).message);
    }
  }, [reload]);

  return (
    <section>
      <div className="page-head">
        <h1>My advertisements</h1>
        <Link to="/ads/new" className="button">
          Post an advertisement
        </Link>
      </div>

      {message && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}

      {status === 'loading' && <p className="muted">Loading…</p>}

      {status === 'ready' && ads.length === 0 && (
        <p className="muted">
          You have not posted anything yet. <Link to="/ads/new">Post your first advertisement</Link>.
        </p>
      )}

      {status === 'ready' && ads.length > 0 && (
        <ul className="my-list">
          {ads.map((ad) => (
            <li key={ad.id} className="my-item">
              <div className="my-thumb">
                {ad.images?.[0]?.url ? <img src={ad.images[0].url} alt="" loading="lazy" /> : <span className="ad-thumb-empty">No photo</span>}
              </div>

              <div className="my-main">
                <h2 className="ad-title">{ad.title}</h2>
                <p className="ad-meta">
                  <span className={`pill pill-${ad.type}`}>{typeLabel(ad.type)}</span>
                  <span className={`pill status-${ad.status}`}>{STATUS_LABEL[ad.status] ?? ad.status}</span>
                  <span>{formatPrice(ad.price)}</span>
                  <span>Posted {formatDate(ad.created_at)}</span>
                </p>
                {ad.status === 'removed' && ad.removed_reason && (
                  <p className="alert">Reason: {ad.removed_reason}</p>
                )}
              </div>

              <div className="my-actions">
                {ad.status !== 'removed' && <Link to={`/ads/${ad.id}`}>View</Link>}
                {ad.status !== 'removed' && <Link to={`/ads/${ad.id}/edit`}>Edit</Link>}
                <button type="button" className="link-button danger" onClick={() => handleDelete(ad)}>
                  Delete
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}

      <Pagination meta={result?.meta ?? null} onPage={(next) => setSearchParams({ page: String(next) })} />
    </section>
  );
}
