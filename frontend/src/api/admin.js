import { api } from './client.js';

/** Removes empty values so the URL stays short. */
function clean(params) {
  return Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined),
  );
}

// Every call here is answered only for an active administrator.
// For anybody else the backend says 401 or 403, whatever this code does.

export async function fetchStats(signal) {
  const response = await api.get('/api/admin/stats', { signal });
  return response.data.data;
}

export async function fetchAdminUsers(params, signal) {
  const response = await api.get('/api/admin/users', { params: clean(params), signal });
  return response.data; // { data, links, meta }
}

export async function setUserStatus(id, status) {
  const response = await api.patch(`/api/admin/users/${encodeURIComponent(id)}/status`, { status });
  return response.data.data;
}

export async function fetchAdminAds(params, signal) {
  const response = await api.get('/api/admin/advertisements', { params: clean(params), signal });
  return response.data;
}

export async function removeAdvertisement(id, reason) {
  const response = await api.post(`/api/admin/advertisements/${encodeURIComponent(id)}/remove`, { reason });
  return response.data.data;
}

export async function restoreAdvertisement(id) {
  const response = await api.post(`/api/admin/advertisements/${encodeURIComponent(id)}/restore`);
  return response.data.data;
}

export async function fetchLogs(params, signal) {
  const response = await api.get('/api/admin/activity-logs', { params: clean(params), signal });
  return response.data; // { data, meta }
}
