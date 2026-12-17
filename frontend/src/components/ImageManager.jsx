import { useEffect, useMemo, useState } from 'react';

export const MAX_IMAGES = 5;
const MAX_BYTES = 2 * 1024 * 1024; // 2 MB, same as the backend
const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Photo picker. The checks here (type, size, count) only save the visitor a
 * wasted upload. The backend checks everything again, including the real
 * content of the file, and re-encodes every picture (REQ-30).
 *
 * existing : photos already on the server  [{ id, url }]
 * files    : newly chosen File objects (state is kept by the parent)
 */
export default function ImageManager({ existing = [], files, onFilesChange, onDeleteExisting, disabled, serverError }) {
  const [localError, setLocalError] = useState('');

  const room = MAX_IMAGES - existing.length;

  // Temporary browser addresses to preview chosen files; released afterwards.
  const previews = useMemo(() => files.map((file) => URL.createObjectURL(file)), [files]);
  useEffect(() => () => previews.forEach((url) => URL.revokeObjectURL(url)), [previews]);

  function handlePick(event) {
    const picked = Array.from(event.target.files ?? []);
    event.target.value = ''; // lets the same file be chosen again later

    const problems = [];
    const accepted = [];

    for (const file of picked) {
      if (!ALLOWED.includes(file.type)) {
        problems.push(`"${file.name}" is not a JPG, PNG or WebP picture.`);
      } else if (file.size > MAX_BYTES) {
        problems.push(`"${file.name}" is larger than 2 MB.`);
      } else {
        accepted.push(file);
      }
    }

    const combined = [...files, ...accepted];
    if (combined.length > room) {
      problems.push(`At most ${MAX_IMAGES} photos per advertisement.`);
    }

    setLocalError(problems.join(' '));
    onFilesChange(combined.slice(0, Math.max(room, 0)));
  }

  function removeNew(index) {
    setLocalError('');
    onFilesChange(files.filter((_, i) => i !== index));
  }

  const error = localError || serverError;

  return (
    <fieldset className="photos" disabled={disabled}>
      <legend>Photos (up to {MAX_IMAGES}, JPG/PNG/WebP, 2 MB each)</legend>

      {(existing.length > 0 || files.length > 0) && (
        <ul className="photo-list">
          {existing.map((image) => (
            <li key={`old-${image.id}`} className="photo-item">
              <img src={image.url} alt="Uploaded photo" />
              {onDeleteExisting && (
                <button type="button" className="photo-remove" onClick={() => onDeleteExisting(image.id)} aria-label="Delete this photo">
                  ×
                </button>
              )}
            </li>
          ))}
          {files.map((file, index) => (
            <li key={`new-${file.name}-${file.lastModified}-${index}`} className="photo-item photo-new">
              <img src={previews[index]} alt={`Selected: ${file.name}`} />
              <button type="button" className="photo-remove" onClick={() => removeNew(index)} aria-label={`Remove ${file.name}`}>
                ×
              </button>
            </li>
          ))}
        </ul>
      )}

      {room > 0 ? (
        <input type="file" accept="image/jpeg,image/png,image/webp" multiple onChange={handlePick} aria-label="Choose photos" />
      ) : (
        <p className="muted">This advertisement already has {MAX_IMAGES} photos. Delete one to add another.</p>
      )}

      {error && (
        <small className="error-text" role="alert">
          {error}
        </small>
      )}
    </fieldset>
  );
}
