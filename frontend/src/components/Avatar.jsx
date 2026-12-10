import { useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';

/** Foto profil akun yang login (dimuat lewat route berautentikasi); tanpa foto tampil inisial. */
export default function Avatar({ size = 36 }) {
  const { user, photoVersion } = useAuth();
  const [url, setUrl] = useState(null);
  const has = Boolean(user?.photoUrl);

  useEffect(() => {
    let revoked = false;
    let made = null;
    if (!has) return undefined;
    api('/me/photo', { as: 'blob' })
      .then((blob) => {
        if (revoked) return;
        made = URL.createObjectURL(blob);
        setUrl(made);
      })
      .catch(() => setUrl(null));
    return () => {
      revoked = true;
      if (made) URL.revokeObjectURL(made);
    };
  }, [has, photoVersion]);

  const initials = (user?.name || '?').split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
  const common = { width: size, height: size, borderRadius: '50%', flex: 'none' };
  if (has && url) return <img src={url} alt={`Foto ${user.name}`} style={{ ...common, objectFit: 'cover' }} />;
  return (
    <span aria-hidden="true" className="t-body-m" style={{ ...common, display: 'inline-grid', placeItems: 'center', background: 'var(--neutral-subtle)', color: 'var(--neutral-text-muted)', fontSize: size * 0.4 }}>
      {initials}
    </span>
  );
}
