/**
 * Client-Side 3D Model Archive Validator & Inspector (GLB / glTF / ZIP)
 * - Validates file size, extensions, safe archive paths, and embedded URI references
 * - Uses Three.js GLTFLoader + LoadingManager to verify geometry & textures load cleanly
 * - Extracts sub-mesh names, centers, and bounds for immediate preview and hotspot binding
 */

import * as THREE from 'three';
import JSZip from 'jszip';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';

export const MAX_MODEL_BYTES = 16 * 1024 * 1024;
export const MAX_UNCOMPRESSED_BYTES = 40 * 1024 * 1024;
export const MAX_ZIP_ENTRIES = 150;

const ALLOWED_ARCHIVE_EXTS = new Set([
  'gltf', 'glb', 'bin', 'png', 'jpg', 'jpeg', 'webp', 'ktx2', 'txt', 'md', 'license',
]);
const BLOCKED_PROTOCOL_RE = /^(https?:|ftp:|ftps:|file:|javascript:|vbscript:|ws:|wss:|\/\/)/i;
const ALLOWED_DATA_URI_RE = /^data:(model\/gltf-binary|application\/octet-stream|application\/gltf-buffer|image\/png|image\/jpe?g|image\/webp);base64,[A-Za-z0-9+/=\s]+$/i;

function isSafeRelativePath(p) {
  if (!p || p.includes('\0') || p.includes('\\') || p.startsWith('/') || p.includes(':')) {
    return false;
  }
  return !p.split('/').some((seg) => seg === '..');
}

