import { useEffect, useMemo, useState } from 'react';
import { useRequest } from '../hooks/useRequest.js';
import { useSearchParams } from 'react-router-dom';
import { fetchAds, fetchCategories, fetchLocations } from '../api/ads.js';
import { describeError } from '../api/errors.js';
import AdCard from '../components/AdCard.jsx';
import AdSkeleton from '../components/AdSkeleton.jsx';
import Hero from '../components/Hero.jsx';
import AdFilters from '../components/AdFilters.jsx';
import Pagination from '../components/Pagination.jsx';

const FILTER_KEYS = ['q', 'type', 'category_id', 'location_id', 'min_price', 'max_price', 'sort', 'page'];

/**
 * The public advertisement list. The search and filters live in the web
 * address (?q=laptop&type=product&page=2), so a result page can be
 * bookmarked, shared, and survives a refresh and the Back button.
 */
export default function Home() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [categories, setCategories] = useState([]);
  const [locations, setLocations] = useState([]);

  // Only the parameters we know, so strangers cannot add junk to the request.
  const params = useMemo(() => {
    const picked = {};
    for (const key of FILTER_KEYS) {
      const value = searchParams.get(key);
      if (value) picked[key] = value;
    }
    return picked;
  }, [searchParams]);

  // Categories and provinces for the dropdowns: loaded once.
  useEffect(() => {
    const controller = new AbortController();

    Promise.all([fetchCategories(controller.signal), fetchLocations(controller.signal)])
      .then(([cats, locs]) => {
        setCategories(cats);
        setLocations(locs);
      })
      .catch(() => {
        // The list still works without the dropdowns; the list request shows any real error.
      });

    return () => controller.abort();
  }, []);

  // The list: reloaded whenever the search or filters in the address change.
  const { loading, data: result, error } = useRequest((signal) => fetchAds(params, signal), searchParams.toString());
  const problem = error ? describeError(error) : { message: '', fields: {} };
  const status = error ? 'error' : loading ? 'loading' : 'ready';
  const ads = result?.data ?? [];
  const meta = result?.meta ?? null;

  function apply(form) {
    const next = {};
    for (const [key, value] of Object.entries(form)) {
      if (value !== '' && !(key === 'sort' && value === 'newest')) next[key] = value;
    }
    setSearchParams(next); // a new search starts at page 1
  }

  function goToPage(page) {
    setSearchParams({ ...params, page: String(page) });
    window.scrollTo({ top: 0 });
  }

  const showHero = searchParams.toString() === '';

  function heroSearch(text) {
    // An empty search just scrolls down to the list.
    if (text) setSearchParams({ q: text });
    else document.getElementById('listing')?.scrollIntoView();
  }

  return (
    <>
      {showHero && <Hero categories={categories} onSearch={heroSearch} />}

      <section id="listing">
        <div className="section-head">
          {showHero ? <h2>Latest advertisements</h2> : <h1>Search results</h1>}
          {meta && status === 'ready' && (
            <p className="muted">
              {meta.total} {meta.total === 1 ? 'advertisement' : 'advertisements'}
            </p>
          )}
        </div>

        <AdFilters
          key={searchParams.toString().replace(/(^|&)page=\d+/, '')}
          initial={params}
          categories={categories}
          locations={locations}
          errors={problem.fields}
          onApply={apply}
          onReset={() => setSearchParams({})}
        />

        {status === 'error' && (
          <p className="alert" role="alert">
            {problem.message}
          </p>
        )}

        {status === 'loading' && <AdSkeleton />}

        {status === 'ready' && ads.length === 0 && (
          <p className="muted">No advertisements match your search. Try fewer filters or different words.</p>
        )}

        {status === 'ready' && ads.length > 0 && (
          <>
            <ul className="ad-grid">
              {ads.map((ad) => (
                <AdCard key={ad.id} ad={ad} />
              ))}
            </ul>
            <Pagination meta={meta} onPage={goToPage} />
          </>
        )}
      </section>
    </>
  );
}
