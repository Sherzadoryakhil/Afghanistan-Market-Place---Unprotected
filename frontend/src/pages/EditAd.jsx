import { useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { deleteImage, fetchAd, fetchCategories, fetchLocations, updateAd, uploadImages } from '../api/ads.js';
import { describeError, imageMessage } from '../api/errors.js';
import { useAuth } from '../auth/useAuth.js';
import AdForm from '../components/AdForm.jsx';
import ImageManager from '../components/ImageManager.jsx';
import { useRequest } from '../hooks/useRequest.js';

export default function EditAd() {
  const { id } = useParams();
  const { user } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const [files, setFiles] = useState([]);
  const [notice, setNotice] = useState(location.state?.notice ?? '');
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [photoError, setPhotoError] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [uploading, setUploading] = useState(false);
  // After photos are added or deleted, the server's newer version of the ad is kept here.
  const [adOverride, setAdOverride] = useState(null); // { id, ad }

  const { loading, data, error } = useRequest(async (signal) => {
    const [found, cats, locs] = await Promise.all([fetchAd(id, signal), fetchCategories(signal), fetchLocations(signal)]);
    return { ad: found, categories: cats, locations: locs };
  }, id);

  const ad = adOverride?.id === id ? adOverride.ad : (data?.ad ?? null);
  const categories = data?.categories ?? [];
  const locations = data?.locations ?? [];
  const state = error ? (error.response?.status === 404 ? 'notfound' : 'error') : loading ? 'loading' : 'ready';

  if (state === 'loading') return <p className="muted">Loading…</p>;

  if (state === 'notfound') {
    return (
      <section>
        <h1>Advertisement not found</h1>
        <p className="muted">It may have been removed or deleted.</p>
        <Link to="/my-ads">Back to my advertisements</Link>
      </section>
    );
  }

  if (state === 'error') {
    return (
      <p className="alert" role="alert">
        Could not load this advertisement. Please try again.
      </p>
    );
  }

  // A convenience message only. The backend refuses edits by anybody else (403).
  if (ad.seller?.id !== user.id) {
    return (
      <section>
        <h1>Not your advertisement</h1>
        <p className="muted">You can only edit advertisements that you posted.</p>
        <Link to="/">Back to all advertisements</Link>
      </section>
    );
  }

  async function handleSave(values) {
    setSubmitting(true);
    setNotice('');
    setProblem({ message: '', fields: {} });

    try {
      await updateAd(ad.id, values);
      navigate(`/ads/${ad.id}`);
    } catch (error) {
      setProblem(describeError(error));
      setSubmitting(false);
    }
  }

  async function handleUpload() {
    if (files.length === 0) return;
    setUploading(true);
    setPhotoError('');
    setNotice('');

    try {
      const updated = await uploadImages(ad.id, files);
      setAdOverride({ id, ad: updated });
      setFiles([]);
    } catch (error) {
      const { message, fields } = describeError(error);
      setPhotoError(imageMessage(fields) || message);
    } finally {
      setUploading(false);
    }
  }

  async function handleDeletePhoto(imageId) {
    if (!window.confirm('Delete this photo?')) return;
    setPhotoError('');

    try {
      await deleteImage(ad.id, imageId);
      setAdOverride({ id, ad: { ...ad, images: ad.images.filter((image) => image.id !== imageId) } });
    } catch (error) {
      setPhotoError(describeError(error).message);
    }
  }

  return (
    <section className="card form-page">
      <h1>Edit advertisement</h1>

      {notice && (
        <p className="alert" role="alert">
          {notice}
        </p>
      )}

      <h2 className="section-title">Photos</h2>
      <ImageManager
        existing={ad.images ?? []}
        files={files}
        onFilesChange={setFiles}
        onDeleteExisting={handleDeletePhoto}
        disabled={uploading}
        serverError={photoError}
      />
      {files.length > 0 && (
        <button type="button" className="button button-secondary" onClick={handleUpload} disabled={uploading}>
          {uploading ? 'Uploading…' : `Upload ${files.length} photo${files.length === 1 ? '' : 's'}`}
        </button>
      )}

      <h2 className="section-title">Details</h2>
      <AdForm
        initial={{
          type: ad.type,
          title: ad.title,
          description: ad.description,
          price: ad.price,
          category_id: ad.category?.id,
          location_id: ad.location?.id,
        }}
        categories={categories}
        locations={locations}
        lockedType
        errors={problem.fields}
        formError={problem.message && Object.keys(problem.fields).length === 0 ? problem.message : ''}
        submitting={submitting}
        submitLabel="Save changes"
        onSubmit={handleSave}
      />
    </section>
  );
}