function validateGltfJsonReferences(gltf, archiveKeys = null, mustBeSelfContained = true, baseDir = '') {
  if (!gltf || typeof gltf !== 'object' || !gltf.asset?.version) {
    return { ok: false, error: 'Invalid glTF structure: missing asset.version.' };
  }
  const meshes = Array.isArray(gltf.meshes) ? gltf.meshes : [];
  if (meshes.length === 0 || !meshes.some((m) => Array.isArray(m?.primitives) && m.primitives.length > 0)) {
    return { ok: false, error: 'Uploaded 3D file contains no renderable mesh geometry.' };
  }

  const refs = [
    ...(Array.isArray(gltf.buffers) ? gltf.buffers : []),
    ...(Array.isArray(gltf.images) ? gltf.images : []),
  ];

  for (const ref of refs) {
    if (!ref || typeof ref !== 'object' || !ref.uri) continue;
    const uri = String(ref.uri).trim();
    if (!uri) continue;

    if (BLOCKED_PROTOCOL_RE.test(uri)) {
      return { ok: false, error: `Unsafe external reference blocked inside glTF: ${uri}` };
    }
    if (/^data:/i.test(uri)) {
      if (!ALLOWED_DATA_URI_RE.test(uri)) {
        return { ok: false, error: 'Unsupported or unsafe embedded data: URI inside glTF.' };
      }
      continue;
    }

    const decoded = decodeURIComponent(uri);
    if (mustBeSelfContained) {
      return {
        ok: false,
        error: `Standalone file references external resource "${decoded}". Package the .gltf, .bin, and textures inside a .zip archive or upload a self-contained .glb.`,
      };
    }
    if (!isSafeRelativePath(decoded)) {
      return { ok: false, error: `Unsafe relative path referenced by glTF: ${decoded}` };
    }

    const resolved = (baseDir + decoded).replace(/^\.\//, '').replace(/\/+/g, '/');
    const tail = resolved.split('/').pop();
    if (archiveKeys && !archiveKeys.has(resolved) && !archiveKeys.has(tail)) {
      return {
        ok: false,
        error: `Missing buffer or texture referenced in glTF: "${decoded}" is absent from the ZIP archive.`,
      };
    }
  }

  return { ok: true };
}

export async function validateAndInspectModelFile(file) {
  if (!file) {
    return { ok: false, error: 'Please select a .glb, .gltf, or glTF .zip archive.' };
  }

  const ext = file.name.split('.').pop()?.toLowerCase() || '';
  if (!['glb', 'gltf', 'zip'].includes(ext)) {
    return { ok: false, error: 'Only .glb, .gltf, or .zip (glTF + textures/buffers archive) are supported.' };
  }
  if (file.size < 16 || file.size > MAX_MODEL_BYTES) {
    return { ok: false, error: `"${file.name}" must be non-empty and under 16 MB.` };
  }

  const buf = await file.arrayBuffer();
  const u8 = new Uint8Array(buf);
  const blobUrls = [];
  const cleanup = () => {
    blobUrls.forEach((u) => URL.revokeObjectURL(u));
  };

  try {
    let rootUrl = '';
    const fileUrlMap = new Map();
    let baseDir = '';

    if (ext === 'glb') {
      const magic = String.fromCharCode(u8[0], u8[1], u8[2], u8[3]);
      if (magic !== 'glTF' || u8.byteLength < 20) {
        return { ok: false, error: 'Invalid binary .glb header signature.' };
      }
      const dv = new DataView(buf);
      const version = dv.getUint32(4, true);
      const totalLen = dv.getUint32(8, true);
      const chunkLen = dv.getUint32(12, true);
      const chunkType = dv.getUint32(16, true);
      if (version !== 2 || totalLen > u8.byteLength || chunkType !== 0x4e4f534a || 20 + chunkLen > u8.byteLength) {
        return { ok: false, error: 'Invalid GLB v2 JSON chunk structure.' };
      }
      const jsonText = new TextDecoder().decode(u8.subarray(20, 20 + chunkLen));
      const parsed = JSON.parse(jsonText);
      const refCheck = validateGltfJsonReferences(parsed, null, true);
      if (!refCheck.ok) {
        return refCheck;
      }
      rootUrl = URL.createObjectURL(new Blob([buf], { type: 'model/gltf-binary' }));
      blobUrls.push(rootUrl);
    } else if (ext === 'gltf') {
      const parsed = JSON.parse(new TextDecoder().decode(u8));
      const refCheck = validateGltfJsonReferences(parsed, null, true);
      if (!refCheck.ok) {
        return refCheck;
      }
      rootUrl = URL.createObjectURL(new Blob([buf], { type: 'model/gltf+json' }));
      blobUrls.push(rootUrl);
    } else {
      if (u8[0] !== 0x50 || u8[1] !== 0x4b) {
        return { ok: false, error: 'Uploaded archive is not a valid ZIP package.' };
      }
      const zip = await JSZip.loadAsync(buf);
      const entries = Object.values(zip.files).filter((f) => !f.dir);
      if (entries.length > MAX_ZIP_ENTRIES) {
        return { ok: false, error: `Archive exceeds maximum ${MAX_ZIP_ENTRIES} entries.` };
      }

      const archiveKeys = new Set();
      let totalUncompressed = 0;
      let rootEntryName = '';
      let rootExt = '';
      let rootBytes = null;

      for (const entry of entries) {
        if (!entry.name || entry.name.startsWith('__MACOSX/') || entry.name === '.DS_Store' || entry.name.endsWith('/.DS_Store')) {
          continue;
        }
        if (!isSafeRelativePath(entry.name)) {
          return { ok: false, error: `Unsafe archive path rejected: ${entry.name}` };
        }
        const clean = entry.name.replace(/^\.\//, '');
        const entryExt = clean.split('.').pop()?.toLowerCase() || '';
        if (entryExt && !ALLOWED_ARCHIVE_EXTS.has(entryExt)) {
          return { ok: false, error: `Disallowed file type inside archive: ${clean}` };
        }

        const entryBuf = await entry.async('arraybuffer');
        totalUncompressed += entryBuf.byteLength;
        if (totalUncompressed > MAX_UNCOMPRESSED_BYTES) {
          return { ok: false, error: 'Uncompressed archive contents exceed 40 MB safety limit.' };
        }

        const norm = clean.replace(/\/+/g, '/');
        archiveKeys.add(norm);
        archiveKeys.add(norm.split('/').pop());

        const mime =
          entryExt === 'gltf' ? 'model/gltf+json' :
          entryExt === 'glb' ? 'model/gltf-binary' :
          entryExt === 'bin' ? 'application/octet-stream' :
          entryExt === 'png' ? 'image/png' :
          entryExt === 'jpg' || entryExt === 'jpeg' ? 'image/jpeg' :
          entryExt === 'webp' ? 'image/webp' : 'application/octet-stream';

        const url = URL.createObjectURL(new Blob([entryBuf], { type: mime }));
        blobUrls.push(url);
        fileUrlMap.set(norm, url);
        fileUrlMap.set(norm.split('/').pop(), url);

        if (!rootEntryName && (entryExt === 'gltf' || entryExt === 'glb')) {
          rootEntryName = norm;
          rootExt = entryExt;
          rootBytes = entryBuf;
        }
      }

      if (!rootEntryName || !rootBytes) {
        cleanup();
        return { ok: false, error: 'ZIP archive does not contain a .gltf or .glb 3D model file.' };
      }

      if (rootExt === 'gltf') {
        const parsed = JSON.parse(new TextDecoder().decode(new Uint8Array(rootBytes)));
        baseDir = rootEntryName.includes('/') ? rootEntryName.slice(0, rootEntryName.lastIndexOf('/') + 1) : '';
        const refCheck = validateGltfJsonReferences(parsed, archiveKeys, false, baseDir);
        if (!refCheck.ok) {
          cleanup();
          return refCheck;
        }
      } else {
        const ru8 = new Uint8Array(rootBytes);
        const dv = new DataView(rootBytes);
        const chunkLen = dv.getUint32(12, true);
        const parsed = JSON.parse(new TextDecoder().decode(ru8.subarray(20, 20 + chunkLen)));
        const refCheck = validateGltfJsonReferences(parsed, null, true);
        if (!refCheck.ok) {
          cleanup();
          return refCheck;
        }
      }
      rootUrl = fileUrlMap.get(rootEntryName);
    }

    const failedResources = [];
    const manager = new THREE.LoadingManager();
    manager.setURLModifier((url) => {
      if (BLOCKED_PROTOCOL_RE.test(url) && !url.startsWith('blob:') && !url.startsWith('data:')) {
        failedResources.push(url);
        return '';
      }
      if (fileUrlMap.size > 0) {
        const norm = decodeURIComponent(url.replace(/^blob:.*\//, '')).replace(/^\.\//, '');
        if (fileUrlMap.has(norm)) return fileUrlMap.get(norm);
        if (baseDir && fileUrlMap.has(baseDir + norm)) return fileUrlMap.get(baseDir + norm);
        const tail = norm.split('/').pop();
        if (fileUrlMap.has(tail)) return fileUrlMap.get(tail);
      }
      return url;
    });
    manager.onError = (url) => {
      failedResources.push(url);
    };

    const loader = new GLTFLoader(manager);
    const gltf = await new Promise((resolve, reject) => loader.load(rootUrl, resolve, undefined, reject));

    if (failedResources.length > 0) {
      cleanup();
      return {
        ok: false,
        error: `Failed to load referenced buffer/texture cleanly (${failedResources[0]}). Package all textures/buffers inside the ZIP archive.`,
      };
    }

    // Measure normalized preview geometry & sub-mesh centers
    const cloneRoot = gltf.scene.clone(true);
    const rawBox = new THREE.Box3().setFromObject(cloneRoot);
    const rawSize = new THREE.Vector3();
    rawBox.getSize(rawSize);
    const maxDim = Math.max(0.0001, rawSize.x, rawSize.y, rawSize.z);
    const scale = 3.0 / maxDim;
    cloneRoot.scale.setScalar(scale);
    cloneRoot.updateMatrixWorld(true);

    const preBox = new THREE.Box3().setFromObject(cloneRoot);
    const preCenter = new THREE.Vector3();
    preBox.getCenter(preCenter);
    cloneRoot.position.set(-preCenter.x, -preBox.min.y, -preCenter.z);
    cloneRoot.updateMatrixWorld(true);

    const normBox = new THREE.Box3().setFromObject(cloneRoot);
    const normCenter = new THREE.Vector3();
    const normSize = new THREE.Vector3();
    normBox.getCenter(normCenter);
    normBox.getSize(normSize);

    let meshCount = 0;
    let totalVertices = 0;
    let totalTriangles = 0;
    const textureSet = new Set();
    const meshSummaries = [];

    cloneRoot.traverse((child) => {
      if (!child.isMesh) return;
      meshCount++;
      const pos = child.geometry?.attributes?.position;
      if (pos) {
        totalVertices += pos.count;
        totalTriangles += child.geometry.index ? Math.round(child.geometry.index.count / 3) : Math.round(pos.count / 3);
      }
      const mats = Array.isArray(child.material) ? child.material : [child.material];
      mats.forEach((m) => {
        if (!m) return;
        ['map', 'normalMap', 'roughnessMap', 'metalnessMap', 'emissiveMap'].forEach((k) => {
          if (m[k]?.uuid) textureSet.add(m[k].uuid);
        });
      });

      if (meshSummaries.length < 30) {
        const mb = new THREE.Box3().setFromObject(child);
        const mc = new THREE.Vector3();
        const ms = new THREE.Vector3();
        mb.getCenter(mc);
        mb.getSize(ms);
        meshSummaries.push({
          name: child.name || `Mesh_${meshCount}`,
          center: [Number(mc.x.toFixed(2)), Number(mc.y.toFixed(2)), Number(mc.z.toFixed(2))],
          size: [Number(ms.x.toFixed(2)), Number(ms.y.toFixed(2)), Number(ms.z.toFixed(2))],
        });
      }
    });

    if (meshCount === 0 || totalVertices === 0) {
      cleanup();
      return { ok: false, error: 'Model parsed cleanly but has 0 renderable vertices.' };
    }

    const inspection = {
      bounds: {
        min: [Number(normBox.min.x.toFixed(2)), Number(normBox.min.y.toFixed(2)), Number(normBox.min.z.toFixed(2))],
        max: [Number(normBox.max.x.toFixed(2)), Number(normBox.max.y.toFixed(2)), Number(normBox.max.z.toFixed(2))],
        center: [Number(normCenter.x.toFixed(2)), Number(normCenter.y.toFixed(2)), Number(normCenter.z.toFixed(2))],
        size: [Number(normSize.x.toFixed(2)), Number(normSize.y.toFixed(2)), Number(normSize.z.toFixed(2))],
      },
      meshes: meshSummaries,
      meshCount,
      totalVertices,
      totalTriangles,
      textureCount: textureSet.size,
      has_animations: Array.isArray(gltf.animations) && gltf.animations.length > 0,
      animationNames: (gltf.animations || []).map((a) => a.name || 'Clip'),
    };

    return { ok: true, gltf, inspection, cleanup };
  } catch (err) {
    cleanup();
    return {
      ok: false,
      error: err?.message || 'Unable to parse 3D model geometry or textures.',
    };
  }
}
