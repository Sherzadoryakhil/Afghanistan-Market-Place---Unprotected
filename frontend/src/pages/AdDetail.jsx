import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { fetchAd } from '../api/ads.js';
import { useAuth } from '../auth/useAuth.js';
import ContactSeller from '../components/ContactSeller.jsx';
import { useRequest } from '../hooks/useRequest.js';
import { formatDate, formatPrice, typeLabel } from '../utils/format.js';

export default function AdDetail() {
  const { id } = useParams();
  const { user } = useAuth();
  // The chosen photo belongs to one ad; another ad starts again at the first photo.
  const [selection, setSelection] = useState({ adId: null, index: 0 });
  const selected = selection.adId === id ? selection.index : 0;

  const { loading, data: ad, error } = useRequest((signal) => fetchAd(id, signal), id);
  // Removed, deleted and never-existed ads all answer 404 (by design).
  const state = error ? (error.response?.status === 404 ? 'notfound' : 'error') : loading ? 'loading' : 'ready';

  if (state === 'loading') return <p className="muted">Loading…</p>;

  if (state === 'notfound') {
    return (
      <section>
        <h1>Advertisement not found</h1>
        <p className="muted">It may have been removed or deleted.</p>
        <p>
          <Link to="/">Back to all advertisements</Link>
        </p>
      </section>
    );
  }

  if (state === 'error') {
    return (
      <p className="alert" role="alert">
        Could not load this advertisement. Please try again.
      </p>
    );
  }

  const images = ad.images ?? [];
  const current = images[selected]?.url;

  return (
    <article className="ad-detail">
      <p>
        <Link to="/">← All advertisements</Link>
      </p>

      <div className="ad-detail-grid">
        <div>
          <div className="ad-photo">
            {current ? <img src={current} alt={ad.title} /> : <span className="ad-thumb-empty">No photo</span>}
            {ad.status === 'sold' && <span className="ribbon">Sold</span>}
          </div>

          {images.length > 1 && (
            <ul className="thumbs" aria-label="Photos">
              {images.map((image, index) => (
                <li key={image.id}>
                  <button
                    type="button"
                    className={index === selected ? 'thumb thumb-active' : 'thumb'}
                    onClick={() => setSelection({ adId: id, index })}
                    aria-label={`Show photo ${index + 1}`}
                    aria-current={index === selected ? 'true' : undefined}
                  >
                    <img src={image.url} alt="" loading="lazy" />
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        <div>
          <p className="ad-meta">
            <span className={`pill pill-${ad.type}`}>{typeLabel(ad.type)}</span>
            {ad.category?.name && <span>{ad.category.name}</span>}
          </p>
          <h1 className="ad-detail-title" dangerouslySetInnerHTML={{ __html: ad.title }} />
          <p className="ad-detail-price">{formatPrice(ad.price)}</p>

          <dl className="details">
            {ad.location?.province && (
              <>
                <dt>Province</dt>
                <dd>{ad.location.province}</dd>
              </>
            )}
            <dt>Seller</dt>
            <dd>{ad.seller?.name}</dd>
            <dt>Posted</dt>
            <dd>{formatDate(ad.created_at)}</dd>
            {ad.status === 'sold' && (
              <>
                <dt>Status</dt>
                <dd>Sold</dd>
              </>
            )}
          </dl>

          <h2 className="section-title">Description</h2>
          {/* Plain text only. pre-wrap keeps the seller's line breaks. */}
          <p className="description" dangerouslySetInnerHTML={{ __html: ad.description }} />

          {user && ad.seller?.id === user.id ? (
            <p>
              <Link to={`/ads/${ad.id}/edit`} className="button">
                Edit this advertisement
              </Link>
            </p>
          ) : (
            <ContactSeller adId={ad.id} />
          )}
        </div>
      </div>
    </article>
  );
}
