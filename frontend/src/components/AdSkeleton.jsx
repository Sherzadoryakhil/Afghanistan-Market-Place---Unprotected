/** Grey placeholders shown while the advertisements load. */
export default function AdSkeleton({ count = 8 }) {
  return (
    <ul className="ad-grid" aria-hidden="true">
      {Array.from({ length: count }, (_, index) => (
        <li key={index} className="ad-card skeleton-card">
          <div className="ad-thumb">
            <div className="skeleton skeleton-photo" />
          </div>
          <div className="ad-body">
            <div className="skeleton skeleton-line" style={{ width: '80%' }} />
            <div className="skeleton skeleton-line" style={{ width: '45%' }} />
          </div>
        </li>
      ))}
    </ul>
  );
}
