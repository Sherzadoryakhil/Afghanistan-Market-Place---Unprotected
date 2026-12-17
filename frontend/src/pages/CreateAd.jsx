import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { createAd, fetchCategories, fetchLocations, uploadImages } from '../api/ads.js';
import { describeError, imageMessage } from '../api/errors.js';
import AdForm from '../components/AdForm.jsx';
import ImageManager from '../components/ImageManager.jsx';

export default function CreateAd() {
  const navigate = useNavigate();
  const [categories, setCategories] = useState([]);
  const [locations, setLocations] = useState([]);
  const [files, setFiles] = useState([]);
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [submitting, setSubmitting] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);

  useEffect(() => {
    const controller = new AbortController();

    Promise.all([fetchCategories(controller.signal), fetchLocations(controller.signal)])
      .then(([cats, locs]) => {
        setCategories(cats);
        setLocations(locs);
      })
      .catch(() => {
        if (!controller.signal.aborted) setLoadFailed(true);
      });

    return () => controller.abort();
  }, []);

  async function handleSubmit(values) {
    setSubmitting(true);
    setProblem({ message: '', fields: {} });

    let ad;
    try {
      ad = await createAd(values);
    } catch (error) {
      setProblem(describeError(error));
      setSubmitting(false);
      return;
    }

    // The ad exists now. Photos are a second request.
    if (files.length > 0) {
      try {
        await uploadImages(ad.id, files);
      } catch (error) {
        const { message, fields } = describeError(error);
        navigate(`/ads/${ad.id}/edit`, {
          replace: true,
          state: { notice: `Your advertisement was created, but the photos were not uploaded: ${imageMessage(fields) || message}` },
        });
        return;
      }
    }

    navigate(`/ads/${ad.id}`, { replace: true });
  }

  if (loadFailed) {
    return (
      <p className="alert" role="alert">
        Could not load the categories. Check that the backend is running and reload the page.
      </p>
    );
  }

  return (
    <section className="card form-page">
      <h1>Post an advertisement</h1>
      <AdForm
        initial={{}}
        categories={categories}
        locations={locations}
        errors={problem.fields}
        formError={problem.message && Object.keys(problem.fields).length === 0 ? problem.message : ''}
        submitting={submitting}
        submitLabel="Publish"
        onSubmit={handleSubmit}
        extra={<ImageManager files={files} onFilesChange={setFiles} disabled={submitting} />}
      />
    </section>
  );
}
