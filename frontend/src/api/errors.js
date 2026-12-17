/**
 * Turns any axios error into something a form can show:
 *   message : one sentence for the whole form
 *   fields  : { fieldName: 'first error message' } from a 422 answer
 */
export function describeError(error) {
  const response = error?.response;

  if (!response) {
    return {
      message: 'Cannot reach the server. Check that the backend is running.',
      fields: {},
    };
  }

  const data = response.data ?? {};

  if (response.status === 422) {
    const fields = {};
    for (const [name, messages] of Object.entries(data.errors ?? {})) {
      fields[name] = Array.isArray(messages) ? messages[0] : String(messages);
    }
    return { message: 'Please correct the highlighted fields.', fields };
  }

  if (response.status === 429) {
    return { message: data.message || 'Too many attempts. Please wait a moment.', fields: {} };
  }

  if (response.status === 419) {
    return { message: 'Your session expired. Reload the page and try again.', fields: {} };
  }

  if (response.status === 403 || response.status === 401) {
    return { message: data.message || 'You are not allowed to do this.', fields: {} };
  }

  return { message: 'Something went wrong. Please try again.', fields: {} };
}

/** First message about a photo problem, from errors like { "images.0": "..." }. */
export function imageMessage(fields) {
  const key = Object.keys(fields).find((name) => name === 'images' || name.startsWith('images.'));
  return key ? fields[key] : '';
}
