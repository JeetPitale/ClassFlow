/**
 * Browser-side visual feature analyzer for 3D Learning photo uploads.
 * Runs purely locally in <40ms via HTML5 Canvas without requiring external APIs.
 * Computes dominant colors and structural color-geometry signatures that assist
 * recognition alongside filename hints or optional Cloud Vision adapters.
 */

function toHex(r, g, b) {
  return (
    '#' +
    [r, g, b]
      .map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0'))
      .join('')
  );
}

function rgbToHsv(r, g, b) {
  const rn = r / 255;
  const gn = g / 255;
  const bn = b / 255;
  const max = Math.max(rn, gn, bn);
  const min = Math.min(rn, gn, bn);
  const d = max - min;
  let h = 0;
  if (d !== 0) {
    if (max === rn) h = ((gn - bn) / d) % 6;
    else if (max === gn) h = (bn - rn) / d + 2;
    else h = (rn - gn) / d + 4;
    h *= 60;
    if (h < 0) h += 360;
  }
  const s = max === 0 ? 0 : d / max;
  return { h, s, v: max };
}

export async function analyzePhotoFile(file) {
  return new Promise((resolve) => {
    const fallback = {
      width: 0,
      height: 0,
      aspect_ratio: 1,
      dominant_color: '#2563EB',
      accent_color: '#0EA5E9',
      dominant_colors: ['#2563EB'],
      pcb_score: 0,
      metallic_score: 0,
      dark_turret_score: 0,
      dark_ic_score: 0,
      orange_accent_score: 0,
      bilateral_dual_circle_score: 0,
      centered_circle_score: 0,
      browser_labels: [],
    };

    try {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        try {
          const size = 96;
          const canvas = document.createElement('canvas');
          canvas.width = size;
          canvas.height = size;
          const ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, size, size);
          const data = ctx.getImageData(0, 0, size, size).data;

          let pcbCount = 0;
          let metalCount = 0;
          let darkCount = 0;
          let orangeCount = 0;
          let activeForeground = 0;
          let leftMetal = 0;
          let centerMetal = 0;
          let rightMetal = 0;
          let centerDark = 0;
          let outerDark = 0;
          const buckets = new Map();

          for (let y = 0; y < size; y++) {
            for (let x = 0; x < size; x++) {
              const i = (y * size + x) * 4;
              const r = data[i];
              const g = data[i + 1];
              const b = data[i + 2];
              const a = data[i + 3];
              if (a < 20) continue;

              const { h, s, v } = rgbToHsv(r, g, b);

              // Skip washed-out near-white studio background from foreground metrics
              const isStudioBg = v > 0.88 && s < 0.14;
              if (!isStudioBg) {
                activeForeground++;

                // PCB teal / blue / green range
                const isPcbTealBlue = h >= 150 && h <= 235 && s >= 0.30 && v >= 0.18 && v <= 0.85;
                const isPcbGreen = h >= 95 && h < 150 && s >= 0.30 && v >= 0.18 && v <= 0.78;
                if (isPcbTealBlue || isPcbGreen) pcbCount++;

                // Metallic silver/grey cylinder/USB shell (distinguish dual left/right transducers from single center hub)
                const isMetallic = s < 0.18 && v >= 0.42 && v <= 0.88;
                if (isMetallic) {
                  metalCount++;
                  if (y > size * 0.18 && y < size * 0.82) {
                    if (x >= size * 0.12 && x <= size * 0.42) leftMetal++;
                    else if (x > size * 0.42 && x < size * 0.58) centerMetal++;
                    else if (x >= size * 0.58 && x <= size * 0.88) rightMetal++;
                  }
                }

                // Matte black / charcoal IC / LiDAR turret housing
                const isDark = v < 0.25 && s < 0.45;
                if (isDark) {
                  darkCount++;
                  const dx = (x - size / 2) / (size / 2);
                  const dy = (y - size / 2) / (size / 2);
                  const dist = Math.sqrt(dx * dx + dy * dy);
                  if (dist < 0.65) centerDark++;
                  else outerDark++;
                }

                // Warm copper/orange/amber trim (e.g. optical sensor core or brass ring)
                if (h >= 12 && h <= 45 && s >= 0.45 && v >= 0.35) {
                  orangeCount++;
                }

                // Bucket quantized colors for palette extraction
                const qr = Math.round(r / 32) * 32;
                const qg = Math.round(g / 32) * 32;
                const qb = Math.round(b / 32) * 32;
                const key = `${qr},${qg},${qb}`;
                buckets.set(key, (buckets.get(key) || 0) + 1);
              }
            }
          }

          const denom = Math.max(1, activeForeground);
          const sortedColors = [...buckets.entries()]
            .sort((a, b) => b[1] - a[1])
            .slice(0, 4)
            .map(([k]) => {
              const [r, g, b] = k.split(',').map(Number);
              return toHex(r, g, b);
            });

          const lrMin = Math.min(leftMetal, rightMetal);
          const lrMax = Math.max(1, Math.max(leftMetal, rightMetal));
          const lrBalance = lrMin / lrMax;
          const avgWingMetal = Math.max(1, (leftMetal + rightMetal) / 2);
          // Separate left & right cylinders have a low metallic ratio across the center gap
          const centerValley = Math.max(0, 1 - (centerMetal / (avgWingMetal * 0.65)));
          const bilateralDual = metalCount > 40 ? Math.min(1, lrBalance * centerValley * ((leftMetal + rightMetal) / denom) * 2.5) : 0;

          const centeredDarkRatio = centerDark / Math.max(1, centerDark + outerDark);
          const darkRatio = darkCount / denom;
          const centeredCircle = darkRatio > 0.22 ? Math.min(1, centeredDarkRatio * 1.15) : 0;

          URL.revokeObjectURL(url);
          resolve({
            width: img.naturalWidth || size,
            height: img.naturalHeight || size,
            aspect_ratio: Number(((img.naturalWidth || 1) / Math.max(1, img.naturalHeight || 1)).toFixed(2)),
            dominant_color: sortedColors[0] || '#2563EB',
            accent_color: sortedColors[1] || sortedColors[0] || '#0EA5E9',
            dominant_colors: sortedColors.length ? sortedColors : ['#2563EB'],
            pcb_score: Number((pcbCount / denom).toFixed(3)),
            metallic_score: Number((metalCount / denom).toFixed(3)),
            dark_turret_score: Number(darkRatio.toFixed(3)),
            dark_ic_score: Number(darkRatio.toFixed(3)),
            orange_accent_score: Number((orangeCount / denom).toFixed(3)),
            bilateral_dual_circle_score: Number(bilateralDual.toFixed(3)),
            centered_circle_score: Number(centeredCircle.toFixed(3)),
            browser_labels: [],
          });
        } catch {
          URL.revokeObjectURL(url);
          resolve(fallback);
        }
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        resolve(fallback);
      };
      img.src = url;
    } catch {
      resolve(fallback);
    }
  });
}
