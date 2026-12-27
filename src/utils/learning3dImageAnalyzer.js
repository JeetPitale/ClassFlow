/**
 * Browser-side visual feature & variant signature analyzer for 3D Learning.
 * Distinguishes:
 * - IR Obstacle Avoidance Module (compact horizontal PCB + left dark/clear diode pair)
 * - PIR Motion Sensor (white geodesic Fresnel dome)
 * - Ultrasonic HC-SR04 (twin horizontally separated silver cylinders + wide PCB)
 * - LiDAR Puck (centered dark circular optical housing + trim)
 * - Arduino Uno R3 SMD vs DIP (square center IC + cylindrical filter caps vs DIP-28)
 * - Industrial Yellow/Orange Sorting Machinery (recycling arm cells)
 * Never transmits teacher's private photo to external services.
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
  const fallback = {
    width: 0,
    height: 0,
    aspect_ratio: 1,
    foreground_aspect_ratio: 1,
    dominant_color: '#2563EB',
    accent_color: '#0EA5E9',
    dominant_colors: ['#2563EB'],
    pcb_score: 0,
    metallic_score: 0,
    dark_turret_score: 0,
    dark_ic_score: 0,
    orange_accent_score: 0,
    yellow_orange_machinery_score: 0,
    bilateral_dual_circle_score: 0,
    centered_circle_score: 0,
    lidar_puck_score: 0,
    front_ir_pair_score: 0,
    pir_dome_score: 0,
    arduino_smd_score: 0,
    arduino_dip_score: 0,
    browser_labels: [],
  };

  return new Promise((resolve) => {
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
          let machYellowCount = 0;
          let activeForeground = 0;
          let minFx = size, maxFx = 0, minFy = size, maxFy = 0;

          let leftMetal = 0, centerMetal = 0, rightMetal = 0;
          let leftEdgeDark = 0, leftEdgeBrightClear = 0, centerBlueBody = 0, rightSidePixels = 0;
          let centerDark = 0, outerDark = 0;
          let centerWhiteDome = 0, centerRegion = 0;
          let centerSquareDark = 0, midBarDark = 0, leftCapSilver = 0;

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
              const isStudioBg = v > 0.89 && s < 0.12;

              // Central white dome check (PIR HC-SR501 dome looks bright white inside PCB center while edges are darker/green)
              const distCenter = Math.hypot((x - size / 2) / (size / 2), (y - size / 2) / (size / 2));
              if (distCenter < 0.42) {
                centerRegion++;
                if (v > 0.72 && v < 0.96 && s < 0.18) centerWhiteDome++;
              }

              if (!isStudioBg) {
                activeForeground++;
                if (x < minFx) minFx = x;
                if (x > maxFx) maxFx = x;
                if (y < minFy) minFy = y;
                if (y > maxFy) maxFy = y;

                const isPcbTealBlue = h >= 150 && h <= 235 && s >= 0.30 && v >= 0.18 && v <= 0.85;
                const isPcbGreen = h >= 95 && h < 150 && s >= 0.30 && v >= 0.18 && v <= 0.78;
                if (isPcbTealBlue || isPcbGreen) pcbCount++;

                const isMetallic = s < 0.20 && v >= 0.42 && v <= 0.88;
                if (isMetallic) {
                  metalCount++;
                  if (y > size * 0.18 && y < size * 0.82) {
                    if (x >= size * 0.12 && x <= size * 0.42) leftMetal++;
                    else if (x > size * 0.42 && x < size * 0.58) centerMetal++;
                    else if (x >= size * 0.58 && x <= size * 0.88) rightMetal++;
                  }
                  if (x >= size * 0.24 && x <= size * 0.46 && y >= size * 0.55) leftCapSilver++;
                }

                const isDark = v < 0.26 && s < 0.45;
                if (isDark) {
                  darkCount++;
                  if (distCenter < 0.62) centerDark++;
                  else outerDark++;
                  if (x > size * 0.44 && x < size * 0.68 && y > size * 0.45 && y < size * 0.72) centerSquareDark++;
                  if (x > size * 0.38 && x < size * 0.82 && y > size * 0.45 && y < size * 0.75) midBarDark++;
                }

                if (h >= 12 && h <= 48 && s >= 0.45 && v >= 0.35) {
                  orangeCount++;
                }
                if (h >= 22 && h <= 55 && s >= 0.52 && v >= 0.45) {
                  machYellowCount++;
                }

                // Compact horizontal MH-B / FC-51 IR Sensor front diode layout check
                if (y > size * 0.32 && y < size * 0.68) {
                  if (x >= size * 0.14 && x <= size * 0.34) {
                    if (v < 0.28) leftEdgeDark++;
                    else if (v >= 0.58 && s < 0.22) leftEdgeBrightClear++;
                  }
                  if (x > size * 0.34 && x < size * 0.76 && isPcbTealBlue) centerBlueBody++;
                  if (x >= size * 0.74 && x <= size * 0.90 && isMetallic) rightSidePixels++;
                }

                const qr = Math.round(r / 32) * 32;
                const qg = Math.round(g / 32) * 32;
                const qb = Math.round(b / 32) * 32;
                const key = `${qr},${qg},${qb}`;
                buckets.set(key, (buckets.get(key) || 0) + 1);
              }
            }
          }

          const denom = Math.max(1, activeForeground);
          const fgW = Math.max(1, maxFx - minFx);
          const fgH = Math.max(1, maxFy - minFy);
          const fgAspect = Number((fgW / fgH).toFixed(2));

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
          const centerValley = Math.max(0, 1 - centerMetal / (avgWingMetal * 0.65));
          const bilateralDual = metalCount > 40 ? Math.min(1, lrBalance * centerValley * ((leftMetal + rightMetal) / denom) * 2.5) : 0;

          const darkRatio = darkCount / denom;
          const centeredDarkRatio = centerDark / Math.max(1, centerDark + outerDark);
          const centeredCircle = darkRatio > 0.22 ? Math.min(1, centeredDarkRatio * 1.15) : 0;
          const lidarPuck = (darkRatio >= 0.28 && centeredCircle >= 0.50 && pcbCount / denom < 0.20) ? Math.min(1, centeredCircle * 0.9) : 0;

          // IR Obstacle module: strong horizontal PCB + both dark and clear/bright front LED diodes + NOT twin silver cans
          const pcbScore = pcbCount / denom;
          const hasDualFrontIr = leftEdgeDark > 12 && leftEdgeBrightClear > 12 && centerBlueBody > 60;
          const irPairScore = hasDualFrontIr && bilateralDual < 0.40
            ? Math.min(0.95, 0.55 + Math.min(0.25, rightSidePixels > 8 ? 0.18 : 0.08) + Math.min(0.15, pcbScore * 0.35))
            : 0;

          // PIR Dome: prominent bright dome inside center + non-blue green/white PCB
          const domeCoverage = centerWhiteDome / Math.max(1, centerRegion);
          const pirDomeScore = domeCoverage > 0.42 && leftEdgeDark < 15 && bilateralDual < 0.35
            ? Math.min(0.92, domeCoverage * 1.15)
            : 0;

          // Arduino SMD vs DIP cues
          const smdScore = pcbScore >= 0.20 && leftCapSilver > 18 && centerSquareDark > 10 ? 0.72 : 0.30;
          const dipScore = pcbScore >= 0.20 && midBarDark > 60 && leftCapSilver < 15 ? 0.72 : 0.30;

          URL.revokeObjectURL(url);
          resolve({
            width: img.naturalWidth || size,
            height: img.naturalHeight || size,
            aspect_ratio: Number(((img.naturalWidth || 1) / Math.max(1, img.naturalHeight || 1)).toFixed(2)),
            foreground_aspect_ratio: fgAspect,
            dominant_color: sortedColors[0] || '#2563EB',
            accent_color: sortedColors[1] || sortedColors[0] || '#0EA5E9',
            dominant_colors: sortedColors.length ? sortedColors : ['#2563EB'],
            pcb_score: Number(pcbScore.toFixed(3)),
            metallic_score: Number((metalCount / denom).toFixed(3)),
            dark_turret_score: Number(darkRatio.toFixed(3)),
            dark_ic_score: Number(darkRatio.toFixed(3)),
            orange_accent_score: Number((orangeCount / denom).toFixed(3)),
            yellow_orange_machinery_score: Number((machYellowCount / denom).toFixed(3)),
            bilateral_dual_circle_score: Number(bilateralDual.toFixed(3)),
            centered_circle_score: Number(centeredCircle.toFixed(3)),
            lidar_puck_score: Number(lidarPuck.toFixed(3)),
            front_ir_pair_score: Number(irPairScore.toFixed(3)),
            pir_dome_score: Number(pirDomeScore.toFixed(3)),
            arduino_smd_score: Number(smdScore.toFixed(3)),
            arduino_dip_score: Number(dipScore.toFixed(3)),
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
