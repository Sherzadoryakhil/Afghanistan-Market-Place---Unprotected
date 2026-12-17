import { Link } from 'react-router-dom';
import { formatPrice } from '../utils/format.js';

/**
 * One advertisement in the list. Every value is shown as text by React,
 * so a title like "<script>alert(1)</script>" appears literally and never runs.
 */
export default function AdCard({ ad }) {
  const image = ad.images?.[0]?.url;

  return (
    <li className="ad-card">
      <Link to={`/ads/${ad.id}`} className="ad-card-link">
        <div className="ad-thumb">
          {image ? <img src={image} alt="" loading="lazy" /> : <span className="ad-thumb-empty">No photo</span>}
          {ad.status === 'sold' && <span className="ribbon">Sold</span>}
          <span className="price-chip">{formatPrice(ad.price)}</span>
        </div>
        <div className="ad-body">
          <h3 className="ad-title">{ad.title}</h3>
          <p className="ad-meta">
            {ad.type === 'service' && <span className="pill pill-service">Service</span>}
            {ad.category?.name && <span>{ad.category.name}</span>}
          </p>
          {ad.location?.province && <p className="ad-meta">{ad.location.province}</p>}
        </div>
      </Link>
    </li>
  );
}
