import qrcode from 'qrcode-generator';
import { useMemo } from 'react';

/** QR sebagai SVG (tanpa innerHTML). Selalu hitam di atas putih dengan zona tenang 4 modul supaya terbaca saat dicetak. */
export default function QrCode({ value, size = 112, label = 'Kode QR' }) {
  const { count, path } = useMemo(() => {
    const qr = qrcode(0, 'M');
    qr.addData(value);
    qr.make();
    const n = qr.getModuleCount();
    let d = '';
    for (let r = 0; r < n; r += 1) {
      for (let c = 0; c < n; c += 1) {
        if (qr.isDark(r, c)) d += `M${c} ${r}h1v1h-1z`;
      }
    }
    return { count: n, path: d };
  }, [value]);
  const box = count + 8;
  return (
    <svg className="qr" width={size} height={size} viewBox={`-4 -4 ${box} ${box}`} role="img" aria-label={label} shapeRendering="crispEdges">
      <rect x="-4" y="-4" width={box} height={box} fill="#fff" />
      <path d={path} fill="#000" />
    </svg>
  );
}
