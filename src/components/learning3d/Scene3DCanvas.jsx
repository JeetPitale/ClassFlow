import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { learning3dAPI } from '@/services/api';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
  Eye,
  EyeOff,
  Maximize2,
  Minimize2,
  RotateCcw,
  Tag,
  AlertTriangle,
} from 'lucide-react';

function createBoardLabelTexture(text, bgColor = '#00878F', fgColor = '#FFFFFF') {
  const canvas = document.createElement('canvas');
  canvas.width = 512;
  canvas.height = 128;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = bgColor;
  ctx.fillRect(0, 0, canvas.width, canvas.height);
  ctx.strokeStyle = 'rgba(255,255,255,0.28)';
  ctx.lineWidth = 4;
  ctx.strokeRect(8, 8, canvas.width - 16, canvas.height - 16);
  ctx.fillStyle = fgColor;
  ctx.font = 'bold 34px ui-monospace, SFMono-Regular, Menlo, monospace';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(text, canvas.width / 2, canvas.height / 2);
  const tex = new THREE.CanvasTexture(canvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

function createRulerTexture(unit, minVal, maxVal) {
  const canvas = document.createElement('canvas');
  canvas.width = 1024;
  canvas.height = 128;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#1E293B';
  ctx.fillRect(0, 0, 1024, 128);
  ctx.strokeStyle = '#64748B';
  ctx.lineWidth = 3;
  ctx.beginPath();
  ctx.moveTo(40, 26);
  ctx.lineTo(984, 26);
  ctx.stroke();

  const ticks = 10;
  ctx.fillStyle = '#E2E8F0';
  ctx.font = 'bold 26px ui-monospace, monospace';
  ctx.textAlign = 'center';
  for (let i = 0; i <= ticks; i++) {
    const x = 40 + ((984 - 40) * i) / ticks;
    ctx.beginPath();
    ctx.moveTo(x, 26);
    ctx.lineTo(x, i % 2 === 0 ? 60 : 44);
    ctx.stroke();
    if (i % 2 === 0) {
      const val = Math.round(minVal + ((maxVal - minVal) * i) / ticks);
      ctx.fillText(`${val}${unit}`, x, 96);
    }
  }
  const tex = new THREE.CanvasTexture(canvas);
  tex.colorSpace = THREE.SRGBColorSpace;
  return tex;
}

/**
 * Computes physical distance -> 3D world X mapping and vice versa cleanly.
 */
function distanceToTargetX(sim, distanceVal) {
  const minX = Number(sim.target_min_x ?? -1.2);
  const maxX = Number(sim.target_max_x ?? 3.9);
  const maxRange = sim.unit === 'cm' ? 450 : 15;
  const clamped = Math.max(0, Math.min(maxRange, Number(distanceVal) || 0));
  const ratio = clamped / maxRange;
  return minX + ratio * (maxX - minX);
}

function targetXToDistance(sim, targetX) {
  const minX = Number(sim.target_min_x ?? -1.2);
  const maxX = Number(sim.target_max_x ?? 3.9);
  const maxRange = sim.unit === 'cm' ? 450 : 15;
  const ratio = Math.max(0, Math.min(1, (targetX - minX) / Math.max(0.01, maxX - minX)));
  const raw = ratio * maxRange;
  return sim.unit === 'cm' ? Math.round(raw) : Number(raw.toFixed(1));
}

export default function Scene3DCanvas({
  lessonId,
  sceneSpec,
  mode = 'explore', // 'explore' | 'play'
  isPlaying = false,
  playbackSpeed = 1,
  timelineProgress = 0, // 0..1 manual scrub or displayed state
  simParams = {},
  selectedHotspotId = null,
  onSelectHotspot,
  onTimelineAdvance,
  onTelemetryUpdate,
  onParamChange,
}) {
  const containerRef = useRef(null);
  const mountRef = useRef(null);
  const [showHotspots, setShowHotspots] = useState(true);
  const [isFullscreen, setIsFullscreen] = useState(false);
  const [webglError, setWebglError] = useState('');
  const [projectedHotspots, setProjectedHotspots] = useState([]);
  const [isDraggingTarget, setIsDraggingTarget] = useState(false);

  // Refs synced inside requestAnimationFrame without recreating the Three.js scene
  const modeRef = useRef(mode);
  const isPlayingRef = useRef(isPlaying);
  const speedRef = useRef(playbackSpeed);
  const progressRef = useRef(timelineProgress);
  const simParamsRef = useRef(simParams);
  const selectedHotspotRef = useRef(selectedHotspotId);
  const showHotspotsRef = useRef(showHotspots);
  const callbacksRef = useRef({ onSelectHotspot, onTimelineAdvance, onTelemetryUpdate, onParamChange });

  useEffect(() => { modeRef.current = mode; }, [mode]);
  useEffect(() => { isPlayingRef.current = isPlaying; }, [isPlaying]);
  useEffect(() => { speedRef.current = playbackSpeed; }, [playbackSpeed]);
  useEffect(() => { progressRef.current = timelineProgress; }, [timelineProgress]);
  useEffect(() => { simParamsRef.current = simParams; }, [simParams]);
  useEffect(() => { selectedHotspotRef.current = selectedHotspotId; }, [selectedHotspotId]);
  useEffect(() => { showHotspotsRef.current = showHotspots; }, [showHotspots]);
  useEffect(() => {
    callbacksRef.current = { onSelectHotspot, onTimelineAdvance, onTelemetryUpdate, onParamChange };
  }, [onSelectHotspot, onTimelineAdvance, onTelemetryUpdate, onParamChange]);

  const cameraResetRef = useRef(() => {});

  const specKey = useMemo(() => JSON.stringify(sceneSpec || {}), [sceneSpec]);

  useEffect(() => {
    const mount = mountRef.current;
    if (!mount) return undefined;

    let renderer;
    let frameId = null;
    let disposed = false;
    const blobUrlsToRevoke = [];
    const disposableTextures = [];

    try {
      renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    } catch {
      setWebglError('WebGL 3D context could not initialize in this browser. Switch to the Parts & Explanation tabs below.');
      return undefined;
    }

    setWebglError('');
    const width = mount.clientWidth || 720;
    const height = mount.clientHeight || 460;
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(width, height);
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    mount.innerHTML = '';
    mount.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#0B1120');

    const camMeta = sceneSpec?.metadata?.camera || {};
    const defaultPos = camMeta.position || [0.8, 3.2, 5.2];
    const defaultTarget = camMeta.target || [0.2, 0.5, 0];

    const camera = new THREE.PerspectiveCamera(45, width / height, 0.1, 100);
    camera.position.set(defaultPos[0], defaultPos[1], defaultPos[2]);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.target.set(defaultTarget[0], defaultTarget[1], defaultTarget[2]);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.minDistance = 1.5;
    controls.maxDistance = 16;
    controls.maxPolarAngle = Math.PI * 0.495;
    controls.update();

    cameraResetRef.current = () => {
      camera.position.set(defaultPos[0], defaultPos[1], defaultPos[2]);
      controls.target.set(defaultTarget[0], defaultTarget[1], defaultTarget[2]);
      controls.update();
    };

    // Studio & Lab Lighting
    scene.add(new THREE.AmbientLight(0xffffff, 0.72));
    scene.add(new THREE.HemisphereLight(0xe0f2fe, 0x0f172a, 0.65));

    const keyLight = new THREE.DirectionalLight(0xffffff, 1.45);
    keyLight.position.set(5, 8, 6);
    keyLight.castShadow = true;
    keyLight.shadow.mapSize.width = 1024;
    keyLight.shadow.mapSize.height = 1024;
    scene.add(keyLight);

    const rimLight = new THREE.DirectionalLight(0x38bdf8, 0.55);
    rimLight.position.set(-5, 4, -5);
    scene.add(rimLight);

    const grid = new THREE.GridHelper(12, 24, 0x334155, 0x1e293b);
    grid.position.y = -0.005;
    scene.add(grid);

    const floorGeo = new THREE.PlaneGeometry(14, 14);
    const floorMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.9, metalness: 0.05 });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.rotation.x = -Math.PI / 2;
    floor.position.y = -0.01;
    floor.receiveShadow = true;
    scene.add(floor);

    // Build Declarative 3D Scene Graph
    const rootGroup = new THREE.Group();
    scene.add(rootGroup);

    const nodeMap = new Map();
    const baseMaterials = new Map();
    const clickableMeshes = [];
    const nodesSpec = Array.isArray(sceneSpec?.geometry_nodes) ? sceneSpec.geometry_nodes : [];
    const sim = sceneSpec?.simulation || {};

    nodesSpec.forEach((n) => {
      const m = n.material || {};
      const mat = new THREE.MeshStandardMaterial({
        color: new THREE.Color(m.color || '#64748B'),
        metalness: m.metalness ?? 0.25,
        roughness: m.roughness ?? 0.45,
        transparent: Boolean(m.transparent),
        opacity: m.opacity ?? 1,
        emissive: m.emissive ? new THREE.Color(m.emissive) : new THREE.Color(0x000000),
        emissiveIntensity: m.emissiveIntensity ?? 0,
      });

      let meshOrGroup;
      const d = n.dimensions || {};

      if (n.shape === 'pin_row') {
        meshOrGroup = new THREE.Group();
        const count = Number(d.count || 6);
        const spacing = Number(d.spacing || 0.14);
        const pinGeo = new THREE.CylinderGeometry(d.radius || 0.02, d.radius || 0.02, d.height || 0.22, 10);
        const totalSpan = (count - 1) * spacing;
        for (let idx = 0; idx < count; idx++) {
          const pin = new THREE.Mesh(pinGeo, mat);
          pin.position.set(-totalSpan / 2 + idx * spacing, 0, 0);
          pin.castShadow = true;
          pin.userData.nodeId = n.id;
          clickableMeshes.push(pin);
          meshOrGroup.add(pin);
        }
      } else if (n.shape === 'photo_panel') {
        const w = Array.isArray(d) ? d[0] : (d.width || 1.4);
        const h = Array.isArray(d) ? d[1] : (d.height || 1.0);
        const th = Array.isArray(d) ? d[2] : 0.04;
        const geo = new THREE.BoxGeometry(w, h, th);
        const panelMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.45, metalness: 0.05 });
        meshOrGroup = new THREE.Mesh(geo, panelMat);
        meshOrGroup.userData.nodeId = n.id;
        clickableMeshes.push(meshOrGroup);

        if (n.asset_id && lessonId) {
          learning3dAPI
            .fetchProtectedAssetBlobUrl(lessonId, n.asset_id)
            .then((blobUrl) => {
              if (disposed) {
                URL.revokeObjectURL(blobUrl);
                return;
              }
              blobUrlsToRevoke.push(blobUrl);
              new THREE.TextureLoader().load(blobUrl, (tex) => {
                if (disposed) {
                  tex.dispose();
                  return;
                }
                tex.colorSpace = THREE.SRGBColorSpace;
                disposableTextures.push(tex);
                panelMat.map = tex;
                panelMat.needsUpdate = true;
              });
            })
            .catch(() => {});
        }
      } else {
        let geo;
        if (n.shape === 'cylinder') {
          geo = new THREE.CylinderGeometry(
            d.radiusTop ?? 0.3,
            d.radiusBottom ?? 0.3,
            d.height ?? 0.5,
            d.radialSegments ?? 28
          );
        } else if (n.shape === 'sphere') {
          geo = new THREE.SphereGeometry(d.radius ?? 0.3, 28, 20);
        } else if (n.shape === 'cone') {
          geo = new THREE.ConeGeometry(d.radius ?? 0.3, d.height ?? 0.6, 28);
        } else if (n.shape === 'torus') {
          geo = new THREE.TorusGeometry(d.radius ?? 0.5, d.tube ?? 0.05, 16, 48);
        } else {
          const arr = Array.isArray(d) ? d : [d.width || 1, d.height || 0.5, d.depth || 1];
          geo = new THREE.BoxGeometry(arr[0], arr[1], arr[2]);
        }

        // Apply subtle educational markings cleanly for key assemblies
        if (n.id === 'pcb_base') {
          const tex = createBoardLabelTexture('UNO R3  |  D0-D13 / A0-A5', '#00878F', '#F8FAFC');
          disposableTextures.push(tex);
          mat.map = tex;
        } else if (n.id === 'hcsr04_pcb') {
          const tex = createBoardLabelTexture('HC-SR04  T  /  R', '#0E5CAD', '#F8FAFC');
          disposableTextures.push(tex);
          mat.map = tex;
        } else if (n.id === 'bench_rail') {
          const maxV = sim.unit === 'cm' ? 400 : 12;
          const tex = createRulerTexture(sim.unit || 'cm', 0, maxV);
          disposableTextures.push(tex);
          mat.map = tex;
        }

        meshOrGroup = new THREE.Mesh(geo, mat);
        meshOrGroup.castShadow = true;
        meshOrGroup.receiveShadow = true;
        meshOrGroup.userData.nodeId = n.id;
        clickableMeshes.push(meshOrGroup);
      }

      const pos = n.position || [0, 0, 0];
      const rot = n.rotation || [0, 0, 0];
      meshOrGroup.position.set(pos[0], pos[1], pos[2]);
      meshOrGroup.rotation.set(rot[0], rot[1], rot[2]);
      meshOrGroup.userData.initialRotation = [rot[0], rot[1], rot[2]];
      meshOrGroup.userData.baseEmissive = m.emissive ? new THREE.Color(m.emissive) : new THREE.Color(0x000000);
      meshOrGroup.userData.baseEmissiveIntensity = m.emissiveIntensity ?? 0;

      rootGroup.add(meshOrGroup);
      nodeMap.set(n.id, meshOrGroup);
      baseMaterials.set(n.id, mat);
    });

    // Optional uploaded custom GLB model overlay
    const customGlbAssetId = sceneSpec?.metadata?.custom_model_asset_id;
    if (customGlbAssetId && lessonId) {
      learning3dAPI
        .fetchProtectedAssetBlobUrl(lessonId, customGlbAssetId)
        .then((blobUrl) => {
          if (disposed) {
            URL.revokeObjectURL(blobUrl);
            return;
          }
          blobUrlsToRevoke.push(blobUrl);
          const loader = new GLTFLoader();
          loader.load(blobUrl, (gltf) => {
            if (disposed) return;
            const modelRoot = gltf.scene;
            const box = new THREE.Box3().setFromObject(modelRoot);
            const sizeVec = new THREE.Vector3();
            box.getSize(sizeVec);
            const maxDim = Math.max(0.01, sizeVec.x, sizeVec.y, sizeVec.z);
            const scale = 2.4 / maxDim;
            modelRoot.scale.setScalar(scale);
            const scaledBox = new THREE.Box3().setFromObject(modelRoot);
            const center = new THREE.Vector3();
            scaledBox.getCenter(center);
            modelRoot.position.set(-center.x, -scaledBox.min.y + 0.05, -center.z);
            rootGroup.add(modelRoot);
          });
        })
        .catch(() => {});
    }

    // ---- Simulation Dynamic Objects ----
    // 1. Dynamic PointLight for Arduino / Circuit LED glow
    const ledLight = new THREE.PointLight(0xef4444, 0, 3.8);
    if (nodeMap.has('virtual_led')) {
      const p = nodeMap.get('virtual_led').position;
      ledLight.position.set(p.x, p.y + 0.35, p.z);
    } else if (nodeMap.has('output_load')) {
      const p = nodeMap.get('output_load').position;
      ledLight.position.set(p.x, p.y + 0.35, p.z);
    }
    rootGroup.add(ledLight);

    // 2. Signal / Current / Process Flow Particle System
    const flowPoints = Array.isArray(sim.signal_path) && sim.signal_path.length >= 2
      ? sim.signal_path
      : Array.isArray(sim.flow_path) && sim.flow_path.length >= 2
        ? sim.flow_path
        : [];
    const flowCurve = flowPoints.length >= 2
      ? new THREE.CatmullRomCurve3(flowPoints.map((pt) => new THREE.Vector3(pt[0], pt[1], pt[2])))
      : null;

    let flowTube = null;
    const flowParticles = [];
    if (flowCurve) {
      const tubeGeo = new THREE.TubeGeometry(flowCurve, 48, 0.024, 8, false);
      const tubeMat = new THREE.MeshBasicMaterial({
        color: new THREE.Color(sim.particle_color || '#38BDF8'),
        transparent: true,
        opacity: 0.35,
      });
      flowTube = new THREE.Mesh(tubeGeo, tubeMat);
      flowTube.visible = false;
      rootGroup.add(flowTube);

      const pGeo = new THREE.SphereGeometry(0.055, 12, 10);
      const pMat = new THREE.MeshBasicMaterial({ color: new THREE.Color(sim.particle_color || '#FACC15') });
      for (let i = 0; i < 6; i++) {
        const pm = new THREE.Mesh(pGeo, pMat);
        pm.visible = false;
        rootGroup.add(pm);
        flowParticles.push(pm);
      }
    }

    // 3. Wave / Laser Pulse + Reflection + Measurement Line (HC-SR04 & LiDAR)
    const pulseGroup = new THREE.Group();
    rootGroup.add(pulseGroup);

    const outWaveMat = new THREE.MeshBasicMaterial({
      color: new THREE.Color(sim.pulse_color || '#38BDF8'),
      transparent: true,
      opacity: 0.85,
      side: THREE.DoubleSide,
    });
    const echoWaveMat = new THREE.MeshBasicMaterial({
      color: new THREE.Color(sim.echo_color || '#34D399'),
      transparent: true,
      opacity: 0.85,
      side: THREE.DoubleSide,
    });

    const outgoingWaves = [0, 1, 2].map(() => {
      const g = sim.medium === 'light'
        ? new THREE.SphereGeometry(0.08, 16, 12)
        : new THREE.TorusGeometry(0.28, 0.032, 12, 32);
      const m = new THREE.Mesh(g, outWaveMat);
      if (sim.medium !== 'light') m.rotation.y = Math.PI / 2;
      m.visible = false;
      pulseGroup.add(m);
      return m;
    });

    const returnEchoWaves = [0, 1, 2].map(() => {
      const g = sim.medium === 'light'
        ? new THREE.SphereGeometry(0.075, 16, 12)
        : new THREE.TorusGeometry(0.26, 0.030, 12, 32);
      const m = new THREE.Mesh(g, echoWaveMat);
      if (sim.medium !== 'light') m.rotation.y = Math.PI / 2;
      m.visible = false;
      pulseGroup.add(m);
      return m;
    });

    const impactRing = new THREE.Mesh(
      new THREE.RingGeometry(0.14, 0.30, 28),
      new THREE.MeshBasicMaterial({ color: 0xfef08a, transparent: true, opacity: 0.0, side: THREE.DoubleSide })
    );
    impactRing.rotation.y = Math.PI / 2;
    pulseGroup.add(impactRing);

    // Clear 3D Measurement Line between Sensor face & Target
    const measureLineGeo = new THREE.BufferGeometry().setFromPoints([
      new THREE.Vector3(-1.5, 0.25, 0.78),
      new THREE.Vector3(0.5, 0.25, 0.78),
    ]);
    const measureLineMat = new THREE.LineBasicMaterial({ color: 0xfbbf24 });
    const measureLine = new THREE.Line(measureLineGeo, measureLineMat);
    measureLine.visible = sim.mode === 'pulse_roundtrip';
    rootGroup.add(measureLine);

    // ---- Raycaster: Hotspot Click + Direct 3D Dragging of Movable Target ----
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    const dragPlane = new THREE.Plane(new THREE.Vector3(0, 1, 0), -0.75);
    let activeDragTarget = false;
    let pointerDownPos = { x: 0, y: 0 };

    const updatePointer = (clientX, clientY) => {
      const rect = renderer.domElement.getBoundingClientRect();
      pointer.x = ((clientX - rect.left) / rect.width) * 2 - 1;
      pointer.y = -((clientY - rect.top) / rect.height) * 2 + 1;
    };

    const handlePointerDown = (e) => {
      pointerDownPos = { x: e.clientX, y: e.clientY };
      updatePointer(e.clientX, e.clientY);
      raycaster.setFromCamera(pointer, camera);

      if (sim.mode === 'pulse_roundtrip' && nodeMap.has('target_obstacle')) {
        const targetObj = nodeMap.get('target_obstacle');
        const hits = raycaster.intersectObject(targetObj, true);
        if (hits.length > 0) {
          activeDragTarget = true;
          controls.enabled = false;
          setIsDraggingTarget(true);
          return;
        }
      }
    };

    const handlePointerMove = (e) => {
      updatePointer(e.clientX, e.clientY);
      raycaster.setFromCamera(pointer, camera);

      if (activeDragTarget && nodeMap.has('target_obstacle')) {
        const intersectPt = new THREE.Vector3();
        if (raycaster.ray.intersectPlane(dragPlane, intersectPt)) {
          const minX = Number(sim.target_min_x ?? -1.2);
          const maxX = Number(sim.target_max_x ?? 3.9);
          const clampedX = Math.max(minX, Math.min(maxX, intersectPt.x));
          const targetObj = nodeMap.get('target_obstacle');
          targetObj.position.x = clampedX;
          const nextDist = targetXToDistance(sim, clampedX);
          callbacksRef.current.onParamChange?.('distance_value', nextDist);
        }
        return;
      }

      if (sim.mode === 'pulse_roundtrip' && nodeMap.has('target_obstacle')) {
        const hits = raycaster.intersectObject(nodeMap.get('target_obstacle'), true);
        renderer.domElement.style.cursor = hits.length > 0 ? 'grab' : 'default';
      }
    };

    const handlePointerUp = (e) => {
      if (activeDragTarget) {
        activeDragTarget = false;
        controls.enabled = true;
        setIsDraggingTarget(false);
        return;
      }
      const distMoved = Math.hypot(e.clientX - pointerDownPos.x, e.clientY - pointerDownPos.y);
      if (distMoved < 6) {
        updatePointer(e.clientX, e.clientY);
        raycaster.setFromCamera(pointer, camera);
        const hits = raycaster.intersectObjects(clickableMeshes, false);
        if (hits.length > 0) {
          const nid = hits[0].object.userData.nodeId;
          const matchHs = (sceneSpec?.hotspots || []).find((h) => h.node_id === nid);
          if (matchHs) {
            callbacksRef.current.onSelectHotspot?.(matchHs.id);
          }
        }
      }
    };

    renderer.domElement.addEventListener('pointerdown', handlePointerDown);
    window.addEventListener('pointermove', handlePointerMove);
    window.addEventListener('pointerup', handlePointerUp);

    // Resize handling
    const ro = new ResizeObserver((entries) => {
      for (const entry of entries) {
        const cw = Math.max(240, entry.contentRect.width);
        const ch = Math.max(280, entry.contentRect.height);
        camera.aspect = cw / ch;
        camera.updateProjectionMatrix();
        renderer.setSize(cw, ch);
      }
    });
    ro.observe(mount);

    // Animation Loop
    let lastTime = performance.now();
    let localPhase = progressRef.current || 0;
    let lastTelemetryPush = 0;
    let lastHotspotSig = '';

    const animate = (now) => {
      if (disposed) return;
      frameId = requestAnimationFrame(animate);

      const dt = Math.min(0.1, (now - lastTime) / 1000);
      lastTime = now;

      const curMode = modeRef.current;
      const playing = isPlayingRef.current && curMode === 'play';
      const speed = speedRef.current || 1;
      const params = simParamsRef.current || {};

      // Sync manual timeline scrubs when paused
      if (!playing) {
        localPhase = progressRef.current || 0;
      }

      // Highlight selected hotspot node clearly without hiding material color
      const selectedHs = (sceneSpec?.hotspots || []).find((h) => h.id === selectedHotspotRef.current);
      baseMaterials.forEach((mat, nid) => {
        const obj = nodeMap.get(nid);
        if (!obj) return;
        const isSel = selectedHs && selectedHs.node_id === nid;
        if (isSel) {
          mat.emissive.setHex(0x38bdf8);
          mat.emissiveIntensity = 0.55 + 0.2 * Math.sin(now * 0.006);
        } else {
          mat.emissive.copy(obj.userData.baseEmissive);
          mat.emissiveIntensity = obj.userData.baseEmissiveIntensity;
        }
      });

      let telemetry = null;

      // ---- Simulation Physics & Functional Animation ----
      if (sim.mode === 'circuit_blink') {
        const intervalMs = Math.max(150, Number(params.blink_interval_ms ?? 800));
        const cycleDurationSec = Math.max(0.3, (intervalMs * 2) / 1000);
        if (playing) {
          localPhase = (localPhase + (dt * speed) / cycleDurationSec) % 1;
        }

        const isActivePlay = curMode === 'play' && (playing || localPhase > 0);
        const pinHigh = isActivePlay && localPhase >= 0.18 && localPhase < 0.65;

        (sim.led_nodes || ['virtual_led']).forEach((nid) => {
          const mat = baseMaterials.get(nid);
          if (mat) {
            mat.emissive.setHex(nid.includes('l_led') ? 0xf59e0b : 0xef4444);
            mat.emissiveIntensity = pinHigh ? 1.8 : 0.08;
          }
        });
        ledLight.intensity = pinHigh ? 2.4 : 0;

        if (flowTube) flowTube.visible = curMode === 'play';
        flowParticles.forEach((pm, i) => {
          if (flowCurve && curMode === 'play' && pinHigh) {
            pm.visible = true;
            const u = ((now * 0.0008 * speed) + i / flowParticles.length) % 1;
            const pt = flowCurve.getPointAt(u);
            pm.position.copy(pt);
          } else {
            pm.visible = false;
          }
        });

        const freqHz = Number((1000 / (2 * intervalMs)).toFixed(2));
        telemetry = {
          mode: 'circuit_blink',
          pinState: pinHigh ? 'HIGH (5.0 V)' : 'LOW (0.0 V)',
          ledOn: pinHigh,
          currentMa: pinHigh ? '13.6 mA (via 220 Ω)' : '0.0 mA',
          frequencyHz: freqHz,
          activeLine: pinHigh ? 4 : (localPhase >= 0.65 ? 6 : 1),
          stepIndex: localPhase < 0.18 ? 0 : localPhase < 0.35 ? 1 : localPhase < 0.65 ? 2 : 3,
        };
      } else if (sim.mode === 'pulse_roundtrip') {
        const defaultDist = sim.unit === 'cm' ? 50 : 3.0;
        const dist = Number(params.distance_value ?? defaultDist);
        const speedOfWave = sim.medium === 'sound'
          ? Number(params.speed_of_sound ?? sim.speed_mps ?? 343)
          : Number(sim.speed_mps ?? 299792458);

        if (!activeDragTarget && nodeMap.has('target_obstacle')) {
          const tx = distanceToTargetX(sim, dist);
          nodeMap.get('target_obstacle').position.x = tx;
        }

        const sensorX = Number(sim.sensor_front_x ?? -1.55);
        const targetObj = nodeMap.get('target_obstacle');
        const targetX = targetObj ? targetObj.position.x - 0.12 : 1.0;

        // Update 3D measurement line between sensor front and target front
        const posAttr = measureLine.geometry.getAttribute('position');
        posAttr.setXYZ(0, sensorX, 0.25, 0.78);
        posAttr.setXYZ(1, targetX, 0.25, 0.78);
        posAttr.needsUpdate = true;

        // Subtle LiDAR turret collar sweep when active
        if (sim.turret_node && nodeMap.has(sim.turret_node) && playing) {
          nodeMap.get(sim.turret_node).rotation.z += dt * 1.4 * speed;
        }

        const cycleSec = 2.6;
        if (playing) {
          localPhase = (localPhase + (dt * speed) / cycleSec) % 1;
        }

        const minValid = Number(sim.min_valid ?? 2);
        const maxValid = Number(sim.max_valid ?? 400);
        const inRange = dist >= minValid && dist <= maxValid;
        const outOfRangeReason = dist < minValid
          ? `Target too close (${dist} ${sim.unit}). Minimum blanking zone is ${minValid} ${sim.unit}; direct ring-down prevents clean echo separation.`
          : dist > maxValid
            ? `Target out of range (${dist} ${sim.unit} > ${maxValid} ${sim.unit} max). Wave attenuates before a detectable echo returns.`
            : null;

        const emitterZ = sim.medium === 'sound' ? -0.56 : -0.18;
        const receiverZ = sim.medium === 'sound' ? 0.56 : 0.20;
        const waveY = sim.medium === 'sound' ? 0.85 : 0.56;

        const showWaves = curMode === 'play' && (playing || localPhase > 0);
        if (!showWaves) {
          outgoingWaves.forEach((w) => { w.visible = false; });
          returnEchoWaves.forEach((w) => { w.visible = false; });
          impactRing.material.opacity = 0;
        } else {
          // Outgoing waves: phase 0.0 -> 0.48
          outgoingWaves.forEach((w, idx) => {
            const sub = (localPhase - idx * 0.045);
            if (sub >= 0 && sub <= 0.48) {
              const frac = sub / 0.48;
              w.visible = true;
              const reachX = inRange ? targetX : sensorX + Math.min(2.6, (targetX - sensorX) * 0.72);
              w.position.set(sensorX + (reachX - sensorX) * frac, waveY, emitterZ);
              const grow = sim.medium === 'light' ? 1 : (0.55 + frac * 0.85);
              w.scale.set(grow, grow, grow);
            } else {
              w.visible = false;
            }
          });

          // Impact reflection flash around 0.45..0.58 when in valid range
          if (inRange && localPhase >= 0.44 && localPhase <= 0.60) {
            impactRing.position.set(targetX - 0.02, waveY, 0);
            impactRing.material.opacity = 0.85 * (1 - Math.abs(localPhase - 0.52) / 0.08);
            const s = 0.8 + (localPhase - 0.44) * 5.0;
            impactRing.scale.set(s, s, s);
          } else {
            impactRing.material.opacity = 0;
          }

          // Return echo waves ONLY when in valid range (never fabricate an echo when out of range!)
          returnEchoWaves.forEach((w, idx) => {
            const sub = localPhase - 0.50 - idx * 0.045;
            if (inRange && sub >= 0 && sub <= 0.46) {
              const frac = sub / 0.46;
              w.visible = true;
              w.position.set(targetX + (sensorX - targetX) * frac, waveY, receiverZ);
              const grow = sim.medium === 'light' ? 1 : (0.65 + frac * 0.6);
              w.scale.set(grow, grow, grow);
            } else {
              w.visible = false;
            }
          });
        }

        const distMeters = sim.unit === 'cm' ? dist / 100 : dist;
        const roundTripSec = (2 * distMeters) / speedOfWave;
        telemetry = {
          mode: 'pulse_roundtrip',
          distance: dist,
          unit: sim.unit,
          speedOfWave,
          inRange,
          outOfRangeReason,
          roundTripMs: roundTripSec * 1000,
          roundTripNs: roundTripSec * 1e9,
          stepIndex: !inRange ? 3 : localPhase < 0.42 ? 0 : localPhase < 0.52 ? 1 : localPhase < 0.92 ? 2 : 3,
        };
      } else if (sim.mode === 'rotary_mechanical') {
        const driveV = Number(params.drive_input ?? 12);
        const loadFactor = Math.max(0.5, Number(params.mechanical_load ?? 1.5));
        const rpm = Math.round((driveV * 140) / loadFactor);
        const omega = (rpm * Math.PI) / 30;
        const cycleSec = 2.5;

        if (playing) {
          localPhase = (localPhase + (dt * speed) / cycleSec) % 1;
          const angularStep = Math.min(0.45, dt * (omega * 0.04) * speed);
          (sim.rotating_nodes || []).forEach((nid) => {
            const obj = nodeMap.get(nid);
            if (obj) obj.rotation.x += angularStep;
          });
        }

        if (flowTube) flowTube.visible = curMode === 'play';
        flowParticles.forEach((pm, i) => {
          if (flowCurve && curMode === 'play' && (playing || localPhase > 0) && driveV > 0) {
            pm.visible = true;
            const u = ((now * 0.00045 * speed * Math.max(0.4, driveV / 12)) + i / flowParticles.length) % 1;
            pm.position.copy(flowCurve.getPointAt(u));
          } else {
            pm.visible = false;
          }
        });

        telemetry = {
          mode: 'rotary_mechanical',
          driveInput: driveV,
          loadFactor,
          rpm,
          angularVelocityRadS: Number(omega.toFixed(1)),
          powerWatts: Number(((driveV * driveV) / (loadFactor * 4.5)).toFixed(1)),
          stepIndex: Math.min(3, Math.floor(localPhase * 4)),
        };
      } else if (sim.mode === 'optical_rays') {
        const mag = Number(params.magnification ?? 40);
        const cycleSec = 2.4;
        if (playing) {
          localPhase = (localPhase + (dt * speed) / cycleSec) % 1;
        }
        if (flowTube) flowTube.visible = curMode === 'play';
        flowParticles.forEach((pm, i) => {
          if (flowCurve && curMode === 'play' && (playing || localPhase > 0)) {
            pm.visible = true;
            const u = ((now * 0.0006 * speed) + i / flowParticles.length) % 1;
            const pt = flowCurve.getPointAt(u);
            pm.position.copy(pt);
          } else {
            pm.visible = false;
          }
        });
        telemetry = {
          mode: 'optical_rays',
          magnification: mag,
          totalMagnification: mag * 10,
          stepIndex: Math.min(2, Math.floor(localPhase * 3)),
        };
      } else {
        // circuit_flow or general process_flow
        const voltage = Number(params.supply_voltage ?? 5);
        const resistance = Number(params.load_resistance ?? 250);
        const intensity = Number(params.process_intensity ?? 100);
        const rate = sim.mode === 'circuit_flow' ? voltage / 5 : intensity / 100;
        const cycleSec = 2.4;

        if (playing) {
          localPhase = (localPhase + (dt * speed * Math.max(0.35, rate)) / cycleSec) % 1;
        }

        if (sim.pulse_node && nodeMap.has(sim.pulse_node)) {
          const obj = nodeMap.get(sim.pulse_node);
          const pulseScale = curMode === 'play' ? 1 + 0.09 * Math.sin(localPhase * Math.PI * 2) : 1;
          obj.scale.setScalar(pulseScale);
        }
        if (sim.mode === 'circuit_flow') {
          const loadMat = baseMaterials.get('output_load');
          if (loadMat) {
            loadMat.emissiveIntensity = curMode === 'play' ? Math.min(2.0, (voltage / 5) * 0.9) : 0.15;
          }
          ledLight.intensity = curMode === 'play' ? Math.min(2.2, voltage * 0.3) : 0;
        }

        if (flowTube) flowTube.visible = curMode === 'play';
        flowParticles.forEach((pm, i) => {
          if (flowCurve && curMode === 'play' && (playing || localPhase > 0)) {
            pm.visible = true;
            const u = ((now * 0.0005 * speed * Math.max(0.4, rate)) + i / flowParticles.length) % 1;
            pm.position.copy(flowCurve.getPointAt(u));
          } else {
            pm.visible = false;
          }
        });

        telemetry = {
          mode: sim.mode || 'process_flow',
          voltage,
          resistance,
          currentMa: Number(((voltage / Math.max(1, resistance)) * 1000).toFixed(1)),
          powerMw: Number((((voltage * voltage) / Math.max(1, resistance)) * 1000).toFixed(1)),
          processIntensity: intensity,
          stepIndex: Math.min((sim.steps?.length || 3) - 1, Math.floor(localPhase * (sim.steps?.length || 3))),
        };
      }

      if (now - lastTelemetryPush > 75) {
        lastTelemetryPush = now;
        if (playing) {
          callbacksRef.current.onTimelineAdvance?.(localPhase);
        }
        if (telemetry) {
          callbacksRef.current.onTelemetryUpdate?.(telemetry);
        }
      }

      controls.update();
      renderer.render(scene, camera);

      // Project 3D Hotspot Positions to 2D Canvas Coordinates (only push state on significant movement)
      if (showHotspotsRef.current && Array.isArray(sceneSpec?.hotspots)) {
        const w = renderer.domElement.clientWidth;
        const h = renderer.domElement.clientHeight;
        const nextProjected = sceneSpec.hotspots.map((hs, idx) => {
          const p = hs.position || [0, 1, 0];
          const v = new THREE.Vector3(p[0], p[1], p[2]);
          if (hs.node_id === 'target_obstacle' && nodeMap.has('target_obstacle')) {
            const targetPos = nodeMap.get('target_obstacle').position;
            v.x = targetPos.x;
          }
          v.project(camera);
          const visible = v.z < 1 && v.x >= -1.05 && v.x <= 1.05 && v.y >= -1.05 && v.y <= 1.05;
          return {
            ...hs,
            idx: idx + 1,
            x: Math.round(((v.x + 1) / 2) * w),
            y: Math.round(((-v.y + 1) / 2) * h),
            visible,
          };
        });
        const sig = nextProjected.map((p) => `${p.id}:${p.visible ? `${p.x},${p.y}` : 'h'}`).join('|');
        if (sig !== lastHotspotSig) {
          lastHotspotSig = sig;
          setProjectedHotspots(nextProjected);
        }
      } else if (lastHotspotSig !== '') {
        lastHotspotSig = '';
        setProjectedHotspots([]);
      }
    };

    frameId = requestAnimationFrame(animate);

    return () => {
      disposed = true;
      if (frameId) cancelAnimationFrame(frameId);
      ro.disconnect();
      renderer.domElement.removeEventListener('pointerdown', handlePointerDown);
      window.removeEventListener('pointermove', handlePointerMove);
      window.removeEventListener('pointerup', handlePointerUp);
      controls.dispose();
      disposableTextures.forEach((t) => t.dispose());
      blobUrlsToRevoke.forEach((u) => URL.revokeObjectURL(u));
      renderer.dispose();
    };
  }, [specKey, lessonId]);

  const toggleFullscreen = useCallback(() => {
    const el = containerRef.current;
    if (!el) return;
    if (!document.fullscreenElement) {
      el.requestFullscreen?.().then(() => setIsFullscreen(true)).catch(() => {});
    } else {
      document.exitFullscreen?.().then(() => setIsFullscreen(false)).catch(() => {});
    }
  }, []);

  useEffect(() => {
    const onFsChange = () => setIsFullscreen(Boolean(document.fullscreenElement));
    document.addEventListener('fullscreenchange', onFsChange);
    return () => document.removeEventListener('fullscreenchange', onFsChange);
  }, []);

  if (webglError) {
    return (
      <div className="rounded-xl border border-border bg-muted/30 p-8 text-center space-y-2">
        <AlertTriangle className="w-8 h-8 text-warning mx-auto" />
        <p className="font-medium text-foreground">3D WebGL Unavailable</p>
        <p className="text-sm text-muted-foreground">{webglError}</p>
      </div>
    );
  }

  return (
    <div
      ref={containerRef}
      className="relative rounded-xl border border-border bg-slate-950 overflow-hidden select-none"
      style={{ height: isFullscreen ? '100vh' : '460px' }}
    >
      <div ref={mountRef} className="w-full h-full" />

      {/* Projected 3D Hotspot Markers */}
      {showHotspots &&
        projectedHotspots
          .filter((h) => h.visible)
          .map((h) => {
            const isSelected = h.id === selectedHotspotId;
            return (
              <button
                key={h.id}
                type="button"
                onClick={(e) => {
                  e.stopPropagation();
                  onSelectHotspot?.(h.id);
                }}
                style={{ left: `${h.x}px`, top: `${h.y}px` }}
                className={`absolute -translate-x-1/2 -translate-y-1/2 z-10 flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold shadow-md transition-transform hover:scale-105 ${
                  isSelected
                    ? 'bg-sky-500 text-white ring-2 ring-white'
                    : 'bg-slate-900/90 text-slate-100 border border-slate-600/80 hover:border-sky-400'
                }`}
                title={`${h.label}: ${h.role}`}
              >
                <span className="w-4 h-4 rounded-full bg-white/15 flex items-center justify-center text-[10px]">
                  {h.idx}
                </span>
                <span className="hidden sm:inline max-w-[140px] truncate">{h.label}</span>
              </button>
            );
          })}

      {/* Top Overlay Toolbar */}
      <div className="absolute top-3 left-3 right-3 flex items-center justify-between pointer-events-none">
        <div className="flex items-center gap-2 pointer-events-auto">
          <Badge className="bg-slate-900/85 text-slate-100 border-slate-700 backdrop-blur">
            {mode === 'play' ? 'Play Simulation Mode' : 'Explore 3D Mode'}
          </Badge>
          {isDraggingTarget && (
            <Badge className="bg-amber-500 text-slate-950 font-semibold">
              Dragging Target...
            </Badge>
          )}
        </div>

        <div className="flex items-center gap-1.5 pointer-events-auto">
          <Button
            type="button"
            size="sm"
            variant="secondary"
            className="h-8 px-2.5 bg-slate-900/85 text-slate-100 hover:bg-slate-800 border border-slate-700"
            onClick={() => setShowHotspots((v) => !v)}
            title="Toggle Hotspot Labels"
          >
            {showHotspots ? <Eye className="w-3.5 h-3.5 mr-1" /> : <EyeOff className="w-3.5 h-3.5 mr-1" />}
            <Tag className="w-3.5 h-3.5 sm:hidden" />
            <span className="hidden sm:inline text-xs">{showHotspots ? 'Hide Labels' : 'Show Labels'}</span>
          </Button>

          <Button
            type="button"
            size="sm"
            variant="secondary"
            className="h-8 px-2.5 bg-slate-900/85 text-slate-100 hover:bg-slate-800 border border-slate-700"
            onClick={() => cameraResetRef.current()}
            title="Reset Camera"
          >
            <RotateCcw className="w-3.5 h-3.5 sm:mr-1" />
            <span className="hidden sm:inline text-xs">Reset View</span>
          </Button>

          <Button
            type="button"
            size="sm"
            variant="secondary"
            className="h-8 px-2 bg-slate-900/85 text-slate-100 hover:bg-slate-800 border border-slate-700"
            onClick={toggleFullscreen}
            title="Toggle Fullscreen"
          >
            {isFullscreen ? <Minimize2 className="w-3.5 h-3.5" /> : <Maximize2 className="w-3.5 h-3.5" />}
          </Button>
        </div>
      </div>

      {/* Bottom Controls Hint */}
      <div className="absolute bottom-2.5 left-3 right-3 flex flex-wrap items-center justify-between gap-2 pointer-events-none text-[11px] text-slate-300/85">
        <span className="bg-slate-900/75 px-2.5 py-1 rounded-md backdrop-blur">
          Orbit: Drag • Pan: Right-drag / 2-finger • Zoom: Scroll • Click any part or numbered label
        </span>
        {sceneSpec?.simulation?.mode === 'pulse_roundtrip' && (
          <span className="bg-amber-500/20 border border-amber-400/40 text-amber-200 px-2.5 py-1 rounded-md backdrop-blur">
            Tip: Drag the yellow/amber target plate directly in 3D or use the distance slider
          </span>
        )}
      </div>
    </div>
  );
}
