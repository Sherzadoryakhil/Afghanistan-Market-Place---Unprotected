/** Simple outline icons for the social networks (decorative: the link carries the name). */
const PATHS = {
  facebook: <path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z" />,
  instagram: (
    <>
      <rect x="3.5" y="3.5" width="17" height="17" rx="5" />
      <circle cx="12" cy="12" r="4" />
      <circle cx="17.2" cy="6.8" r="0.8" fill="currentColor" />
    </>
  ),
  telegram: <path d="M21 4L3 11l6 2 2 6 3-4 5 4 2-15zM9 13l9-6" />,
  whatsapp: (
    <>
      <path d="M4 20l1.4-4.2A8 8 0 1 1 8.4 18.7L4 20z" />
      <path d="M9 9c0 3 3 6 6 6l1-2-2-1-1 .8c-.8-.4-1.6-1.2-2-2l.8-1-1-2L9 9z" />
    </>
  ),
  youtube: (
    <>
      <rect x="2.5" y="5.5" width="19" height="13" rx="4" />
      <path d="M10 9.5v5l4.5-2.5-4.5-2.5z" />
    </>
  ),
  x: <path d="M4 4l16 16M20 4L4 20" />,
};

export default function SocialIcon({ name }) {
  return (
    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
      {PATHS[name]}
    </svg>
  );
}
