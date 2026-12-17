import axios from 'axios';

const baseURL = import.meta.env.VITE_API_URL ?? 'http://localhost:8000';

/**
 * The one axios instance every API call goes through.
 *
 * withCredentials   : send the session cookie to the backend (a different
 *                     origin: port 8000 instead of 5173).
 * withXSRFToken     : copy the XSRF-TOKEN cookie into the X-XSRF-TOKEN header
 *                     on every request. Laravel compares the two (CSRF protection).
 *
 * There is NO token in localStorage. The login lives in an HttpOnly cookie
 * that JavaScript cannot read, so injected script cannot steal it.
 */
export const api = axios.create({
  baseURL,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

/** Asks Laravel to set the XSRF-TOKEN cookie. Call before login/register. */
export function ensureCsrf() {
  return api.get('/sanctum/csrf-cookie');
}

// 419 means the CSRF token or session expired. Get a fresh token and try the
// same request once more; if it fails again, give up and report the error.
api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const { config, response } = error;

    if (response?.status === 419 && config && !config._retried) {
      config._retried = true;
      await ensureCsrf();
      return api(config);
    }

    return Promise.reject(error);
  },
);
