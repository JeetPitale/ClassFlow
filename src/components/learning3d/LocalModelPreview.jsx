import React, { useEffect, useRef } from 'react';
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { RotateCcw } from 'lucide-react';

export default function LocalModelPreview({ gltfScene, forwardAxis = 'auto', inspection }) {
  const mountRef = useRef(null);
  const resetCamRef = useRef(() => {});

  useEffect(() => {
    const mount = mountRef.current;
    if (!mount || !gltfScene) return undefined;

    let renderer;
    let rafId = null;
    try {
      renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    } catch {
      return undefined;
    }

    const w = mount.clientWidth || 480;
    const h = mount.clientHeight || 260;
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(w, h);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    mount.innerHTML = '';
    mount.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#0B1120');

    const camera = new THREE.PerspectiveCamera(45, w / h, 0.05, 100);
    camera.position.set(2.4, 2.1, 3.6);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.minDistance = 0.8;
    controls.maxDistance = 12;

    scene.add(new THREE.AmbientLight(0xffffff, 0.9));
    scene.add(new THREE.HemisphereLight(0xe0f2fe, 0x0f172a, 0.7));
    const dirLight = new THREE.DirectionalLight(0xffffff, 1.35);
    dirLight.position.set(4, 6, 5);
    scene.add(dirLight);

    const grid = new THREE.GridHelper(6, 12, 0x334155, 0x1e293b);
    scene.add(grid);

    const previewObj = gltfScene.clone(true);
    if (forwardAxis === '+z') previewObj.rotation.y = Math.PI / 2;
    else if (forwardAxis === '-z') previewObj.rotation.y = -Math.PI / 2;
    else if (forwardAxis === '-x') previewObj.rotation.y = Math.PI;
    previewObj.updateMatrixWorld(true);

    const box = new THREE.Box3().setFromObject(previewObj);
    const size = new THREE.Vector3();
    box.getSize(size);
    const scale = 2.6 / Math.max(0.001, size.x, size.y, size.z);
    previewObj.scale.setScalar(scale);
    previewObj.updateMatrixWorld(true);

    const postBox = new THREE.Box3().setFromObject(previewObj);
    const center = new THREE.Vector3();
    postBox.getCenter(center);
    previewObj.position.set(-center.x, -postBox.min.y, -center.z);
    scene.add(previewObj);

    const targetY = Math.max(0.4, (postBox.max.y - postBox.min.y) * 0.45);
    controls.target.set(0, targetY, 0);
    controls.update();

    // Subtle simulation-forward (+X) direction indicator arrow
    const arrow = new THREE.ArrowHelper(new THREE.Vector3(1, 0, 0), new THREE.Vector3(0, 0.05, 0), 1.65, 0x38bdf8, 0.22, 0.12);
    scene.add(arrow);

    resetCamRef.current = () => {
      camera.position.set(2.4, 2.1, 3.6);
      controls.target.set(0, targetY, 0);
      controls.update();
    };

    const ro = new ResizeObserver((entries) => {
      for (const entry of entries) {
        const cw = Math.max(220, entry.contentRect.width);
        const ch = Math.max(180, entry.contentRect.height);
        camera.aspect = cw / ch;
        camera.updateProjectionMatrix();
        renderer.setSize(cw, ch);
      }
    });
    ro.observe(mount);

    const loop = () => {
      rafId = requestAnimationFrame(loop);
      controls.update();
      renderer.render(scene, camera);
    };
    rafId = requestAnimationFrame(loop);

    return () => {
      if (rafId) cancelAnimationFrame(rafId);
      ro.disconnect();
      controls.dispose();
      renderer.dispose();
    };
  }, [gltfScene, forwardAxis]);

  return (
    <div className="space-y-2">
      <div className="relative rounded-xl border border-border bg-slate-950 overflow-hidden" style={{ height: '250px' }}>
        <div ref={mountRef} className="w-full h-full" />
        <div className="absolute top-2.5 left-2.5 right-2.5 flex flex-wrap items-center justify-between gap-2 pointer-events-none">
          <div className="flex flex-wrap gap-1.5 pointer-events-auto">
            {inspection && (
              <>
                <Badge className="bg-slate-900/85 text-slate-100 border-slate-700 text-[10px]">
                  {inspection.meshCount} mesh(es) • {inspection.totalTriangles?.toLocaleString()} tris
                </Badge>
                <Badge className="bg-slate-900/85 text-slate-100 border-slate-700 text-[10px]">
                  {inspection.textureCount} texture(s)
                </Badge>
                {inspection.has_animations && (
                  <Badge className="bg-emerald-600/85 text-white text-[10px]">Embedded Animations</Badge>
                )}
              </>
            )}
          </div>
          <Button
            type="button"
            size="sm"
            variant="secondary"
            className="h-7 px-2.5 text-xs pointer-events-auto bg-slate-900/85 text-slate-100 border border-slate-700 hover:bg-slate-800"
            onClick={() => resetCamRef.current()}
          >
            <RotateCcw className="w-3 h-3 mr-1" />
            Reset View
          </Button>
        </div>
        <div className="absolute bottom-2 left-2.5 right-2.5 flex items-center justify-between pointer-events-none text-[10px] text-slate-300/85">
          <span className="bg-slate-900/75 px-2 py-0.5 rounded">
            Orbit: Drag • Pan: Right-drag • Zoom: Scroll
          </span>
          <span className="bg-slate-900/75 px-2 py-0.5 rounded text-sky-300">
            Blue arrow = Forward Axis (+X)
          </span>
        </div>
      </div>
    </div>
  );
}
