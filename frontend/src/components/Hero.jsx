import { useState } from 'react';
import { Link } from 'react-router-dom';
import './../hero.css';

// Where each tag hangs along the rope: left (%) and how far down the rope sags there (px).
const SLOTS = [
  { x: 14, y: 14 },
  { x: 38, y: 22 },
  { x: 62, y: 22 },
  { x: 86, y: 14 },
];

/** Up to four categories, alternating products and services. */
function pick(categories) {
  const products = categories.filter((category) => category.type === 'product');
  const services = categories.filter((category) => category.type === 'service');
  const chosen = [];

  for (let i = 0; chosen.length < SLOTS.length && (i < products.length || i < services.length); i += 1) {
    if (products[i]) chosen.push(products[i]);
    if (chosen.length < SLOTS.length && services[i]) chosen.push(services[i]);
  }

  return chosen;
}

function ProductIcon() {
  return (
    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
      <path d="M6 7h12l1 13H5L6 7z" />
      <path d="M9 7a3 3 0 0 1 6 0" />
    </svg>
  );
}

function ServiceIcon() {
  return (
    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
      <path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z" />
    </svg>
  );
}

/**
 * The first thing a visitor sees. The category links hang from a rope like
 * price tags in a bazaar and sway gently; the motion pauses on hover or focus
 * and is switched off for visitors who prefer reduced motion.
 */
export default function Hero({ categories, onSearch }) {
  const [text, setText] = useState('');
  const tags = pick(categories);

  function submit(event) {
    event.preventDefault();
    onSearch(text.trim());
  }

  return (
    <section className="hero" aria-labelledby="hero-title">
      <div className="hero-inner">
        <div>
          <h1 id="hero-title" className="hero-title">
            The bazaar,
            <br />
            online.
          </h1>
          <p className="hero-sub">Post what you sell or the work you do, and message people in your province.</p>

          <form className="hero-search" onSubmit={submit} role="search">
            <input
              type="search"
              value={text}
              onChange={(event) => setText(event.target.value)}
              placeholder="Search carpets, phones, tutors"
              aria-label="Search advertisements"
              maxLength={100}
            />
            <button type="submit" className="button">
              Search
            </button>
          </form>

          <p className="hero-post">
            Selling something? <Link to="/ads/new">Post an advertisement</Link>. It is free.
          </p>
        </div>

        <ul className="hero-tags" aria-label="Browse by category">
          <svg className="rope" viewBox="0 0 600 40" preserveAspectRatio="none" aria-hidden="true" focusable="false">
            <path d="M0 8 Q300 40 600 8" />
          </svg>
          {tags.map((category, index) => (
            <li
              key={category.id}
              className="hang-pos"
              style={{ '--x': `${SLOTS[index].x}%`, '--y': `${SLOTS[index].y}px`, '--i': index, '--period': `${6 + index * 0.9}s`, '--amp': `${2.2 + (index % 2) * 0.9}deg` }}
            >
              <div className="hang">
                <Link className={`tag tag-${category.type}`} to={`/?category_id=${category.id}`}>
                  <span className="tag-hole" aria-hidden="true" />
                  {category.type === 'service' ? <ServiceIcon /> : <ProductIcon />}
                  <span className="tag-name">{category.name}</span>
                </Link>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
