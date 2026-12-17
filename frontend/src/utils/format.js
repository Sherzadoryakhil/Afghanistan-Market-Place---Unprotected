/**
 * Price from the API is a text like "25000.00", or null for a service
 * without a price (decision D-10).
 * The currency is not named in the SRS; we show Afghani (AFN) as an assumption.
 */
export function formatPrice(price) {
  if (price === null || price === undefined) return 'Contact seller';

  const amount = Number(price);
  if (Number.isNaN(amount)) return 'Contact seller';
  if (amount === 0) return 'Free';

  const hasDecimals = !Number.isInteger(amount);
  return `${amount.toLocaleString('en-US', {
    minimumFractionDigits: hasDecimals ? 2 : 0,
    maximumFractionDigits: 2,
  })} AFN`;
}

export function formatDate(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  return date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function typeLabel(type) {
  return type === 'service' ? 'Service' : 'Product';
}

export function formatDateTime(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  return date.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}
