import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Scene3DCanvas from './Scene3DCanvas';
import { learning3dAPI } from '@/services/api';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Slider } from '@/components/ui/slider';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Separator } from '@/components/ui/separator';
import {
  Activity,
  AlertTriangle,
  ArrowLeft,
  BookOpen,
  Box,
  CheckCircle2,
  Code2,
  Compass,
  Gauge,
  Image as ImageIcon,
  Info,
  Layers,
  Pause,
  Play,
  RotateCcw,
  RotateCw,
  Sliders,
  Sparkles,
  Target,
  ExternalLink,
} from 'lucide-react';

export default function LessonViewer({
  lesson,
  isStudent = false,
  onBack,
  backLabel = 'Back',
  onProgressUpdated,
}) {
  const sceneSpec = lesson?.scene_spec || {};
  const sim = sceneSpec?.simulation || {};
  const hotspots = Array.isArray(sceneSpec?.hotspots) ? sceneSpec.hotspots : [];
  const controls = Array.isArray(sim?.controls) ? sim.controls : [];
  const steps = Array.isArray(sim?.steps) ? sim.steps : [];

  const [mode, setMode] = useState('explore'); // 'explore' | 'play'
  const [isPlaying, setIsPlaying] = useState(false);
  const [playbackSpeed, setPlaybackSpeed] = useState(1);
  const [timelineProgress, setTimelineProgress] = useState(0);
  const [selectedHotspotId, setSelectedHotspotId] = useState(hotspots[0]?.id || null);
  const [telemetry, setTelemetry] = useState(null);
  const [viewedHotspots, setViewedHotspots] = useState(() => {
    try {
      const existing = JSON.parse(lesson?.student_progress?.hotspots_viewed_json || '[]');
      return Array.isArray(existing) ? existing : [];
    } catch {
      return [];
    }
  });
  const [progressStatus, setProgressStatus] = useState(lesson?.student_progress?.status || 'not_started');

  const initialParams = useMemo(() => {
    const obj = {};
    controls.forEach((c) => {
      obj[c.id] = c.default;
    });
    return obj;
  }, [controls]);

  const [simParams, setSimParams] = useState(initialParams);

  useEffect(() => {
    setSimParams(initialParams);
    setSelectedHotspotId(hotspots[0]?.id || null);
    setMode('explore');
    setIsPlaying(false);
    setTimelineProgress(0);
  }, [lesson?.id, initialParams]);

  // Protected Reference Photos loaded strictly via authenticated Blob URLs
  const [photoUrls, setPhotoUrls] = useState([]);
  const photoAssets = useMemo(
    () => (lesson?.assets || []).filter((a) => a.asset_kind === 'source_photo'),
    [lesson?.assets]
  );

  useEffect(() => {
    let active = true;
    const created = [];
    const loadAssets = async () => {
      if (!lesson?.id || photoAssets.length === 0) {
        setPhotoUrls([]);
        return;
      }
      const out = [];
      for (const a of photoAssets) {
        try {
          const url = await learning3dAPI.fetchProtectedAssetBlobUrl(lesson.id, a.id);
          if (!active) {
            URL.revokeObjectURL(url);
            return;
          }
          created.push(url);
          out.push({ ...a, blobUrl: url });
        } catch {
          // Ignore individual fetch failure
        }
      }
      if (active) setPhotoUrls(out);
    };
    loadAssets();
    return () => {
      active = false;
      created.forEach((u) => URL.revokeObjectURL(u));
    };
  }, [lesson?.id, photoAssets]);

  // Student Telemetry Persistence
  const lastSavedSecRef = useRef(Date.now());
  const pushStudentProgress = useCallback(
    async (eventPayload) => {
      if (!isStudent || !lesson?.id) return;
      const now = Date.now();
      const elapsedSec = Math.min(120, Math.round((now - lastSavedSecRef.current) / 1000));
      lastSavedSecRef.current = now;
      try {
        const res = await learning3dAPI.recordProgress(lesson.id, {
          ...eventPayload,
          add_seconds: elapsedSec,
        });
        const p = res.data?.data;
        if (p?.status) {
          setProgressStatus(p.status);
        }
        onProgressUpdated?.(p);
      } catch {
        // Non-blocking telemetry
      }
    },
    [isStudent, lesson?.id, onProgressUpdated]
  );

  useEffect(() => {
    if (isStudent && lesson?.id) {
      pushStudentProgress({ explored: true, mode: 'explore' });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lesson?.id, isStudent]);

  const handleSelectHotspot = useCallback(
    (hsId) => {
      setSelectedHotspotId(hsId);
      setViewedHotspots((prev) => (prev.includes(hsId) ? prev : [...prev, hsId]));
      pushStudentProgress({ hotspot_id: hsId, mode });
    },
    [mode, pushStudentProgress]
  );

  const handleParamChange = useCallback(
    (paramId, value) => {
      setSimParams((prev) => ({ ...prev, [paramId]: value }));
      pushStudentProgress({ changed_parameter: true, mode });
    },
    [mode, pushStudentProgress]
  );

  const handlePlay = () => {
    setMode('play');
    setIsPlaying(true);
    pushStudentProgress({ played_simulation: true, mode: 'play' });
  };

  const handlePause = () => {
    setIsPlaying(false);
  };

  const handleReplay = () => {
    setMode('play');
    setTimelineProgress(0);
    setIsPlaying(true);
    pushStudentProgress({ played_simulation: true, mode: 'play' });
  };

  const handleReset = () => {
    setIsPlaying(false);
    setTimelineProgress(0);
    setSimParams(initialParams);
  };

  const handleSwitchMode = (nextMode) => {
    setMode(nextMode);
    if (nextMode === 'explore') {
      setIsPlaying(false);
    } else {
      setIsPlaying(true);
      pushStudentProgress({ played_simulation: true, mode: 'play' });
    }
  };

  const selectedHotspot = hotspots.find((h) => h.id === selectedHotspotId) || hotspots[0] || null;
  const activeStepIdx = telemetry?.stepIndex ?? Math.min(Math.max(0, steps.length - 1), Math.floor(timelineProgress * Math.max(1, steps.length)));

  // Live Quantitative Calculations (for Pulse Roundtrip / Circuit / Rotary / Optics)
  const calcDetails = useMemo(() => {
    if (sim.mode === 'pulse_roundtrip') {
      const dist = Number(simParams.distance_value ?? (sim.unit === 'cm' ? 50 : 3.0));
      const minV = Number(sim.min_valid ?? 2);
      const maxV = Number(sim.max_valid ?? 400);
      const inRange = dist >= minV && dist <= maxV;
      const speed = sim.medium === 'sound'
        ? Number(simParams.speed_of_sound ?? sim.speed_mps ?? 343)
        : Number(sim.speed_mps ?? 299792458);
      const distM = sim.unit === 'cm' ? dist / 100 : dist;
      const rtSec = (2 * distM) / speed;
      const rtMs = rtSec * 1000;
      const rtNs = rtSec * 1e9;
      return {
        type: 'pulse_roundtrip',
        medium: sim.medium,
        dist,
        unit: sim.unit || 'cm',
        speed,
        inRange,
        minV,
        maxV,
        rtMs,
        rtNs,
      };
    }
    return null;
  }, [sim, simParams]);

  return (
    <div className="space-y-5 animate-fade-in">
      {/* Top Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3 min-w-0">
          {onBack && (
            <Button variant="ghost" onClick={onBack} className="gap-1.5 shrink-0">
              <ArrowLeft className="w-4 h-4" />
              {backLabel}
            </Button>
          )}
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-1.5 mb-1">
              <Badge variant="outline" className="text-xs">
                <BookOpen className="w-3 h-3 mr-1" />
                {lesson.subject}
              </Badge>
              <Badge variant="secondary" className="text-xs">
                {lesson.object_name}
              </Badge>
              {lesson.is_approximation && (
                <Badge variant="outline" className="text-xs border-amber-500/40 text-amber-700 dark:text-amber-400 bg-amber-500/10">
                  3D Approximation
                </Badge>
              )}
              {isStudent && (
                <Badge
                  className={
                    progressStatus === 'completed'
                      ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-500/30'
                      : 'bg-sky-500/15 text-sky-700 dark:text-sky-400 border-sky-500/30'
                  }
                >
                  {progressStatus === 'completed' ? 'Completed' : 'In Progress'}
                </Badge>
              )}
            </div>
            <h1 className="text-xl sm:text-2xl font-bold truncate">{lesson.title}</h1>
          </div>
        </div>

        {isStudent && progressStatus !== 'completed' && (
          <Button
            variant="outline"
            size="sm"
            onClick={() => pushStudentProgress({ mark_completed: true, mode })}
            className="gap-1.5"
          >
            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
            Mark Complete
          </Button>
        )}
      </div>

      {/* Honest Educational Simulation / Approximation Banner */}
      {(lesson.approximation_note || sceneSpec?.metadata?.simulation_disclaimer) && (
        <Alert className="border-amber-500/35 bg-amber-500/10">
          <Info className="h-4 w-4 text-amber-600 dark:text-amber-400" />
          <AlertTitle className="text-xs sm:text-sm font-semibold">
            Educational Simulation &amp; Reconstruction Scope
          </AlertTitle>
          <AlertDescription className="text-xs text-muted-foreground space-y-1">
            {sceneSpec?.metadata?.simulation_disclaimer && (
              <p>{sceneSpec.metadata.simulation_disclaimer}</p>
            )}
            {lesson.approximation_note && (
              <p>{lesson.approximation_note}</p>
            )}
          </AlertDescription>
        </Alert>
      )}

      {/* Mode Switch + Main Split 3D Lab */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        {/* Left: Interactive 3D Viewport & Simulation Deck */}
        <div className="lg:col-span-8 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3">
            <div className="flex items-center gap-2">
              <Button
                type="button"
                size="sm"
                variant={mode === 'explore' ? 'default' : 'outline'}
                onClick={() => handleSwitchMode('explore')}
                className="gap-1.5"
              >
                <Compass className="w-4 h-4" />
                Explore 3D Model
              </Button>
              <Button
                type="button"
                size="sm"
                variant={mode === 'play' ? 'default' : 'outline'}
                onClick={() => handleSwitchMode('play')}
                className="gap-1.5"
              >
                <Play className="w-4 h-4" />
                Play Simulation
              </Button>
            </div>

            {mode === 'play' && (
              <div className="flex flex-wrap items-center gap-1.5">
                {isPlaying ? (
                  <Button type="button" size="sm" variant="outline" onClick={handlePause} className="gap-1">
                    <Pause className="w-3.5 h-3.5" />
                    Pause
                  </Button>
                ) : (
                  <Button type="button" size="sm" onClick={handlePlay} className="gap-1">
                    <Play className="w-3.5 h-3.5" />
                    Play
                  </Button>
                )}
                <Button type="button" size="sm" variant="outline" onClick={handleReplay} className="gap-1">
                  <RotateCw className="w-3.5 h-3.5" />
                  Replay
                </Button>
                <Button type="button" size="sm" variant="ghost" onClick={handleReset} className="gap-1">
                  <RotateCcw className="w-3.5 h-3.5" />
                  Reset
                </Button>
                <div className="flex items-center border rounded-md overflow-hidden ml-1">
                  {[0.5, 1, 2].map((spd) => (
                    <button
                      key={spd}
                      type="button"
                      onClick={() => setPlaybackSpeed(spd)}
                      className={`px-2 py-1 text-xs font-medium transition-colors ${
                        playbackSpeed === spd
                          ? 'bg-primary text-primary-foreground'
                          : 'bg-background hover:bg-muted text-muted-foreground'
                      }`}
                    >
                      {spd}x
                    </button>
                  ))}
                </div>
              </div>
            )}
          </div>

          <Scene3DCanvas
            lessonId={lesson.id}
            assets={lesson.assets || []}
            sceneSpec={sceneSpec}
            mode={mode}
            isPlaying={isPlaying}
            playbackSpeed={playbackSpeed}
            timelineProgress={timelineProgress}
            simParams={simParams}
            selectedHotspotId={selectedHotspotId}
            onSelectHotspot={handleSelectHotspot}
            onTimelineAdvance={setTimelineProgress}
            onTelemetryUpdate={setTelemetry}
            onParamChange={handleParamChange}
          />

          {/* Simulation Timeline & Interactive Parameters Card */}
          <Card className="border-border">
            <CardContent className="p-4 space-y-4">
              {mode === 'play' && (
                <div className="space-y-1.5">
                  <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span>Simulation Cycle Progress</span>
                    <span className="font-mono">{Math.round(timelineProgress * 100)}%</span>
                  </div>
                  <Slider
                    value={[Math.round(timelineProgress * 100)]}
                    min={0}
                    max={100}
                    step={1}
                    onValueChange={([pct]) => {
                      setIsPlaying(false);
                      setTimelineProgress(pct / 100);
                    }}
                  />
                </div>
              )}

              {/* Parameter Controls */}
              {controls.length > 0 && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  {controls.map((ctrl) => {
                    const val = simParams[ctrl.id] ?? ctrl.default;
                    return (
                      <div key={ctrl.id} className="rounded-lg border border-border bg-muted/20 p-3 space-y-2">
                        <div className="flex items-center justify-between text-xs font-medium">
                          <span className="flex items-center gap-1.5">
                            <Sliders className="w-3.5 h-3.5 text-primary" />
                            {ctrl.label}
                          </span>
                          <Badge variant="secondary" className="font-mono">
                            {val} {ctrl.unit}
                          </Badge>
                        </div>
                        <Slider
                          value={[Number(val)]}
                          min={Number(ctrl.min)}
                          max={Number(ctrl.max)}
                          step={Number(ctrl.step || 1)}
                          onValueChange={([nextVal]) => handleParamChange(ctrl.id, nextVal)}
                        />
                      </div>
                    );
                  })}
                </div>
              )}

              {/* Live Physics / Engineering Output & Equations */}
              {calcDetails?.type === 'pulse_roundtrip' && (
                <div className="space-y-3">
                  {!calcDetails.inRange ? (
                    <Alert variant="destructive">
                      <AlertTriangle className="h-4 w-4" />
                      <AlertTitle className="text-sm font-semibold">
                        Out of Range / Missing Echo — No Valid Measurement
                      </AlertTitle>
                      <AlertDescription className="text-xs">
                        {telemetry?.outOfRangeReason ||
                          `Target distance ${calcDetails.dist} ${calcDetails.unit} is outside valid sensor bounds (${calcDetails.minV}–${calcDetails.maxV} ${calcDetails.unit}).`}
                      </AlertDescription>
                    </Alert>
                  ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                      <div className="rounded-lg border border-border bg-card p-3">
                        <p className="text-[11px] text-muted-foreground uppercase font-semibold">
                          One-Way Distance
                        </p>
                        <p className="text-lg font-bold text-primary font-mono">
                          {calcDetails.dist} {calcDetails.unit}
                        </p>
                      </div>
                      <div className="rounded-lg border border-border bg-card p-3">
                        <p className="text-[11px] text-muted-foreground uppercase font-semibold">
                          Round-Trip Echo Time
                        </p>
                        <p className="text-lg font-bold text-emerald-600 dark:text-emerald-400 font-mono">
                          {calcDetails.medium === 'sound'
                            ? `${calcDetails.rtMs.toFixed(2)} ms`
                            : `${calcDetails.rtNs.toFixed(1)} ns`}
                        </p>
                      </div>
                      <div className="rounded-lg border border-border bg-card p-3">
                        <p className="text-[11px] text-muted-foreground uppercase font-semibold">
                          Propagation Speed
                        </p>
                        <p className="text-base font-bold font-mono">
                          {calcDetails.medium === 'sound'
                            ? `${calcDetails.speed} m/s`
                            : '2.998 × 10⁸ m/s'}
                        </p>
                      </div>
                    </div>
                  )}

                  <div className="rounded-lg border border-sky-500/30 bg-sky-500/5 p-3 text-xs space-y-1">
                    <p className="font-semibold text-foreground">
                      Equation: distance = ({calcDetails.medium === 'sound' ? 'speed of sound' : 'speed of light'} × round-trip time) ÷ 2
                    </p>
                    <p className="text-muted-foreground">
                      Why divide by 2? The wave travels from the transmitter to the target AND back to the receiver (2 × d total round-trip), so half of the measured time gives the one-way distance.
                    </p>
                  </div>
                </div>
              )}

              {sim.mode === 'circuit_blink' && telemetry && (
                <div className="space-y-3">
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Pin D13 Output</p>
                      <p className="text-sm font-bold font-mono">{telemetry.pinState}</p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Virtual LED State</p>
                      <p className={`text-sm font-bold ${telemetry.ledOn ? 'text-red-500' : 'text-muted-foreground'}`}>
                        {telemetry.ledOn ? 'ON (Emitting)' : 'OFF'}
                      </p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Circuit Current</p>
                      <p className="text-sm font-bold font-mono">{telemetry.currentMa}</p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Blink Frequency</p>
                      <p className="text-sm font-bold font-mono">{telemetry.frequencyHz} Hz</p>
                    </div>
                  </div>
                  {sim.program_snippet && (
                    <div className="rounded-lg border border-border bg-slate-950 text-slate-100 p-3 font-mono text-xs overflow-x-auto">
                      <div className="flex items-center gap-1.5 text-sky-400 mb-1.5">
                        <Code2 className="w-3.5 h-3.5" />
                        <span>{sim.program_snippet.title}</span>
                      </div>
                      {(sim.program_snippet.lines || []).map((ln, li) => (
                        <div
                          key={li}
                          className={`px-2 py-0.5 rounded ${
                            telemetry.activeLine === li
                              ? 'bg-emerald-500/25 text-emerald-300 font-semibold'
                              : 'text-slate-300'
                          }`}
                        >
                          {ln.replace('blinkInterval', String(simParams.blink_interval_ms ?? 800))}
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}

              {sim.mode === 'rotary_mechanical' && telemetry && (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Shaft Speed</p>
                    <p className="text-lg font-bold font-mono text-primary">{telemetry.rpm} RPM</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Angular Velocity (ω)</p>
                    <p className="text-lg font-bold font-mono">{telemetry.angularVelocityRadS} rad/s</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Estimated Power (P = τω)</p>
                    <p className="text-lg font-bold font-mono">{telemetry.powerWatts} W</p>
                  </div>
                </div>
              )}

              {sim.mode === 'optical_rays' && (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Objective Lens</p>
                    <p className="text-lg font-bold font-mono">{simParams.magnification ?? 40}x</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Ocular (Eyepiece)</p>
                    <p className="text-lg font-bold font-mono">10x</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Total Magnification</p>
                    <p className="text-lg font-bold font-mono text-primary">
                      {(Number(simParams.magnification ?? 40) * 10)}x
                    </p>
                  </div>
                </div>
              )}

              {sim.mode === 'circuit_flow' && telemetry && (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Current (I = V ÷ R)</p>
                    <p className="text-lg font-bold font-mono text-primary">{telemetry.currentMa} mA</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Power (P = V² ÷ R)</p>
                    <p className="text-lg font-bold font-mono">{telemetry.powerMw} mW</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Load Resistance</p>
                    <p className="text-lg font-bold font-mono">{telemetry.resistance} Ω</p>
                  </div>
                </div>
              )}

              {sim.mode === 'ir_obstacle_detect' && telemetry && (
                <div className="space-y-3">
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Reflected IR Signal</p>
                      <p className="text-sm font-bold font-mono">{telemetry.reflectedPct}%</p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">LM393 Threshold</p>
                      <p className="text-sm font-bold font-mono">{telemetry.thresholdPct}%</p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">OUT Pin Digital State</p>
                      <p className={`text-sm font-bold font-mono ${telemetry.detected ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}>
                        {telemetry.doState}
                      </p>
                    </div>
                    <div className="rounded-lg border bg-card p-2.5">
                      <p className="text-[11px] text-muted-foreground">Detection LED</p>
                      <p className={`text-sm font-bold ${telemetry.detected ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}>
                        {telemetry.detected ? 'ON (Detected)' : 'OFF (Clear)'}
                      </p>
                    </div>
                  </div>
                  <div className="rounded-lg border border-sky-500/30 bg-sky-500/5 p-3 text-xs text-muted-foreground">
                    <strong className="text-foreground">Digital Presence Note:</strong> This MH-B / FC-51 module uses an LM393 comparator to detect whether an obstacle is within the potentiometer-set IR reflection threshold (HIGH/LOW digital output). Unlike ultrasonic or LiDAR sensors, it does <strong>not</strong> measure exact centimeter distance.
                  </div>
                </div>
              )}

              {sim.mode === 'robotic_sorting' && telemetry && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Active Automation Phase</p>
                    <p className="text-base font-bold text-primary">{telemetry.stageLabel}</p>
                  </div>
                  <div className="rounded-lg border bg-card p-3">
                    <p className="text-[11px] text-muted-foreground">Conveyor &amp; Arm Cycle Rate</p>
                    <p className="text-base font-bold font-mono">{telemetry.beltSpeedPct}%</p>
                  </div>
                </div>
              )}

              {/* Contextual Working-Principle Sequence */}
              {steps.length > 0 && (
                <div className="space-y-2 pt-1">
                  <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground flex items-center gap-1.5">
                    <Activity className="w-3.5 h-3.5 text-primary" />
                    Working Principle Sequence
                  </p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    {steps.map((st, idx) => {
                      const active = mode === 'play' && idx === activeStepIdx;
                      return (
                        <div
                          key={idx}
                          className={`rounded-lg border p-2.5 text-xs transition-colors ${
                            active
                              ? 'border-primary bg-primary/10'
                              : 'border-border bg-muted/20 text-muted-foreground'
                          }`}
                        >
                          <p className="font-semibold text-foreground">{st.title}</p>
                          <p className="mt-0.5 leading-snug">{st.description}</p>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        {/* Right: Hotspots Inspector & Lesson Reference */}
        <div className="lg:col-span-4 space-y-4">
          {/* Component Inspector */}
          <Card className="border-border">
            <CardHeader className="pb-3">
              <CardTitle className="text-base flex items-center gap-2">
                <Layers className="w-4 h-4 text-primary" />
                Components &amp; Hotspots ({hotspots.length})
              </CardTitle>
              <CardDescription className="text-xs">
                Click any numbered pin in the 3D scene or choose below to inspect its purpose.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
              {selectedHotspot && (
                <div className="rounded-lg border border-primary/35 bg-primary/5 p-3.5 space-y-1.5">
                  <div className="flex items-center justify-between gap-2">
                    <p className="font-semibold text-sm text-foreground">{selectedHotspot.label}</p>
                    <Badge variant="secondary" className="text-[11px]">
                      {selectedHotspot.role}
                    </Badge>
                  </div>
                  <p className="text-xs text-muted-foreground leading-relaxed">
                    {selectedHotspot.purpose}
                  </p>
                </div>
              )}

              <div className="space-y-1.5 max-h-60 overflow-y-auto pr-1">
                {hotspots.map((hs, idx) => {
                  const isSel = hs.id === selectedHotspotId;
                  const seen = viewedHotspots.includes(hs.id);
                  return (
                    <button
                      key={hs.id}
                      type="button"
                      onClick={() => handleSelectHotspot(hs.id)}
                      className={`w-full text-left flex items-center justify-between gap-2 px-3 py-2 rounded-lg border text-xs transition-colors ${
                        isSel
                          ? 'bg-primary/10 border-primary font-semibold'
                          : 'bg-card border-border hover:bg-muted/40'
                      }`}
                    >
                      <span className="flex items-center gap-2 truncate">
                        <span className="w-5 h-5 rounded-full bg-muted flex items-center justify-center text-[11px] font-bold shrink-0">
                          {idx + 1}
                        </span>
                        <span className="truncate">{hs.label}</span>
                      </span>
                      {seen && <CheckCircle2 className="w-3.5 h-3.5 text-emerald-500 shrink-0" />}
                    </button>
                  );
                })}
              </div>
            </CardContent>
          </Card>

          {/* Educational Guide & Protected Reference Photos */}
          <Card className="border-border">
            <CardContent className="p-4">
              <Tabs defaultValue="guide" className="w-full">
                <TabsList className="grid w-full grid-cols-2">
                  <TabsTrigger value="guide" className="text-xs gap-1">
                    <Target className="w-3.5 h-3.5" />
                    Explanation
                  </TabsTrigger>
                  <TabsTrigger value="photos" className="text-xs gap-1">
                    <ImageIcon className="w-3.5 h-3.5" />
                    Photos ({photoUrls.length})
                  </TabsTrigger>
                </TabsList>

                <TabsContent value="guide" className="space-y-3 mt-3 text-xs">
                  <div>
                    <p className="font-semibold text-foreground mb-1">Overview</p>
                    <p className="text-muted-foreground leading-relaxed">{lesson.summary_explanation}</p>
                  </div>
                  <Separator />
                  <div>
                    <p className="font-semibold text-foreground mb-1">Working Principle</p>
                    <p className="text-muted-foreground leading-relaxed">{lesson.working_principle}</p>
                  </div>
                  {Array.isArray(lesson.learning_objectives) && lesson.learning_objectives.length > 0 && (
                    <>
                      <Separator />
                      <div>
                        <p className="font-semibold text-foreground mb-1">Learning Objectives</p>
                        <ul className="list-disc pl-4 space-y-1 text-muted-foreground">
                          {lesson.learning_objectives.map((obj, idx) => (
                            <li key={idx}>{obj}</li>
                          ))}
                        </ul>
                      </div>
                    </>
                  )}
                  {lesson.example_application && (
                    <>
                      <Separator />
                      <div>
                        <p className="font-semibold text-foreground mb-1 flex items-center gap-1">
                          <Sparkles className="w-3.5 h-3.5 text-primary" />
                          Example Application
                        </p>
                        <p className="text-muted-foreground leading-relaxed">{lesson.example_application}</p>
                      </div>
                    </>
                  )}
                  {(lesson.attribution || lesson.scene_spec?.metadata?.attribution) && (() => {
                    const attr = lesson.attribution || lesson.scene_spec.metadata.attribution;
                    return (
                      <>
                        <Separator />
                        <div className="rounded-lg border border-border bg-muted/30 p-2.5 space-y-1">
                          <p className="font-semibold text-foreground text-[11px]">3D Asset Attribution &amp; License</p>
                          <p className="text-muted-foreground">
                            Model: <strong>{attr.model_title || lesson.object_name}</strong> ({attr.provider || 'ClassFlow'})
                          </p>
                          {attr.author_name && (
                            <p className="text-muted-foreground">
                              Creator:{' '}
                              {attr.author_url ? (
                                <a href={attr.author_url} target="_blank" rel="noreferrer" className="text-primary underline inline-flex items-center gap-0.5">
                                  {attr.author_name}
                                  <ExternalLink className="w-2.5 h-2.5" />
                                </a>
                              ) : attr.author_name}
                            </p>
                          )}
                          {attr.license_label && (
                            <p className="text-muted-foreground">
                              License:{' '}
                              {attr.license_url ? (
                                <a href={attr.license_url} target="_blank" rel="noreferrer" className="text-primary underline">
                                  {attr.license_label}
                                </a>
                              ) : attr.license_label}
                            </p>
                          )}
                          {attr.model_url && (
                            <a href={attr.model_url} target="_blank" rel="noreferrer" className="text-primary underline inline-flex items-center gap-1">
                              View original on {attr.provider}
                              <ExternalLink className="w-3 h-3" />
                            </a>
                          )}
                        </div>
                      </>
                    );
                  })()}
                </TabsContent>

                <TabsContent value="photos" className="mt-3 space-y-3">
                  {photoUrls.length === 0 ? (
                    <p className="text-xs text-muted-foreground text-center py-6">
                      No uploaded source photos attached.
                    </p>
                  ) : (
                    photoUrls.map((p, idx) => (
                      <div key={p.id} className="rounded-lg border border-border overflow-hidden bg-muted/20">
                        <img
                          src={p.blobUrl}
                          alt={p.original_name}
                          className="w-full h-40 object-contain bg-slate-950/80"
                        />
                        <div className="px-3 py-1.5 flex items-center justify-between text-[11px] text-muted-foreground">
                          <span className="truncate">{p.original_name}</span>
                          <span>View {idx + 1}</span>
                        </div>
                      </div>
                    ))
                  )}
                </TabsContent>
              </Tabs>
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  );
}
