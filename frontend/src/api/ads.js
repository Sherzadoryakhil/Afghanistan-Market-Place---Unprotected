import { api } from './client.js';

// Laravel API Resources wrap lists and objects in { data: ... }.
// Paginated lists also carry { links, meta }.

/** Removes empty values so the URL stays short: ?q=&type= becomes nothing. */
function clean(params) {
  return Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined),
  );
}

// ---------- public ----------

export async function fetchAds(params, signal) {
  const response = await api.get('/api/advertisements', { params: clean(params), signal });
  return response.data; // { data, links, meta }
}

export async function fetchAd(id, signal) {
  const response = await api.get(`/api/advertisements/${encodeURIComponent(id)}`, { signal });
  return response.data.data;
}

export async function fetchCategories(signal) {
  const response = await api.get('/api/categories', { signal });
  return response.data.data;
}

export async function fetchLocations(signal) {
  const response = await api.get('/api/locations', { signal });
  return response.data.data;
}

// ---------- logged in ----------

export async function fetchMyAds(params, signal) {
  const response = await api.get('/api/my/advertisements', { params: clean(params), signal });
  return response.data; // { data, links, meta }
}

export async function createAd(values) {
  const response = await api.post('/api/advertisements', values);
  return response.data.data;
}

export async function updateAd(id, values) {
  const response = await api.put(`/api/advertisements/${encodeURIComponent(id)}`, values);
  return response.data.data;
}

export async function deleteAd(id) {
  await api.delete(`/api/advertisements/${encodeURIComponent(id)}`);
}

/** Sends photos as multipart form data. Returns the updated advertisement. */
export async function uploadImages(adId, files) {
  const body = new FormData();
  files.forEach((file) => body.append('images[]', file));

  const response = await api.post(`/api/advertisements/${encodeURIComponent(adId)}/images`, body);
  return response.data.data;
}

export async function deleteImage(adId, imageId) {
  await api.delete(`/api/advertisements/${encodeURIComponent(adId)}/images/${encodeURIComponent(imageId)}`);
}
