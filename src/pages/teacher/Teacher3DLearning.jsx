import React, { useCallback, useEffect, useMemo, useState } from 'react';
import LessonViewer from '@/components/learning3d/LessonViewer';
import LocalModelPreview from '@/components/learning3d/LocalModelPreview';
import { learning3dAPI } from '@/services/api';
import { analyzePhotoFile } from '@/utils/learning3dImageAnalyzer';
import { validateAndInspectModelFile } from '@/utils/learning3dModelInspector';
import { PageHeader } from '@/components/ui/page-header';
import { StatCard } from '@/components/ui/stat-card';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Progress } from '@/components/ui/progress';
import { EmptyState } from '@/components/ui/empty-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { toast } from 'sonner';
import {
  AlertTriangle,
  ArrowLeft,
  BarChart3,
  Box,
  CheckCircle2,
  Cpu,
  Edit2,
  ExternalLink,
  Eye,
  FileUp,
  History,
  Info,
  KeyRound,
  Layers,
  Loader2,
  Plus,
  RefreshCw,
  Search,
  Send,
  ShieldCheck,
  Sparkles,
  Trash2,
  Unlink,
  Upload,
  Users,
} from 'lucide-react';

const CATEGORIES = [
  { value: 'electronics', label: 'Electronics & Microcontrollers' },
  { value: 'optics_ranging', label: 'Optics & Range Sensing (LiDAR)' },
  { value: 'wave_ranging', label: 'Wave & Acoustic Ranging (Ultrasonic)' },
  { value: 'optical_imaging', label: 'Optical Instruments & Lenses' },
  { value: 'mechanics_actuators', label: 'Mechanics, Motors & Turbines' },
  { value: 'fluid_thermal', label: 'Fluids, Hydraulics & Thermal' },
  { value: 'biology_anatomy', label: 'Biology & Anatomy' },
  { value: 'earth_science', label: 'Earth & Environmental Science' },
  { value: 'chemistry_lab', label: 'Chemistry & Lab Apparatus' },
  { value: 'general_conceptual', label: 'General Scientific Model' },
];

const GENERATION_STEPS = [
  'Validating object name, variant metadata & photo features',
  'Running dual name + visual signature & conflict check',
  'Querying Sketchfab 3D repository & procedural blueprints',
  'Binding interactive simulation & saving private draft',
];

export default function Teacher3DLearning() {
  const [lessons, setLessons] = useState([]);
  const [capabilities, setCapabilities] = useState(null);
  const [loading, setLoading] = useState(true);
  const [studentsList, setStudentsList] = useState([]);

  // Sketchfab OAuth Authorization Status
  const [sfStatus, setSfStatus] = useState({
    oauth_app_configured: false,
    connected: false,
    account_username: '',
  });
  const [sfConnectOpen, setSfConnectOpen] = useState(false);
  const [sfManualToken, setSfManualToken] = useState('');
  const [connectingSf, setConnectingSf] = useState(false);

  // Upload & Auto-Generate Modal (Photo -> Generate)
  const [uploadOpen, setUploadOpen] = useState(false);
  const [uploadObjectName, setUploadObjectName] = useState('');
  const [uploadManufacturer, setUploadManufacturer] = useState('');
  const [uploadModelNumber, setUploadModelNumber] = useState('');
  const [uploadBoardVersion, setUploadBoardVersion] = useState('');
  const [selectedFiles, setSelectedFiles] = useState([]);
  const [filePreviews, setFilePreviews] = useState([]);
  const [uploadSemester, setUploadSemester] = useState('1');
  const [uploadHint, setUploadHint] = useState('');
  const [generating, setGenerating] = useState(false);
  const [genStepIdx, setGenStepIdx] = useState(0);
  const [genError, setGenError] = useState('');

  // First-Class Existing Model Upload Modal (Existing Model -> Upload)
  const [modelCreateOpen, setModelCreateOpen] = useState(false);
  const [modelObjName, setModelObjName] = useState('');
  const [modelVariant, setModelVariant] = useState('');
  const [modelManufacturer, setModelManufacturer] = useState('');
  const [modelNumberField, setModelNumberField] = useState('');
  const [modelCategory, setModelCategory] = useState('auto');
  const [modelForwardAxis, setModelForwardAxis] = useState('auto');
  const [modelSemester, setModelSemester] = useState('1');
  const [modelHint, setModelHint] = useState('');
  const [modelFile, setModelFile] = useState(null);
  const [modelInspecting, setModelInspecting] = useState(false);
  const [modelPreviewState, setModelPreviewState] = useState(null); // { gltf, inspection, cleanup }
  const [modelRefPhotos, setModelRefPhotos] = useState([]);
  const [modelRefPreviews, setModelRefPreviews] = useState([]);
  const [modelUploadError, setModelUploadError] = useState('');
  const [creatingFromModel, setCreatingFromModel] = useState(false);

  // First-Class Sketchfab Import Modal (Sketchfab -> Import)
  const [sfCreateOpen, setSfCreateOpen] = useState(false);
  const [sfCreateObjName, setSfCreateObjName] = useState('');
  const [sfCreateVariant, setSfCreateVariant] = useState('');
  const [sfCreateQuery, setSfCreateQuery] = useState('');
  const [sfCreateCategory, setSfCreateCategory] = useState('auto');
  const [sfCreateAxis, setSfCreateAxis] = useState('auto');
  const [sfCreateSemester, setSfCreateSemester] = useState('1');
  const [sfCreateHint, setSfCreateHint] = useState('');
  const [sfCreateCandidates, setSfCreateCandidates] = useState([]);
  const [sfCreateSearching, setSfCreateSearching] = useState(false);
  const [sfCreateSelectedUid, setSfCreateSelectedUid] = useState('');
  const [sfCreatePreviewUid, setSfCreatePreviewUid] = useState('');
  const [sfCreateError, setSfCreateError] = useState('');
  const [creatingFromSf, setCreatingFromSf] = useState(false);

  // Selected Draft / Lesson Studio
  const [activeLesson, setActiveLesson] = useState(null);
  const [studioTab, setStudioTab] = useState('preview');
  const [loadingLesson, setLoadingLesson] = useState(false);
  const [primaryPhotoUrl, setPrimaryPhotoUrl] = useState(null);

  // Confirm / Correct Recognition State
  const [confirmName, setConfirmName] = useState('');
  const [confirmCategory, setConfirmCategory] = useState('');
  const [confirmManufacturer, setConfirmManufacturer] = useState('');
  const [confirmModelNumber, setConfirmModelNumber] = useState('');
  const [confirmBoardVersion, setConfirmBoardVersion] = useState('');
  const [confirming, setConfirming] = useState(false);

  // Sketchfab Search, Preview, Import & Rollback State
  const [sfSearchQuery, setSfSearchQuery] = useState('');
  const [searchingSf, setSearchingSf] = useState(false);
  const [importingUid, setImportingUid] = useState(null);
  const [previewEmbedUid, setPreviewEmbedUid] = useState(null);
  const [rollingBackAssetId, setRollingBackAssetId] = useState(null);

  // Editable Fields State
  const [editForm, setEditForm] = useState(null);
  const [savingDraft, setSavingDraft] = useState(false);

  // Manual GLB Upload State
  const [uploadingGlb, setUploadingGlb] = useState(false);

  // Assignment & Publishing State
  const [assignMode, setAssignMode] = useState('semester');
  const [assignSemester, setAssignSemester] = useState('1');
  const [selectedStudentIds, setSelectedStudentIds] = useState([]);
  const [studentSearch, setStudentSearch] = useState('');
  const [publishing, setPublishing] = useState(false);

  // Student Progress Dialog
  const [progressLesson, setProgressLesson] = useState(null);
  const [progressRows, setProgressRows] = useState([]);
  const [loadingProgress, setLoadingProgress] = useState(false);

  // Delete Confirmation
  const [deletingLesson, setDeletingLesson] = useState(null);

  const fetchLessons = useCallback(async () => {
    setLoading(true);
    try {
      const res = await learning3dAPI.getLessons();
      const d = res.data?.data;
      if (Array.isArray(d)) {
        setLessons(d);
      } else {
        setLessons(d?.lessons || []);
        setCapabilities(d?.capabilities || null);
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to load 3D Learning lessons.');
    } finally {
      setLoading(false);
    }
  }, []);

  const fetchStudents = useCallback(async () => {
    try {
      const res = await learning3dAPI.getAssignableStudents();
      setStudentsList(res.data?.data || []);
    } catch {
      // Optional until assignment step
    }
  }, []);

  const fetchSketchfabStatus = useCallback(async () => {
    try {
      const res = await learning3dAPI.getSketchfabStatus();
      if (res.data?.data) {
        setSfStatus(res.data.data);
      }
    } catch {
      // Silent optional status check
    }
  }, []);

  useEffect(() => {
    fetchLessons();
    fetchStudents();
    fetchSketchfabStatus();
  }, [fetchLessons, fetchStudents, fetchSketchfabStatus]);

  useEffect(() => {
    const onMessage = (event) => {
      if (event?.data?.type === 'classflow_sketchfab_connected') {
        toast.success(`Connected Sketchfab account (${event.data.username || 'verified'})`);
        setSfConnectOpen(false);
        fetchSketchfabStatus();
      }
    };
    window.addEventListener('message', onMessage);
    return () => window.removeEventListener('message', onMessage);
  }, [fetchSketchfabStatus]);

  // Cleanup thumbnail object URLs & local model preview URLs
  useEffect(() => {
    return () => {
      filePreviews.forEach((p) => URL.revokeObjectURL(p.url));
    };
  }, [filePreviews]);

  useEffect(() => {
    return () => {
      modelRefPreviews.forEach((p) => URL.revokeObjectURL(p.url));
    };
  }, [modelRefPreviews]);

  useEffect(() => {
    return () => {
      modelPreviewState?.cleanup?.();
    };
  }, [modelPreviewState]);

  // Load primary reference photo cleanly inside Studio for side-by-side candidate review
  useEffect(() => {
    let active = true;
    let objectUrl = null;
    const loadRefPhoto = async () => {
      const srcAsset = (activeLesson?.assets || []).find((a) => a.asset_kind === 'source_photo');
      if (!activeLesson?.id || !srcAsset) {
        setPrimaryPhotoUrl(null);
        return;
      }
      try {
        const url = await learning3dAPI.fetchProtectedAssetBlobUrl(activeLesson.id, srcAsset.id);
        if (!active) {
          URL.revokeObjectURL(url);
          return;
        }
        objectUrl = url;
        setPrimaryPhotoUrl(url);
      } catch {
        if (active) setPrimaryPhotoUrl(null);
      }
    };
    loadRefPhoto();
    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [activeLesson?.id, activeLesson?.assets]);

  const hydrateStudioFromLesson = useCallback((lessonData) => {
    setActiveLesson(lessonData);
    setConfirmName(lessonData.object_name || '');
    setConfirmCategory(lessonData.object_category || 'general_conceptual');
    setConfirmManufacturer(lessonData.manufacturer || '');
    setConfirmModelNumber(lessonData.model_number || '');
    setConfirmBoardVersion(lessonData.board_version || '');
    setSfSearchQuery(
      [lessonData.object_name, lessonData.manufacturer, lessonData.model_number].filter(Boolean).join(' ')
    );
    setPreviewEmbedUid(null);
    setEditForm({
      title: lessonData.title || '',
      subject: lessonData.subject || '',
      object_name: lessonData.object_name || '',
      manufacturer: lessonData.manufacturer || '',
      model_number: lessonData.model_number || '',
      board_version: lessonData.board_version || '',
      forward_axis: lessonData.scene_spec?.metadata?.forward_axis || 'auto',
      summary_explanation: lessonData.summary_explanation || '',
      working_principle: lessonData.working_principle || '',
      approximation_note: lessonData.approximation_note || '',
      example_application: lessonData.example_application || '',
      objectivesText: (lessonData.learning_objectives || []).join('\n'),
      hotspots: Array.isArray(lessonData.scene_spec?.hotspots)
        ? lessonData.scene_spec.hotspots.map((h) => ({ ...h }))
        : [],
      controls: Array.isArray(lessonData.scene_spec?.simulation?.controls)
        ? lessonData.scene_spec.simulation.controls.map((c) => ({ ...c }))
        : [],
    });

    setAssignMode(lessonData.assignment_mode === 'students' ? 'students' : 'semester');
    setAssignSemester(String(lessonData.semester ?? '1'));
    const existingSids = (lessonData.assignments || [])
      .filter((a) => a.student_id)
      .map((a) => Number(a.student_id));
    setSelectedStudentIds(existingSids);
  }, []);

  const openLessonStudio = async (lessonId, initialTab = 'preview') => {
    setLoadingLesson(true);
    setStudioTab(initialTab);
    try {
      const res = await learning3dAPI.getLesson(lessonId);
      const full = res.data?.data;
      if (!full) throw new Error('Lesson not found');
      hydrateStudioFromLesson(full);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Unable to open 3D Learning lesson.');
    } finally {
      setLoadingLesson(false);
    }
  };

  const handleFilePick = (e) => {
    const picked = Array.from(e.target.files || []).slice(0, 5);
    setGenError('');
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    for (const f of picked) {
      if (!allowed.includes(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name)) {
        setGenError('Only JPG, PNG, and WebP photos are supported.');
        return;
      }
      if (f.size > 8 * 1024 * 1024) {
        setGenError(`"${f.name}" exceeds the 8 MB per-image limit.`);
        return;
      }
    }
    filePreviews.forEach((p) => URL.revokeObjectURL(p.url));
    setSelectedFiles(picked);
    setFilePreviews(picked.map((f) => ({ name: f.name, size: f.size, url: URL.createObjectURL(f) })));
  };

  const handleGenerate = async (e) => {
    e.preventDefault();
    const trimmedName = uploadObjectName.trim();
    if (trimmedName.length < 2) {
      setGenError('Please enter the exact object or component name along with its reference photo.');
      return;
    }
    if (selectedFiles.length === 0) {
      setGenError('Please upload at least one reference photograph (JPG, PNG, or WebP).');
      return;
    }

    setGenerating(true);
    setGenError('');
    setGenStepIdx(0);

    try {
      const visual = await analyzePhotoFile(selectedFiles[0]);
      setGenStepIdx(1);

      const fd = new FormData();
      fd.append('object_name', trimmedName);
      if (uploadManufacturer.trim()) fd.append('manufacturer', uploadManufacturer.trim());
      if (uploadModelNumber.trim()) fd.append('model_number', uploadModelNumber.trim());
      if (uploadBoardVersion.trim()) fd.append('board_version', uploadBoardVersion.trim());
      selectedFiles.forEach((f) => fd.append('photos[]', f));
      fd.append('semester', uploadSemester);
      fd.append('hint', uploadHint.trim());
      fd.append('visual_analysis_json', JSON.stringify(visual));

      const stepTimer = setTimeout(() => setGenStepIdx(2), 550);
      const stepTimer2 = setTimeout(() => setGenStepIdx(3), 1150);

      const res = await learning3dAPI.generateFromPhotos(fd);
      clearTimeout(stepTimer);
      clearTimeout(stepTimer2);
      setGenStepIdx(3);

      const created = res.data?.data;
      if (!created) throw new Error('Pipeline did not return a lesson draft.');

      if (created.recognition_status === 'conflict_confirmation_required') {
        toast.warning(`Name vs photo mismatch flagged for "${created.object_name}" — please confirm the exact variant.`);
      } else if (created.recognition_status === 'needs_confirmation') {
        toast.info('Draft created — please confirm variant and inspect 3D candidates before publishing.');
      } else {
        toast.success('Interactive 3D lesson draft generated!');
      }

      setUploadOpen(false);
      setUploadObjectName('');
      setUploadManufacturer('');
      setUploadModelNumber('');
      setUploadBoardVersion('');
      setSelectedFiles([]);
      setFilePreviews([]);
      setUploadHint('');
      await fetchLessons();
      hydrateStudioFromLesson(created);
      setStudioTab(
        created.recognition_status === 'conflict_confirmation_required'
          ? 'preview'
          : created.candidate_assets?.length
            ? 'assets'
            : 'preview'
      );
    } catch (error) {
      const msg = error?.response?.data?.message || error?.message || '3D generation failed.';
      setGenError(msg);
      toast.error(msg);
    } finally {
      setGenerating(false);
    }
  };

  const handleConfirmObject = async (overrideName = null, overrideCategory = null, overrideConflict = true) => {
    if (!activeLesson) return;
    const objName = (overrideName ?? confirmName).trim();
    if (!objName) {
      toast.error('Please enter the exact object or variant name to regenerate the 3D scene.');
      return;
    }
    setConfirming(true);
    try {
      const res = await learning3dAPI.confirmAndRegenerate(activeLesson.id, {
        object_name: objName,
        object_category: overrideCategory ?? confirmCategory,
        manufacturer: confirmManufacturer.trim(),
        model_number: confirmModelNumber.trim(),
        board_version: confirmBoardVersion.trim(),
        teacher_hint: activeLesson.teacher_hint || '',
        override_conflict: overrideConflict,
        keep_active_model:
          activeLesson.reconstruction_mode === 'uploaded_existing_model' ||
          activeLesson.reconstruction_mode === 'sketchfab_imported_gltf',
      });
      const updated = res.data?.data;
      if (updated) {
        hydrateStudioFromLesson(updated);
        toast.success(`3D scene & working simulation regenerated for "${updated.object_name}".`);
        await fetchLessons();
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to regenerate 3D lesson.');
    } finally {
      setConfirming(false);
    }
  };

  const handleConnectSketchfabOAuth = async () => {
    if (!sfStatus.oauth_app_configured) {
      setSfConnectOpen(true);
      return;
    }
    setConnectingSf(true);
    try {
      const res = await learning3dAPI.getSketchfabAuthUrl();
      const url = res.data?.data?.authorize_url;
      if (!url) throw new Error('Authorization URL unavailable');
      window.open(url, 'sketchfab_oauth', 'width=640,height=740');
    } catch (error) {
      toast.error(error?.response?.data?.message || 'OAuth redirect unavailable — authorize with token below.');
      setSfConnectOpen(true);
    } finally {
      setConnectingSf(false);
    }
  };

  const handleSaveSketchfabManualToken = async (e) => {
    e.preventDefault();
    if (!sfManualToken.trim()) {
      toast.error('Please paste your Sketchfab OAuth / API Bearer token.');
      return;
    }
    setConnectingSf(true);
    try {
      const res = await learning3dAPI.saveSketchfabToken({ access_token: sfManualToken.trim() });
      const info = res.data?.data;
      setSfStatus((prev) => ({
        ...prev,
        connected: true,
        account_username: info?.account_username || 'verified',
      }));
      setSfManualToken('');
      setSfConnectOpen(false);
      toast.success(`Connected Sketchfab as @${info?.account_username || 'account'}`);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Invalid Sketchfab token.');
    } finally {
      setConnectingSf(false);
    }
  };

  const handleDisconnectSketchfab = async () => {
    try {
      await learning3dAPI.disconnectSketchfab();
      setSfStatus((prev) => ({ ...prev, connected: false, account_username: '' }));
      toast.success('Sketchfab authorization removed.');
    } catch {
      toast.error('Failed to disconnect Sketchfab.');
    }
  };

  const handleSearchSketchfab = async (e) => {
    e?.preventDefault();
    if (!activeLesson) return;
    setSearchingSf(true);
    try {
      const res = await learning3dAPI.searchSketchfab(activeLesson.id, { query: sfSearchQuery.trim() });
      const cands = res.data?.data?.candidates || [];
      setActiveLesson((prev) => (prev ? { ...prev, candidate_assets: cands } : prev));
      toast.success(`Found ${cands.length} license-compatible Sketchfab candidate(s).`);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Sketchfab search failed.');
    } finally {
      setSearchingSf(false);
    }
  };

  const handleImportSketchfab = async (uid) => {
    if (!activeLesson) return;
    if (!sfStatus.connected) {
      setSfConnectOpen(true);
      toast.info('Please authorize Sketchfab first to use the official Download API.');
      return;
    }
    setImportingUid(uid);
    try {
      const res = await learning3dAPI.importSketchfab(activeLesson.id, { uid });
      if (res.data?.data) {
        hydrateStudioFromLesson(res.data.data);
        toast.success('Imported verified glTF/GLB asset! Previous version preserved for rollback.');
        setStudioTab('preview');
        await fetchLessons();
      }
    } catch (error) {
      const msg = error?.response?.data?.message || 'Failed to import Sketchfab model.';
      toast.error(msg);
      if (error?.response?.status === 401) setSfConnectOpen(true);
    } finally {
      setImportingUid(null);
    }
  };

  const handleRollbackAsset = async (assetId = 'procedural') => {
    if (!activeLesson) return;
    setRollingBackAssetId(assetId);
    try {
      const res = await learning3dAPI.rollbackAsset(activeLesson.id, { asset_id: assetId });
      if (res.data?.data) {
        hydrateStudioFromLesson(res.data.data);
        toast.success('3D model asset version restored.');
        await fetchLessons();
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to roll back 3D model asset.');
    } finally {
      setRollingBackAssetId(null);
    }
  };

  const handleSaveDraft = async () => {
    if (!activeLesson || !editForm) return;
    if (!editForm.title.trim()) {
      toast.error('Lesson title is required.');
      return;
    }
    setSavingDraft(true);
    try {
      const res = await learning3dAPI.updateLesson(activeLesson.id, {
        title: editForm.title.trim(),
        subject: editForm.subject.trim() || 'STEM',
        object_name: editForm.object_name.trim() || activeLesson.object_name,
        manufacturer: editForm.manufacturer?.trim() || '',
        model_number: editForm.model_number?.trim() || '',
        board_version: editForm.board_version?.trim() || '',
        forward_axis: editForm.forward_axis || 'auto',
        summary_explanation: editForm.summary_explanation,
        working_principle: editForm.working_principle,
        approximation_note: editForm.approximation_note,
        example_application: editForm.example_application,
        learning_objectives: editForm.objectivesText
          .split('\n')
          .map((l) => l.trim())
          .filter(Boolean),
        hotspots: editForm.hotspots,
        simulation_controls: editForm.controls,
      });
      const updated = res.data?.data;
      if (updated) {
        hydrateStudioFromLesson(updated);
        toast.success('Draft changes saved.');
        await fetchLessons();
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to save changes.');
    } finally {
      setSavingDraft(false);
    }
  };

  const handleModelFileSelect = async (e) => {
    const picked = e.target.files?.[0];
    setModelUploadError('');
    modelPreviewState?.cleanup?.();
    setModelPreviewState(null);
    setModelFile(null);
    if (!picked) return;

    setModelInspecting(true);
    const res = await validateAndInspectModelFile(picked);
    setModelInspecting(false);

    if (!res.ok) {
      setModelUploadError(res.error);
      e.target.value = '';
      return;
    }

    setModelFile(picked);
    setModelPreviewState({ gltf: res.gltf, inspection: res.inspection, cleanup: res.cleanup });
    if (!modelObjName.trim()) {
      const cleanTitle = picked.name
        .replace(/\.(glb|gltf|zip)$/i, '')
        .replace(/[_-]+/g, ' ')
        .trim();
      if (cleanTitle.length >= 2) {
        setModelObjName(cleanTitle);
      }
    }
  };

  const handleModelRefPhotoPick = (e) => {
    const picked = Array.from(e.target.files || []).slice(0, 3);
    setModelUploadError('');
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    for (const f of picked) {
      if (!allowed.includes(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name)) {
        setModelUploadError('Reference photos must be JPG, PNG, or WebP.');
        return;
      }
      if (f.size > 8 * 1024 * 1024) {
        setModelUploadError(`"${f.name}" exceeds the 8 MB limit.`);
        return;
      }
    }
    modelRefPreviews.forEach((p) => URL.revokeObjectURL(p.url));
    setModelRefPhotos(picked);
    setModelRefPreviews(picked.map((f) => ({ name: f.name, url: URL.createObjectURL(f) })));
  };

  const handleCreateFromExistingModel = async (e) => {
    e.preventDefault();
    const trimmedName = modelObjName.trim();
    if (trimmedName.length < 2) {
      setModelUploadError('Please enter the object name for this 3D model.');
      return;
    }
    if (!modelFile || !modelPreviewState?.inspection) {
      setModelUploadError('Please select and validate a .glb, .gltf, or glTF .zip archive first.');
      return;
    }

    setCreatingFromModel(true);
    setModelUploadError('');
    try {
      const fd = new FormData();
      fd.append('model', modelFile);
      fd.append('object_name', trimmedName);
      if (modelVariant.trim()) fd.append('board_version', modelVariant.trim());
      if (modelManufacturer.trim()) fd.append('manufacturer', modelManufacturer.trim());
      if (modelNumberField.trim()) fd.append('model_number', modelNumberField.trim());
      if (modelCategory !== 'auto') fd.append('object_category', modelCategory);
      fd.append('forward_axis', modelForwardAxis);
      fd.append('semester', modelSemester);
      if (modelHint.trim()) fd.append('hint', modelHint.trim());
      fd.append('model_inspection_json', JSON.stringify(modelPreviewState.inspection));
      modelRefPhotos.forEach((f) => fd.append('photos[]', f));

      const res = await learning3dAPI.createFromUploadedModel(fd);
      const created = res.data?.data;
      if (!created) throw new Error('Failed to create 3D lesson from uploaded model.');

      toast.success('Existing 3D model uploaded cleanly with generated learning content & animation!');
      setModelCreateOpen(false);
      modelPreviewState?.cleanup?.();
      setModelPreviewState(null);
      setModelFile(null);
      setModelObjName('');
      setModelVariant('');
      setModelManufacturer('');
      setModelNumberField('');
      setModelCategory('auto');
      setModelForwardAxis('auto');
      setModelHint('');
      setModelRefPhotos([]);
      setModelRefPreviews([]);

      await fetchLessons();
      hydrateStudioFromLesson(created);
      setStudioTab('preview');
    } catch (error) {
      const msg = error?.response?.data?.message || error?.message || 'Uploaded model validation failed.';
      setModelUploadError(msg);
      toast.error(msg);
    } finally {
      setCreatingFromModel(false);
    }
  };

  const handlePublicSketchfabSearch = async (e) => {
    e?.preventDefault();
    const q = (sfCreateQuery || sfCreateObjName).trim();
    if (q.length < 2) {
      setSfCreateError('Enter an object name or search keywords (min 2 characters).');
      return;
    }
    setSfCreateSearching(true);
    setSfCreateError('');
    try {
      const res = await learning3dAPI.searchSketchfabPublic({
        query: q,
        variant_key: sfCreateVariant.trim(),
      });
      const list = res.data?.data?.candidates || [];
      setSfCreateCandidates(list);
      if (list.length > 0 && !sfCreateSelectedUid) {
        setSfCreateSelectedUid(list[0].uid);
      }
      if (list.length === 0) {
        setSfCreateError('No license-compatible downloadable Sketchfab models matched cleanly.');
      }
    } catch (error) {
      setSfCreateError(error?.response?.data?.message || 'Sketchfab search failed.');
    } finally {
      setSfCreateSearching(false);
    }
  };

  const handleCreateFromSketchfab = async (e) => {
    e.preventDefault();
    const trimmedName = sfCreateObjName.trim();
    if (trimmedName.length < 2) {
      setSfCreateError('Please enter the object name for this lesson.');
      return;
    }
    if (!sfCreateSelectedUid) {
      setSfCreateError('Please search and select a verified Sketchfab candidate to import.');
      return;
    }
    if (!sfStatus.connected) {
      setSfConnectOpen(true);
      toast.info('Connect your Sketchfab OAuth/API token first to download via official API.');
      return;
    }

    setCreatingFromSf(true);
    setSfCreateError('');
    try {
      const res = await learning3dAPI.createFromSketchfab({
        uid: sfCreateSelectedUid,
        object_name: trimmedName,
        board_version: sfCreateVariant.trim(),
        object_category: sfCreateCategory === 'auto' ? '' : sfCreateCategory,
        forward_axis: sfCreateAxis,
        semester: Number(sfCreateSemester),
        teacher_hint: sfCreateHint.trim(),
      });
      const created = res.data?.data;
      if (!created) throw new Error('Sketchfab lesson creation failed.');

      toast.success('Sketchfab 3D model imported with generated working demonstration!');
      setSfCreateOpen(false);
      setSfCreateObjName('');
      setSfCreateVariant('');
      setSfCreateQuery('');
      setSfCreateHint('');
      setSfCreateCandidates([]);
      setSfCreateSelectedUid('');

      await fetchLessons();
      hydrateStudioFromLesson(created);
      setStudioTab('preview');
    } catch (error) {
      const msg = error?.response?.data?.message || error?.message || 'Sketchfab import failed.';
      setSfCreateError(msg);
      toast.error(msg);
    } finally {
      setCreatingFromSf(false);
    }
  };

  const handleUploadCustomGlb = async (e) => {
    const file = e.target.files?.[0];
    if (!file || !activeLesson) return;

    setUploadingGlb(true);
    try {
      const check = await validateAndInspectModelFile(file);
      if (!check.ok) {
        toast.error(check.error);
        return;
      }
      check.cleanup?.();

      const fd = new FormData();
      fd.append('model', file);
      fd.append('model_inspection_json', JSON.stringify(check.inspection));
      const res = await learning3dAPI.uploadCustomModel(activeLesson.id, fd);
      if (res.data?.data) {
        hydrateStudioFromLesson(res.data.data);
        toast.success('Validated 3D model attached to lesson.');
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to upload 3D model.');
    } finally {
      setUploadingGlb(false);
      e.target.value = '';
    }
  };

  const handlePublish = async () => {
    if (!activeLesson) return;
    if (assignMode === 'students' && selectedStudentIds.length === 0) {
      toast.error('Please select at least one student to assign.');
      return;
    }
    setPublishing(true);
    try {
      // Save latest edits first if edited
      if (editForm?.title?.trim()) {
        await learning3dAPI.updateLesson(activeLesson.id, {
          title: editForm.title.trim(),
          subject: editForm.subject.trim() || 'STEM',
          object_name: editForm.object_name.trim() || activeLesson.object_name,
          manufacturer: editForm.manufacturer?.trim() || '',
          model_number: editForm.model_number?.trim() || '',
          board_version: editForm.board_version?.trim() || '',
          forward_axis: editForm.forward_axis || 'auto',
          summary_explanation: editForm.summary_explanation,
          working_principle: editForm.working_principle,
          approximation_note: editForm.approximation_note,
          example_application: editForm.example_application,
          learning_objectives: editForm.objectivesText
            .split('\n')
            .map((l) => l.trim())
            .filter(Boolean),
          hotspots: editForm.hotspots,
          simulation_controls: editForm.controls,
        });
      }

      const res = await learning3dAPI.publishLesson(activeLesson.id, {
        assignment_mode: assignMode,
        semester: assignMode === 'semester' ? Number(assignSemester) : null,
        student_ids: assignMode === 'students' ? selectedStudentIds : [],
      });
      if (res.data?.data) {
        hydrateStudioFromLesson(res.data.data);
        toast.success('3D Learning lesson published and assigned to students!');
        await fetchLessons();
      }
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to publish lesson.');
    } finally {
      setPublishing(false);
    }
  };

  const openProgressReport = async (lesson) => {
    setProgressLesson(lesson);
    setLoadingProgress(true);
    setProgressRows([]);
    try {
      const res = await learning3dAPI.getProgressReport(lesson.id);
      setProgressRows(res.data?.data || []);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to load student progress.');
    } finally {
      setLoadingProgress(false);
    }
  };

  const handleDeleteLesson = async () => {
    if (!deletingLesson) return;
    try {
      await learning3dAPI.deleteLesson(deletingLesson.id);
      toast.success('3D Learning lesson deleted.');
      if (activeLesson?.id === deletingLesson.id) setActiveLesson(null);
      setDeletingLesson(null);
      await fetchLessons();
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to delete lesson.');
    }
  };

  const filteredStudents = useMemo(() => {
    if (!studentSearch.trim()) return studentsList;
    const q = studentSearch.toLowerCase();
    return studentsList.filter(
      (s) =>
        s.name?.toLowerCase().includes(q) ||
        s.email?.toLowerCase().includes(q) ||
        s.enrollment_no?.toLowerCase().includes(q) ||
        `sem ${s.semester}`.includes(q)
    );
  }, [studentsList, studentSearch]);

  const stats = useMemo(() => {
    const total = lessons.length;
    const drafts = lessons.filter((l) => l.status === 'draft').length;
    const published = lessons.filter((l) => l.status === 'published').length;
    const engaged = lessons.reduce((acc, l) => acc + Number(l.student_engagement_count || 0), 0);
    return { total, drafts, published, engaged };
  }, [lessons]);

  // ---- Draft / Lesson Review Studio View ----
  if (activeLesson && editForm) {
    const isConflict = activeLesson.recognition_status === 'conflict_confirmation_required';
    const needsConfirm = activeLesson.recognition_status === 'needs_confirmation';
    const modelAssets = (activeLesson.assets || []).filter((a) => a.asset_kind !== 'source_photo');
    const sfCandidates = Array.isArray(activeLesson.candidate_assets) ? activeLesson.candidate_assets : [];
    const sortedModelVersions = [...modelAssets].sort((a, b) => (b.asset_version || 0) - (a.asset_version || 0));

    return (
      <div className="space-y-5 animate-fade-in">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="ghost" onClick={() => setActiveLesson(null)} className="gap-1.5">
              <ArrowLeft className="w-4 h-4" />
              All 3D Lessons
            </Button>
            <Badge variant={activeLesson.status === 'published' ? 'default' : 'secondary'}>
              {activeLesson.status === 'published' ? 'Published' : 'Private Draft'}
            </Badge>
            <Badge variant="outline">
              Confidence: {Math.round((activeLesson.recognition_confidence || 0) * 100)}%
            </Badge>
            <Badge variant="outline">
              Asset v{activeLesson.active_asset_version || 1}
            </Badge>
            {activeLesson.audit_status === 'needs_review' && (
              <Badge variant="outline" className="border-amber-500/50 text-amber-700 dark:text-amber-400">
                Audit Review Suggested
              </Badge>
            )}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setSfConnectOpen(true)}
              className="gap-1.5"
            >
              <KeyRound className="w-3.5 h-3.5" />
              {sfStatus.connected ? `Sketchfab: @${sfStatus.account_username || 'Connected'}` : 'Connect Sketchfab'}
            </Button>
            {activeLesson.status === 'published' && (
              <Button variant="outline" size="sm" onClick={() => openProgressReport(activeLesson)} className="gap-1.5">
                <BarChart3 className="w-4 h-4" />
                Student Progress
              </Button>
            )}
            <Button variant="outline" size="sm" onClick={handleSaveDraft} disabled={savingDraft} className="gap-1.5">
              {savingDraft ? <Loader2 className="w-4 h-4 animate-spin" /> : <CheckCircle2 className="w-4 h-4" />}
              Save Changes
            </Button>
            <Button size="sm" onClick={() => setStudioTab('assign')} className="gap-1.5">
              <Send className="w-4 h-4" />
              {activeLesson.status === 'published' ? 'Update Assignment' : 'Assign & Publish'}
            </Button>
          </div>
        </div>

        {/* Name-vs-Photo Conflict / Variant Verification / Audit Banner */}
        <Card
          className={
            isConflict
              ? 'border-destructive/60 bg-destructive/5'
              : needsConfirm || activeLesson.audit_status === 'needs_review'
                ? 'border-amber-500/60 bg-amber-500/5'
                : 'border-border'
          }
        >
          <CardContent className="p-4 space-y-3">
            <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
              <div className="space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  {isConflict || needsConfirm ? (
                    <AlertTriangle className={`w-4 h-4 ${isConflict ? 'text-destructive' : 'text-amber-600'}`} />
                  ) : (
                    <ShieldCheck className="w-4 h-4 text-primary" />
                  )}
                  <span className="font-semibold text-sm">
                    {isConflict
                      ? 'Name vs Reference Photo Conflict Detected — Confirmation Required'
                      : needsConfirm
                        ? 'Variant Confirmation Recommended'
                        : `Confirmed Object: ${activeLesson.object_name}`}
                  </span>
                  {activeLesson.variant_key && (
                    <Badge variant="outline" className="text-[11px] font-mono">
                      {activeLesson.variant_key}
                    </Badge>
                  )}
                  <Badge variant="outline" className="text-[11px]">
                    {activeLesson.reconstruction_mode}
                  </Badge>
                  {activeLesson.manufacturer && (
                    <Badge variant="secondary" className="text-[11px]">
                      {activeLesson.manufacturer} {activeLesson.model_number} {activeLesson.board_version}
                    </Badge>
                  )}
                </div>
                <p className="text-xs text-muted-foreground">
                  {isConflict
                    ? activeLesson.generation_error ||
                      'Your entered object name and the visual signature of the uploaded photo disagree. Choose the intended variant below before publishing.'
                    : activeLesson.audit_status === 'needs_review' && activeLesson.audit_notes
                      ? activeLesson.audit_notes
                      : 'Specify an exact variant, manufacturer, or board revision below at any time to re-resolve Sketchfab candidates and working simulations.'}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <Input
                  value={confirmName}
                  onChange={(e) => setConfirmName(e.target.value)}
                  placeholder="Exact object & variant name..."
                  className="sm:w-52 h-9"
                />
                <Input
                  value={confirmModelNumber}
                  onChange={(e) => setConfirmModelNumber(e.target.value)}
                  placeholder="Model # (optional)"
                  className="w-32 h-9"
                />
                <Select value={confirmCategory} onValueChange={setConfirmCategory}>
                  <SelectTrigger className="sm:w-44 h-9">
                    <SelectValue placeholder="Domain" />
                  </SelectTrigger>
                  <SelectContent>
                    {CATEGORIES.map((c) => (
                      <SelectItem key={c.value} value={c.value}>
                        {c.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <Button
                  size="sm"
                  onClick={() => handleConfirmObject(null, null, true)}
                  disabled={confirming}
                  className="gap-1.5 h-9"
                >
                  {confirming ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <RefreshCw className="w-3.5 h-3.5" />}
                  Confirm &amp; Regenerate
                </Button>
              </div>
            </div>

            {Array.isArray(activeLesson.candidates) && activeLesson.candidates.length > 0 && (isConflict || needsConfirm) && (
              <div className="flex flex-wrap items-center gap-2 pt-1">
                <span className="text-xs font-medium text-foreground">
                  {isConflict ? 'Resolve mismatch — use:' : 'Suggested variants:'}
                </span>
                {activeLesson.candidates.map((c, idx) => (
                  <Button
                    key={idx}
                    type="button"
                    size="sm"
                    variant={c.source === 'photo_visual_signature' ? 'default' : 'outline'}
                    className="h-7 text-xs gap-1.5"
                    disabled={confirming}
                    onClick={() => {
                      setConfirmName(c.name);
                      setConfirmCategory(c.category);
                      handleConfirmObject(c.name, c.category, true);
                    }}
                  >
                    <span>{c.name}</span>
                    <span className="opacity-75">
                      ({c.source === 'photo_visual_signature' ? 'Detected in Photo' : 'Entered Name'} • {Math.round((c.confidence || 0.5) * 100)}%)
                    </span>
                  </Button>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Studio Workspace Tabs */}
        <Tabs value={studioTab} onValueChange={setStudioTab}>
          <TabsList className="grid w-full sm:w-auto sm:inline-grid grid-cols-4">
            <TabsTrigger value="preview" className="gap-1.5">
              <Eye className="w-4 h-4" />
              Preview 3D Lab
            </TabsTrigger>
            <TabsTrigger value="assets" className="gap-1.5">
              <Layers className="w-4 h-4" />
              Assets &amp; Sketchfab
              {sfCandidates.length > 0 && (
                <Badge variant="secondary" className="ml-1 text-[10px] px-1.5 py-0">
                  {sfCandidates.length}
                </Badge>
              )}
            </TabsTrigger>
            <TabsTrigger value="edit" className="gap-1.5">
              <Edit2 className="w-4 h-4" />
              Customize Draft
            </TabsTrigger>
            <TabsTrigger value="assign" className="gap-1.5">
              <Users className="w-4 h-4" />
              Assign &amp; Publish
            </TabsTrigger>
          </TabsList>

          {/* 1. Preview Tab */}
          <TabsContent value="preview" className="mt-4">
            <LessonViewer lesson={activeLesson} isStudent={false} />
          </TabsContent>

          {/* 2. Asset Resolver, Sketchfab OAuth & Version Rollback Tab */}
          <TabsContent value="assets" className="mt-4 space-y-5">
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
              {/* Left Column: Teacher Photo + OAuth Connection + Version History */}
              <div className="lg:col-span-4 space-y-5">
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-sm flex items-center gap-2">
                      <ShieldCheck className="w-4 h-4 text-primary" />
                      Uploaded Reference View
                    </CardTitle>
                    <CardDescription className="text-xs">
                      Private to your workspace (never sent to Sketchfab search — only text descriptors are queried).
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="space-y-2">
                    {primaryPhotoUrl ? (
                      <div className="rounded-lg border border-border overflow-hidden bg-muted/20">
                        <img
                          src={primaryPhotoUrl}
                          alt={activeLesson.object_name}
                          className="w-full max-h-56 object-contain"
                        />
                      </div>
                    ) : (
                      <p className="text-xs text-muted-foreground py-4 text-center">No uploaded photo preview available.</p>
                    )}
                    <div className="text-xs text-muted-foreground space-y-0.5 pt-1">
                      <p><strong>Entered Name:</strong> {activeLesson.object_name}</p>
                      {(activeLesson.manufacturer || activeLesson.model_number || activeLesson.board_version) && (
                        <p>
                          <strong>Details:</strong>{' '}
                          {[activeLesson.manufacturer, activeLesson.model_number, activeLesson.board_version]
                            .filter(Boolean)
                            .join(' • ')}
                        </p>
                      )}
                    </div>
                  </CardContent>
                </Card>

                {/* Sketchfab OAuth Status Card */}
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-sm flex items-center justify-between">
                      <span className="flex items-center gap-2">
                        <KeyRound className="w-4 h-4 text-primary" />
                        Sketchfab Official API
                      </span>
                      <Badge variant={sfStatus.connected ? 'default' : 'secondary'}>
                        {sfStatus.connected ? 'Connected' : 'Not Connected'}
                      </Badge>
                    </CardTitle>
                    <CardDescription className="text-xs">
                      Public candidate search works automatically. Official Sketchfab OAuth authorization is required to download &amp; import verified glTF/GLB assets.
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="space-y-2">
                    {sfStatus.connected ? (
                      <div className="flex items-center justify-between gap-2 rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs">
                        <span>Authorized as <strong>@{sfStatus.account_username || 'user'}</strong></span>
                        <Button size="sm" variant="ghost" className="h-7 px-2 text-destructive gap-1" onClick={handleDisconnectSketchfab}>
                          <Unlink className="w-3.5 h-3.5" />
                          Disconnect
                        </Button>
                      </div>
                    ) : (
                      <Button size="sm" className="w-full gap-1.5" onClick={handleConnectSketchfabOAuth} disabled={connectingSf}>
                        {connectingSf ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <KeyRound className="w-3.5 h-3.5" />}
                        Connect Sketchfab OAuth
                      </Button>
                    )}
                  </CardContent>
                </Card>

                {/* Version History & Rollback Card */}
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-sm flex items-center gap-2">
                      <History className="w-4 h-4 text-primary" />
                      Model Asset Versions &amp; Rollback
                    </CardTitle>
                    <CardDescription className="text-xs">
                      Replaced models remain archived for non-destructive rollback without resetting student progress.
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="space-y-2.5">
                    <div className="flex items-center justify-between gap-2 rounded-lg border border-border p-2.5 text-xs bg-muted/20">
                      <div>
                        <p className="font-semibold">Built-in Procedural Blueprint</p>
                        <p className="text-[11px] text-muted-foreground">
                          Variant-matched parametric geometry + animation
                        </p>
                      </div>
                      <Button
                        size="sm"
                        variant={!activeLesson.active_model_asset_id ? 'secondary' : 'outline'}
                        className="h-7 text-xs"
                        disabled={!activeLesson.active_model_asset_id || rollingBackAssetId === 'procedural'}
                        onClick={() => handleRollbackAsset('procedural')}
                      >
                        {!activeLesson.active_model_asset_id ? 'Active' : rollingBackAssetId === 'procedural' ? 'Restoring...' : 'Use Built-in'}
                      </Button>
                    </div>

                    {sortedModelVersions.map((v) => {
                      const isActive = v.asset_kind === 'procedural_snapshot'
                        ? (Boolean(v.is_active) && !activeLesson.active_model_asset_id)
                        : (Number(activeLesson.active_model_asset_id) === v.id && Boolean(v.is_active));
                      return (
                        <div key={v.id} className="flex items-center justify-between gap-2 rounded-lg border border-border p-2.5 text-xs">
                          <div className="min-w-0">
                            <div className="flex items-center gap-1.5">
                              <Badge variant={isActive ? 'default' : 'outline'} className="text-[10px]">
                                v{v.asset_version}
                              </Badge>
                              <span className="font-semibold truncate">{v.original_name}</span>
                            </div>
                            <p className="text-[11px] text-muted-foreground truncate mt-0.5">
                              {v.source_provider} {v.attribution?.license_label ? `• ${v.attribution.license_label}` : ''}
                            </p>
                          </div>
                          <Button
                            size="sm"
                            variant={isActive ? 'secondary' : 'outline'}
                            className="h-7 text-xs shrink-0"
                            disabled={isActive || rollingBackAssetId === v.id}
                            onClick={() => handleRollbackAsset(v.id)}
                          >
                            {isActive ? 'Active' : rollingBackAssetId === v.id ? 'Restoring...' : 'Rollback'}
                          </Button>
                        </div>
                      );
                    })}
                  </CardContent>
                </Card>
              </div>

              {/* Right Column: Sketchfab Candidate Search & Previews */}
              <div className="lg:col-span-8 space-y-5">
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-base flex items-center gap-2">
                      <Search className="w-4 h-4 text-primary" />
                      Sketchfab Verified 3D Candidate Resolver
                    </CardTitle>
                    <CardDescription className="text-xs">
                      Searches free, downloadable, adaptation-compatible licenses only (ND / NoDerivs &amp; Editorial excluded). Compare visually against your photo before importing.
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="space-y-4">
                    <form onSubmit={handleSearchSketchfab} className="flex flex-col sm:flex-row gap-2">
                      <Input
                        value={sfSearchQuery}
                        onChange={(e) => setSfSearchQuery(e.target.value)}
                        placeholder="Search Sketchfab (e.g. IR sensor module Arduino FC-51)..."
                        className="flex-1"
                      />
                      <Button type="submit" disabled={searchingSf} className="gap-1.5">
                        {searchingSf ? <Loader2 className="w-4 h-4 animate-spin" /> : <Search className="w-4 h-4" />}
                        Search Sketchfab
                      </Button>
                    </form>

                    {sfCandidates.length === 0 ? (
                      <div className="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground space-y-2">
                        <p>No filtered license-compatible Sketchfab candidates cached yet for this query.</p>
                        <p>Try refining keywords above or use our verified procedural model / manual .glb/.gltf upload below.</p>
                      </div>
                    ) : (
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {sfCandidates.map((cand) => {
                          const showingEmbed = previewEmbedUid === cand.uid;
                          const isImportingThis = importingUid === cand.uid;
                          const alreadyActive = (activeLesson.assets || []).some(
                            (a) => a.source_uid === cand.uid && Number(activeLesson.active_model_asset_id) === a.id
                          );
                          return (
                            <Card key={cand.uid} className="overflow-hidden border-border flex flex-col justify-between">
                              <div>
                                <div className="bg-muted/30 border-b border-border">
                                  {showingEmbed && cand.embed_url ? (
                                    <iframe
                                      title={cand.title}
                                      src={cand.embed_url}
                                      allow="autoplay; fullscreen; xr-spatial-tracking"
                                      className="w-full aspect-video"
                                    />
                                  ) : cand.thumbnail_url ? (
                                    <img
                                      src={cand.thumbnail_url}
                                      alt={cand.title}
                                      className="w-full aspect-video object-cover"
                                    />
                                  ) : (
                                    <div className="w-full aspect-video flex items-center justify-center text-xs text-muted-foreground">
                                      No preview image
                                    </div>
                                  )}
                                </div>
                                <div className="p-3 space-y-2">
                                  <div className="flex items-start justify-between gap-2">
                                    <h4 className="font-semibold text-sm leading-snug line-clamp-2">{cand.title}</h4>
                                    <Badge variant="outline" className="text-[10px] shrink-0">
                                      {Math.round(Number(cand.match_score || 0) <= 1 ? Number(cand.match_score || 0) * 100 : Number(cand.match_score || 0))}% match
                                    </Badge>
                                  </div>
                                  <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                                    <span>
                                      by{' '}
                                      <a href={cand.author_url} target="_blank" rel="noreferrer" className="text-primary underline">
                                        {cand.author_name}
                                      </a>
                                    </span>
                                    <span>•</span>
                                    <Badge variant="secondary" className="text-[10px]">
                                      {cand.license_label}
                                    </Badge>
                                  </div>
                                  {cand.match_reasons?.length > 0 && (
                                    <p className="text-[11px] text-muted-foreground line-clamp-2">
                                      {cand.match_reasons.join(' • ')}
                                    </p>
                                  )}
                                  {cand.conflict_warning && (
                                    <p className="text-[11px] text-amber-600 dark:text-amber-400">
                                      {cand.conflict_warning}
                                    </p>
                                  )}
                                </div>
                              </div>

                              <div className="p-3 pt-0 flex flex-wrap gap-2">
                                {cand.embed_url && (
                                  <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-8 text-xs gap-1"
                                    onClick={() => setPreviewEmbedUid(showingEmbed ? null : cand.uid)}
                                  >
                                    <Eye className="w-3.5 h-3.5" />
                                    {showingEmbed ? 'Show Thumbnail' : 'Preview 3D'}
                                  </Button>
                                )}
                                {cand.viewer_url && (
                                  <Button asChild size="sm" variant="ghost" className="h-8 text-xs gap-1 px-2">
                                    <a href={cand.viewer_url} target="_blank" rel="noreferrer">
                                      <ExternalLink className="w-3.5 h-3.5" />
                                    </a>
                                  </Button>
                                )}
                                <Button
                                  type="button"
                                  size="sm"
                                  className="h-8 text-xs flex-1 gap-1"
                                  disabled={alreadyActive || Boolean(importingUid)}
                                  onClick={() => handleImportSketchfab(cand.uid)}
                                >
                                  {isImportingThis ? (
                                    <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                  ) : (
                                    <CheckCircle2 className="w-3.5 h-3.5" />
                                  )}
                                  {alreadyActive ? 'Active Asset' : isImportingThis ? 'Importing glTF...' : 'Import via Sketchfab API'}
                                </Button>
                              </div>
                            </Card>
                          );
                        })}
                      </div>
                    )}
                  </CardContent>
                </Card>

                {/* Manual .GLB / .GLTF Fallback */}
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-sm flex items-center gap-2">
                      <FileUp className="w-4 h-4 text-primary" />
                      Replace / Upload Versioned 3D Model (.glb, .gltf, .zip)
                    </CardTitle>
                    <CardDescription className="text-xs">
                      Upload a self-contained .glb/.gltf or validated .zip glTF archive as a versioned asset while retaining all simulation controls and rollback history.
                    </CardDescription>
                  </CardHeader>
                  <CardContent>
                    <label className="flex items-center justify-center gap-2 border border-dashed border-border rounded-lg p-4 cursor-pointer hover:bg-muted/30 transition-colors text-xs font-medium">
                      {uploadingGlb ? <Loader2 className="w-4 h-4 animate-spin" /> : <Upload className="w-4 h-4 text-primary" />}
                      <span>{uploadingGlb ? 'Validating & uploading model...' : 'Select .glb, .gltf, or .zip archive (max 16 MB)'}</span>
                      <input
                        type="file"
                        accept=".glb,.gltf,.zip"
                        className="hidden"
                        onChange={handleUploadCustomGlb}
                        disabled={uploadingGlb}
                      />
                    </label>
                  </CardContent>
                </Card>
              </div>
            </div>
          </TabsContent>

          {/* 2. Edit Draft & Hotspots Tab */}
          <TabsContent value="edit" className="mt-4 space-y-5">
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
              <Card className="lg:col-span-7">
                <CardHeader>
                  <CardTitle className="text-base">Lesson Explanation &amp; Content</CardTitle>
                  <CardDescription>
                    Edit generated descriptions, educational principle, and disclaimers before publishing.
                  </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className="space-y-1.5">
                      <Label>Lesson Title *</Label>
                      <Input
                        value={editForm.title}
                        onChange={(e) => setEditForm({ ...editForm, title: e.target.value })}
                      />
                    </div>
                    <div className="space-y-1.5">
                      <Label>Subject</Label>
                      <Input
                        value={editForm.subject}
                        onChange={(e) => setEditForm({ ...editForm, subject: e.target.value })}
                      />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                      <Input
                        placeholder="Manufacturer"
                        value={editForm.manufacturer}
                        onChange={(e) => setEditForm({ ...editForm, manufacturer: e.target.value })}
                      />
                      <Input
                        placeholder="Model #"
                        value={editForm.model_number}
                        onChange={(e) => setEditForm({ ...editForm, model_number: e.target.value })}
                      />
                      <Input
                        placeholder="Board / Ver."
                        value={editForm.board_version}
                        onChange={(e) => setEditForm({ ...editForm, board_version: e.target.value })}
                      />
                    </div>
                  </div>
                  {(activeLesson.reconstruction_mode === 'uploaded_existing_model' ||
                    activeLesson.reconstruction_mode === 'sketchfab_imported_gltf' ||
                    activeLesson.active_model_asset_id) && (
                    <div className="space-y-1.5">
                      <Label>Model Forward Axis Alignment (Simulation Ray / Animation Direction)</Label>
                      <Select
                        value={editForm.forward_axis || 'auto'}
                        onValueChange={(val) => setEditForm({ ...editForm, forward_axis: val })}
                      >
                        <SelectTrigger className="sm:w-64">
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="auto">Auto (Original Orientation)</SelectItem>
                          <SelectItem value="+x">+X (Default Front)</SelectItem>
                          <SelectItem value="+z">+Z (Rotate +90° to Face Sensor Track)</SelectItem>
                          <SelectItem value="-z">-Z (Rotate -90° to Face Sensor Track)</SelectItem>
                          <SelectItem value="-x">-X (Flip 180°)</SelectItem>
                        </SelectContent>
                      </Select>
                    </div>
                  )}
                  <div className="space-y-1.5">
                    <Label>Overview Explanation</Label>
                    <Textarea
                      rows={3}
                      value={editForm.summary_explanation}
                      onChange={(e) => setEditForm({ ...editForm, summary_explanation: e.target.value })}
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label>Working Principle</Label>
                    <Textarea
                      rows={3}
                      value={editForm.working_principle}
                      onChange={(e) => setEditForm({ ...editForm, working_principle: e.target.value })}
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label>Example Application</Label>
                    <Textarea
                      rows={2}
                      value={editForm.example_application}
                      onChange={(e) => setEditForm({ ...editForm, example_application: e.target.value })}
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label>Learning Objectives (one per line)</Label>
                    <Textarea
                      rows={3}
                      value={editForm.objectivesText}
                      onChange={(e) => setEditForm({ ...editForm, objectivesText: e.target.value })}
                    />
                  </div>
                  <div className="space-y-1.5">
                    <Label>Approximation / Single-View Note</Label>
                    <Input
                      value={editForm.approximation_note}
                      onChange={(e) => setEditForm({ ...editForm, approximation_note: e.target.value })}
                    />
                  </div>
                </CardContent>
              </Card>

              <div className="lg:col-span-5 space-y-5">
                {/* Hotspots & Part Labels */}
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-base flex items-center gap-2">
                      <Layers className="w-4 h-4 text-primary" />
                      Interactive 3D Part Labels
                    </CardTitle>
                  </CardHeader>
                  <CardContent className="space-y-3 max-h-[380px] overflow-y-auto pr-1">
                    {editForm.hotspots.map((hs, idx) => (
                      <div key={hs.id || idx} className="rounded-lg border border-border p-3 space-y-2 bg-muted/20">
                        <div className="flex items-center justify-between">
                          <Badge variant="outline">Hotspot {idx + 1}</Badge>
                          <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            className="h-7 w-7 text-destructive"
                            onClick={() =>
                              setEditForm({
                                ...editForm,
                                hotspots: editForm.hotspots.filter((_, i) => i !== idx),
                              })
                            }
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </Button>
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                          <Input
                            placeholder="Label"
                            value={hs.label}
                            onChange={(e) => {
                              const next = [...editForm.hotspots];
                              next[idx] = { ...next[idx], label: e.target.value };
                              setEditForm({ ...editForm, hotspots: next });
                            }}
                          />
                          <Input
                            placeholder="Role"
                            value={hs.role}
                            onChange={(e) => {
                              const next = [...editForm.hotspots];
                              next[idx] = { ...next[idx], role: e.target.value };
                              setEditForm({ ...editForm, hotspots: next });
                            }}
                          />
                        </div>
                        <Textarea
                          rows={2}
                          placeholder="Educational purpose..."
                          value={hs.purpose}
                          onChange={(e) => {
                            const next = [...editForm.hotspots];
                            next[idx] = { ...next[idx], purpose: e.target.value };
                            setEditForm({ ...editForm, hotspots: next });
                          }}
                        />
                      </div>
                    ))}
                  </CardContent>
                </Card>

                {/* Manual 3D Mesh (.glb/.gltf) Fallback */}
                <Card>
                  <CardHeader className="pb-3">
                    <CardTitle className="text-base flex items-center gap-2">
                      <FileUp className="w-4 h-4 text-primary" />
                      Custom 3D Model Upload (Optional Fallback)
                    </CardTitle>
                    <CardDescription className="text-xs">
                      When an external Image-to-3D cloud mesh API is not configured, you may attach a verified .glb or .gltf model file alongside the interactive simulation.
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="space-y-3">
                    <label className="flex items-center justify-center gap-2 border border-dashed border-border rounded-lg p-4 cursor-pointer hover:bg-muted/30 transition-colors text-xs font-medium">
                      {uploadingGlb ? <Loader2 className="w-4 h-4 animate-spin" /> : <Upload className="w-4 h-4 text-primary" />}
                      <span>{uploadingGlb ? 'Uploading model...' : 'Select .glb or .gltf file (max 15 MB)'}</span>
                      <input
                        type="file"
                        accept=".glb,.gltf"
                        className="hidden"
                        onChange={handleUploadCustomGlb}
                        disabled={uploadingGlb}
                      />
                    </label>
                    {activeLesson.generation_log?.length > 0 && (
                      <div className="space-y-1 text-[11px] text-muted-foreground rounded-lg bg-muted/30 p-3">
                        <p className="font-semibold text-foreground mb-1">Generation Pipeline Log</p>
                        {activeLesson.generation_log.map((g, gi) => (
                          <div key={gi}>
                            <span className="font-medium text-foreground">• {g.step}:</span> {g.detail}
                          </div>
                        ))}
                      </div>
                    )}
                  </CardContent>
                </Card>
              </div>
            </div>
          </TabsContent>

          {/* 3. Assignment & Publishing Tab */}
          <TabsContent value="assign" className="mt-4">
            <Card className="max-w-2xl">
              <CardHeader>
                <CardTitle className="text-lg">Assign &amp; Publish 3D Learning Lesson</CardTitle>
                <CardDescription>
                  Drafts stay completely private to you until published. Only authorized classes or selected students can view published lessons.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-5">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => setAssignMode('semester')}
                    className={`p-4 rounded-xl border text-left transition-all ${
                      assignMode === 'semester'
                        ? 'border-primary bg-primary/10 ring-1 ring-primary'
                        : 'border-border hover:bg-muted/30'
                    }`}
                  >
                    <p className="font-semibold text-sm">Assign by Class / Semester</p>
                    <p className="text-xs text-muted-foreground mt-1">
                      Grant access to every enrolled student in the chosen semester.
                    </p>
                  </button>
                  <button
                    type="button"
                    onClick={() => setAssignMode('students')}
                    className={`p-4 rounded-xl border text-left transition-all ${
                      assignMode === 'students'
                        ? 'border-primary bg-primary/10 ring-1 ring-primary'
                        : 'border-border hover:bg-muted/30'
                    }`}
                  >
                    <p className="font-semibold text-sm">Assign Specific Students</p>
                    <p className="text-xs text-muted-foreground mt-1">
                      Select individual authorized students only.
                    </p>
                  </button>
                </div>

                {assignMode === 'semester' ? (
                  <div className="space-y-2">
                    <Label>Target Semester / Class</Label>
                    <Select value={assignSemester} onValueChange={setAssignSemester}>
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="0">All Semesters</SelectItem>
                        {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                          <SelectItem key={s} value={String(s)}>
                            Semester {s}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                ) : (
                  <div className="space-y-3">
                    <Input
                      placeholder="Filter students by name, email, or semester..."
                      value={studentSearch}
                      onChange={(e) => setStudentSearch(e.target.value)}
                    />
                    <div className="max-h-60 overflow-y-auto border border-border rounded-lg divide-y divide-border">
                      {filteredStudents.map((s) => {
                        const checked = selectedStudentIds.includes(Number(s.id));
                        return (
                          <label
                            key={s.id}
                            className="flex items-center justify-between px-3 py-2.5 text-sm cursor-pointer hover:bg-muted/30"
                          >
                            <div className="flex items-center gap-3">
                              <Checkbox
                                checked={checked}
                                onCheckedChange={(isChecked) => {
                                  const sid = Number(s.id);
                                  setSelectedStudentIds((prev) =>
                                    isChecked ? [...new Set([...prev, sid])] : prev.filter((x) => x !== sid)
                                  );
                                }}
                              />
                              <div>
                                <p className="font-medium leading-none">{s.name}</p>
                                <p className="text-xs text-muted-foreground mt-1">{s.email}</p>
                              </div>
                            </div>
                            <Badge variant="outline">Sem {s.semester}</Badge>
                          </label>
                        );
                      })}
                    </div>
                  </div>
                )}

                <div className="flex justify-end gap-3 pt-2">
                  <Button variant="outline" onClick={handleSaveDraft} disabled={savingDraft}>
                    Save Draft
                  </Button>
                  <Button onClick={handlePublish} disabled={publishing} className="gap-2">
                    {publishing ? <Loader2 className="w-4 h-4 animate-spin" /> : <Send className="w-4 h-4" />}
                    {activeLesson.status === 'published' ? 'Save & Update Assignment' : 'Publish & Assign Lesson'}
                  </Button>
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    );
  }

  // ---- Main Teacher 3D Learning Dashboard ----
  return (
    <div className="space-y-6 animate-fade-in">
      <PageHeader
        title="3D Learning Lab"
        description="Build interactive 3D lessons from photographs, verified Sketchfab models, or your own uploaded GLB/glTF geometry."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" onClick={() => setSfConnectOpen(true)} className="gap-2">
              <KeyRound className="w-4 h-4" />
              {sfStatus.connected ? `Sketchfab: @${sfStatus.account_username || 'Connected'}` : 'Connect Sketchfab'}
            </Button>
            <Button variant="outline" onClick={() => setSfCreateOpen(true)} className="gap-2">
              <Search className="w-4 h-4" />
              Sketchfab → Import
            </Button>
            <Button variant="outline" onClick={() => setModelCreateOpen(true)} className="gap-2">
              <FileUp className="w-4 h-4" />
              Existing Model → Upload
            </Button>
            <Button onClick={() => setUploadOpen(true)} className="gap-2">
              <Sparkles className="w-4 h-4" />
              Photo → Generate
            </Button>
          </div>
        }
      />

      {/* Three Equal First-Class Creation Pathways */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Card className="border-border hover:border-primary/50 transition-colors">
          <CardContent className="p-4 flex flex-col justify-between h-full gap-3">
            <div className="space-y-1">
              <div className="flex items-center gap-2 text-sm font-semibold">
                <Sparkles className="w-4 h-4 text-primary" />
                Photo → Generate
              </div>
              <p className="text-xs text-muted-foreground">
                Upload reference photo(s) + object name to identify variants, resolve candidates, and synthesize 3D scenes &amp; simulations.
              </p>
            </div>
            <Button size="sm" onClick={() => setUploadOpen(true)} className="w-full gap-1.5">
              <Plus className="w-3.5 h-3.5" />
              Generate from Photo
            </Button>
          </CardContent>
        </Card>

        <Card className="border-border hover:border-primary/50 transition-colors">
          <CardContent className="p-4 flex flex-col justify-between h-full gap-3">
            <div className="space-y-1">
              <div className="flex items-center gap-2 text-sm font-semibold">
                <Search className="w-4 h-4 text-primary" />
                Sketchfab → Import
              </div>
              <p className="text-xs text-muted-foreground">
                Search downloadable, adaptable Sketchfab CC models, preview live in 3D, import via OAuth API, and generate lessons with attribution.
              </p>
            </div>
            <Button size="sm" variant="outline" onClick={() => setSfCreateOpen(true)} className="w-full gap-1.5">
              <Search className="w-3.5 h-3.5" />
              Import from Sketchfab
            </Button>
          </CardContent>
        </Card>

        <Card className="border-border hover:border-primary/50 transition-colors">
          <CardContent className="p-4 flex flex-col justify-between h-full gap-3">
            <div className="space-y-1">
              <div className="flex items-center gap-2 text-sm font-semibold">
                <FileUp className="w-4 h-4 text-primary" />
                Existing Model → Upload
              </div>
              <p className="text-xs text-muted-foreground">
                Upload your own .glb, .gltf, or validated .zip archive, preview in 3D right away, and bind educational demonstrations directly.
              </p>
            </div>
            <Button size="sm" variant="outline" onClick={() => setModelCreateOpen(true)} className="w-full gap-1.5">
              <Upload className="w-3.5 h-3.5" />
              Upload Existing 3D Model
            </Button>
          </CardContent>
        </Card>
      </div>

      {/* Provider Disclosure Bar */}
      {capabilities && (
        <Alert className="border-border bg-muted/25">
          <Cpu className="h-4 w-4 text-primary" />
          <AlertTitle className="text-xs font-semibold">Asset-First 3D Resolution &amp; Generation Capabilities</AlertTitle>
          <AlertDescription className="text-xs text-muted-foreground flex flex-wrap gap-x-4 gap-y-1">
            <span>
              <strong>Dual Identification:</strong> Teacher Object Name + Local Photo Visual Signature + Conflict Detection
            </span>
            <span>
              <strong>3D Asset Resolver:</strong>{' '}
              {sfStatus.connected
                ? `Sketchfab Official OAuth Connected (@${sfStatus.account_username || 'user'}) + Verified Procedural Blueprints + Custom .glb/.gltf`
                : 'Sketchfab Public Candidate Search (Authorize OAuth to import) + Verified Procedural Blueprints + Custom .glb/.gltf'}
            </span>
          </AlertDescription>
        </Alert>
      )}

      {/* Metrics */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard title="3D Lessons" value={stats.total} icon={Box} variant="primary" />
        <StatCard title="Drafts for Review" value={stats.drafts} icon={Edit2} variant="warning" />
        <StatCard title="Published & Assigned" value={stats.published} icon={Send} variant="success" />
        <StatCard title="Student Interactions" value={stats.engaged} icon={Users} variant="accent" />
      </div>

      {/* Lessons List */}
      {loading || loadingLesson ? (
        <div className="flex flex-col items-center justify-center py-12 gap-3">
          <Loader2 className="w-8 h-8 animate-spin text-primary" />
          <p className="text-sm text-muted-foreground">Loading 3D Learning workspace...</p>
        </div>
      ) : lessons.length === 0 ? (
        <EmptyState
          icon={Box}
          title="No 3D Learning lessons yet"
          description="Upload a photo of any educational device, sensor, circuit, motor, or scientific model to generate an interactive 3D lesson draft."
          action={{ label: 'Upload Photo → Generate 3D', onClick: () => setUploadOpen(true) }}
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
          {lessons.map((lesson) => {
            const isPub = lesson.status === 'published';
            const isConflict = lesson.recognition_status === 'conflict_confirmation_required';
            const needsConf = lesson.recognition_status === 'needs_confirmation';
            const needsAudit = lesson.audit_status === 'needs_review';
            let attr = null;
            try {
              attr = lesson.attribution_json ? JSON.parse(lesson.attribution_json) : null;
            } catch {
              attr = null;
            }
            return (
              <Card key={lesson.id} className="flex flex-col justify-between border-border hover:shadow-md transition-shadow">
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div className="flex flex-wrap items-center gap-1.5">
                      <Badge variant={isPub ? 'default' : 'secondary'}>
                        {isPub ? 'Published' : 'Draft'}
                      </Badge>
                      {isConflict && (
                        <Badge variant="destructive">Conflict</Badge>
                      )}
                      {needsConf && (
                        <Badge variant="outline" className="border-amber-500/40 text-amber-700 dark:text-amber-400">
                          Confirm ID
                        </Badge>
                      )}
                      {needsAudit && (
                        <Badge variant="outline" className="border-amber-500/40 text-amber-700 dark:text-amber-400">
                          Audit Review
                        </Badge>
                      )}
                      <Badge variant="outline" className="text-xs">
                        {lesson.assignment_mode === 'students'
                          ? 'Selected Students'
                          : Number(lesson.semester) === 0
                            ? 'All Semesters'
                            : `Sem ${lesson.semester}`}
                      </Badge>
                    </div>
                    <Badge variant="outline" className="text-xs">
                      v{lesson.active_asset_version || 1} • {Math.round((lesson.recognition_confidence || 0) * 100)}%
                    </Badge>
                  </div>

                  <CardTitle className="text-lg">{lesson.title}</CardTitle>
                  <CardDescription>
                    {lesson.subject} • {lesson.object_name} {lesson.variant_key ? `(${lesson.variant_key})` : ''}
                  </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                  <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                    <span className="px-2 py-1 rounded bg-muted/40 border border-border">
                      {lesson.photo_count || 1} photo view(s)
                    </span>
                    <span className="px-2 py-1 rounded bg-muted/40 border border-border">
                      {lesson.reconstruction_mode}
                    </span>
                    {attr?.license_label && (
                      <span className="px-2 py-1 rounded bg-muted/40 border border-border truncate max-w-[200px]">
                        {attr.author_name ? `${attr.author_name} • ` : ''}{attr.license_label}
                      </span>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-border/60">
                    <Button
                      size="sm"
                      className="flex-1 gap-1.5"
                      onClick={() => openLessonStudio(lesson.id, 'preview')}
                    >
                      <Eye className="w-3.5 h-3.5" />
                      Preview &amp; Edit
                    </Button>
                    {isPub && (
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => openProgressReport(lesson)}
                        title="View Student Progress"
                      >
                        <BarChart3 className="w-3.5 h-3.5" />
                      </Button>
                    )}
                    <Button
                      size="sm"
                      variant="ghost"
                      className="text-destructive hover:text-destructive hover:bg-destructive/10"
                      onClick={() => setDeletingLesson(lesson)}
                      title="Delete"
                    >
                      <Trash2 className="w-4 h-4" />
                    </Button>
                  </div>
                </CardContent>
              </Card>
            );
          })}
        </div>
      )}

      {/* Upload Photo -> Auto-Generate Modal */}
      <Dialog open={uploadOpen} onOpenChange={(o) => !generating && setUploadOpen(o)}>
        <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Sparkles className="w-5 h-5 text-primary" />
              Photo → Interactive 3D Lesson Generator
            </DialogTitle>
            <DialogDescription>
              Upload 1–5 JPG, PNG, or WebP views of any educational device, circuit, sensor, or scientific structure. Generated output opens as a private draft for your review.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleGenerate} className="space-y-4">
            {genError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Generation Error</AlertTitle>
                <AlertDescription className="text-xs">{genError}</AlertDescription>
              </Alert>
            )}

            <div className="space-y-1.5">
              <Label htmlFor="l3d-obj-name">Exact Object / Component Name *</Label>
              <Input
                id="l3d-obj-name"
                value={uploadObjectName}
                onChange={(e) => setUploadObjectName(e.target.value)}
                placeholder="e.g. IR Obstacle Avoidance Sensor, Arduino Uno R3 SMD, HC-SR04 Ultrasonic"
                disabled={generating}
                required
              />
              <p className="text-[11px] text-muted-foreground">
                Both name and photo are verified together to prevent substituting unrelated sensors or board variants.
              </p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div className="space-y-1">
                <Label htmlFor="l3d-mfg" className="text-xs">Manufacturer (opt.)</Label>
                <Input
                  id="l3d-mfg"
                  value={uploadManufacturer}
                  onChange={(e) => setUploadManufacturer(e.target.value)}
                  placeholder="e.g. Arduino, MH, Elegoo"
                  disabled={generating}
                />
              </div>
              <div className="space-y-1">
                <Label htmlFor="l3d-model-num" className="text-xs">Model / IC # (opt.)</Label>
                <Input
                  id="l3d-model-num"
                  value={uploadModelNumber}
                  onChange={(e) => setUploadModelNumber(e.target.value)}
                  placeholder="e.g. FC-51, LM393, CH340"
                  disabled={generating}
                />
              </div>
              <div className="space-y-1">
                <Label htmlFor="l3d-board-ver" className="text-xs">Version / Rev (opt.)</Label>
                <Input
                  id="l3d-board-ver"
                  value={uploadBoardVersion}
                  onChange={(e) => setUploadBoardVersion(e.target.value)}
                  placeholder="e.g. R3 SMD, v1.2"
                  disabled={generating}
                />
              </div>
            </div>

            <div className="space-y-2">
              <Label>Upload Reference Photo(s) * (JPG, PNG, WebP)</Label>
              <label className="flex flex-col items-center justify-center border-2 border-dashed border-border rounded-xl p-6 cursor-pointer hover:bg-muted/30 transition-colors text-center">
                <Upload className="w-8 h-8 text-primary mb-2" />
                <p className="text-sm font-medium">
                  Click to choose photo(s) of the educational object
                </p>
                <p className="text-xs text-muted-foreground mt-1">
                  Up to 5 angles/views (max 8 MB each)
                </p>
                <input
                  type="file"
                  accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                  multiple
                  className="hidden"
                  onChange={handleFilePick}
                  disabled={generating}
                />
              </label>

              {filePreviews.length > 0 && (
                <div className="grid grid-cols-3 gap-2 pt-1">
                  {filePreviews.map((p, idx) => (
                    <div key={idx} className="rounded-lg border border-border overflow-hidden bg-muted/20">
                      <img src={p.url} alt={p.name} className="w-full h-20 object-cover" />
                      <p className="text-[10px] px-1.5 py-1 truncate text-muted-foreground">{p.name}</p>
                    </div>
                  ))}
                </div>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>Default Target Semester</Label>
                <Select value={uploadSemester} onValueChange={setUploadSemester} disabled={generating}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="0">All Semesters</SelectItem>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                      <SelectItem key={s} value={String(s)}>
                        Semester {s}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="l3d-hint">Optional Context / Subject Hint</Label>
                <Input
                  id="l3d-hint"
                  value={uploadHint}
                  onChange={(e) => setUploadHint(e.target.value)}
                  placeholder="Optional (e.g. 'Pelton Turbine' or blank)"
                  disabled={generating}
                />
              </div>
            </div>

            {generating && (
              <div className="rounded-lg border border-border bg-muted/30 p-3 space-y-2">
                <div className="flex items-center justify-between text-xs font-medium">
                  <span>{GENERATION_STEPS[genStepIdx]}</span>
                  <span>{Math.round(((genStepIdx + 1) / GENERATION_STEPS.length) * 100)}%</span>
                </div>
                <Progress value={((genStepIdx + 1) / GENERATION_STEPS.length) * 100} className="h-2" />
              </div>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setUploadOpen(false)} disabled={generating}>
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={generating || selectedFiles.length === 0 || uploadObjectName.trim().length < 2}
                className="gap-2"
              >
                {generating ? <Loader2 className="w-4 h-4 animate-spin" /> : <Sparkles className="w-4 h-4" />}
                {generating ? 'Verifying & Generating 3D...' : 'Generate 3D Lesson'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* First-Class Workflow 2: Existing Model -> Upload (.glb / .gltf / validated .zip archive) */}
      <Dialog
        open={modelCreateOpen}
        onOpenChange={(o) => {
          if (!creatingFromModel) {
            setModelCreateOpen(o);
            if (!o) {
              setModelUploadError('');
            }
          }
        }}
      >
        <DialogContent className="max-w-2xl max-h-[92vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <FileUp className="w-5 h-5 text-primary" />
              Existing Model → Upload &amp; Bind Demonstration
            </DialogTitle>
            <DialogDescription className="text-xs">
              Upload your own .glb, self-contained .gltf, or validated .zip (glTF + .bin + textures). Geometry is preserved directly without substitution and paired with generated explanations, hotspots, and working animations.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleCreateFromExistingModel} className="space-y-4">
            {modelUploadError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Validation Error</AlertTitle>
                <AlertDescription className="text-xs">{modelUploadError}</AlertDescription>
              </Alert>
            )}

            <div className="space-y-2">
              <Label>3D Model File * (.glb, .gltf, or glTF .zip archive, max 16 MB)</Label>
              <label className="flex flex-col items-center justify-center border-2 border-dashed border-border rounded-xl p-5 cursor-pointer hover:bg-muted/30 transition-colors text-center">
                {modelInspecting ? (
                  <Loader2 className="w-7 h-7 animate-spin text-primary mb-2" />
                ) : (
                  <Upload className="w-7 h-7 text-primary mb-2" />
                )}
                <p className="text-sm font-medium">
                  {modelInspecting
                    ? 'Validating geometry, textures & archive security...'
                    : modelFile
                      ? `${modelFile.name} (${(modelFile.size / (1024 * 1024) >= 0.1 ? (modelFile.size / (1024 * 1024)).toFixed(2) + ' MB' : Math.round(modelFile.size / 1024) + ' KB')})`
                      : 'Click to choose .glb, .gltf, or .zip model package'}
                </p>
                <p className="text-[11px] text-muted-foreground mt-1">
                  Rejects unsafe external URLs, path traversal, symlinks, missing buffers/textures, and empty meshes.
                </p>
                <input
                  type="file"
                  accept=".glb,.gltf,.zip"
                  className="hidden"
                  onChange={handleModelFileSelect}
                  disabled={creatingFromModel || modelInspecting}
                />
              </label>

              {modelPreviewState?.gltf && (
                <LocalModelPreview
                  gltfScene={modelPreviewState.gltf.scene}
                  forwardAxis={modelForwardAxis}
                  inspection={modelPreviewState.inspection}
                />
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="l3d-model-objname">Object / Component Name *</Label>
                <Input
                  id="l3d-model-objname"
                  value={modelObjName}
                  onChange={(e) => setModelObjName(e.target.value)}
                  placeholder="e.g. IR Obstacle Sensor, DC Motor, Pelton Turbine"
                  disabled={creatingFromModel}
                  required
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="l3d-model-variant">Variant / Version (optional)</Label>
                <Input
                  id="l3d-model-variant"
                  value={modelVariant}
                  onChange={(e) => setModelVariant(e.target.value)}
                  placeholder="e.g. FC-51, R3 SMD, Cutaway"
                  disabled={creatingFromModel}
                />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div className="space-y-1">
                <Label className="text-xs">Manufacturer (opt.)</Label>
                <Input
                  value={modelManufacturer}
                  onChange={(e) => setModelManufacturer(e.target.value)}
                  placeholder="e.g. Arduino, Bosch"
                  disabled={creatingFromModel}
                />
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Model / IC # (opt.)</Label>
                <Input
                  value={modelNumberField}
                  onChange={(e) => setModelNumberField(e.target.value)}
                  placeholder="e.g. HC-SR04, LM393"
                  disabled={creatingFromModel}
                />
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Forward Axis Alignment</Label>
                <Select value={modelForwardAxis} onValueChange={setModelForwardAxis} disabled={creatingFromModel}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="auto">Auto (Keep Original)</SelectItem>
                    <SelectItem value="+x">+X</SelectItem>
                    <SelectItem value="+z">+Z (Rotate +90°)</SelectItem>
                    <SelectItem value="-z">-Z (Rotate -90°)</SelectItem>
                    <SelectItem value="-x">-X (Flip 180°)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div className="space-y-1">
                <Label className="text-xs">Domain / Simulation Family</Label>
                <Select value={modelCategory} onValueChange={setModelCategory} disabled={creatingFromModel}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="auto">Auto-detect from Object Name</SelectItem>
                    {CATEGORIES.map((c) => (
                      <SelectItem key={c.value} value={c.value}>
                        {c.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Default Target Semester</Label>
                <Select value={modelSemester} onValueChange={setModelSemester} disabled={creatingFromModel}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="0">All Semesters</SelectItem>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                      <SelectItem key={s} value={String(s)}>
                        Semester {s}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Teaching Focus / Context (opt.)</Label>
                <Input
                  value={modelHint}
                  onChange={(e) => setModelHint(e.target.value)}
                  placeholder="Optional topic focus..."
                  disabled={creatingFromModel}
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <Label className="text-xs">Optional Reference Photo(s) (JPG, PNG, WebP — private to lesson)</Label>
              <label className="flex items-center justify-center gap-2 border border-dashed border-border rounded-lg p-3 cursor-pointer hover:bg-muted/30 text-xs">
                <Upload className="w-4 h-4 text-primary" />
                <span>
                  {modelRefPhotos.length > 0
                    ? `${modelRefPhotos.length} reference photo(s) attached`
                    : 'Optionally attach reference photo(s) alongside your 3D model'}
                </span>
                <input
                  type="file"
                  accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                  multiple
                  className="hidden"
                  onChange={handleModelRefPhotoPick}
                  disabled={creatingFromModel}
                />
              </label>
              {modelRefPreviews.length > 0 && (
                <div className="grid grid-cols-3 gap-2 pt-1">
                  {modelRefPreviews.map((p, idx) => (
                    <div key={idx} className="rounded border border-border overflow-hidden bg-muted/20">
                      <img src={p.url} alt={p.name} className="w-full h-16 object-cover" />
                    </div>
                  ))}
                </div>
              )}
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModelCreateOpen(false)} disabled={creatingFromModel}>
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={creatingFromModel || modelInspecting || !modelFile || !modelPreviewState?.inspection || modelObjName.trim().length < 2}
                className="gap-2"
              >
                {creatingFromModel ? <Loader2 className="w-4 h-4 animate-spin" /> : <CheckCircle2 className="w-4 h-4" />}
                {creatingFromModel ? 'Binding Demonstration & Saving Draft...' : 'Save Model & Generate Demonstration'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* First-Class Workflow 3: Sketchfab -> Import into New Draft Lesson */}
      <Dialog
        open={sfCreateOpen}
        onOpenChange={(o) => {
          if (!creatingFromSf) {
            setSfCreateOpen(o);
            if (!o) setSfCreateError('');
          }
        }}
      >
        <DialogContent className="max-w-3xl max-h-[92vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Search className="w-5 h-5 text-primary" />
              Sketchfab → Import Verified 3D Lesson
            </DialogTitle>
            <DialogDescription className="text-xs">
              Search free downloadable Sketchfab assets (CC Attribution / CC0 / ShareAlike), preview in 3D, authorize via Sketchfab OAuth API, and generate educational lessons directly.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleCreateFromSketchfab} className="space-y-4">
            {sfCreateError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Sketchfab Import Notice</AlertTitle>
                <AlertDescription className="text-xs">{sfCreateError}</AlertDescription>
              </Alert>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>Object / Component Name *</Label>
                <Input
                  value={sfCreateObjName}
                  onChange={(e) => setSfCreateObjName(e.target.value)}
                  placeholder="e.g. IR Obstacle Sensor FC-51, Arduino Uno SMD"
                  disabled={creatingFromSf}
                  required
                />
              </div>
              <div className="space-y-1.5">
                <Label>Variant / Details (optional)</Label>
                <Input
                  value={sfCreateVariant}
                  onChange={(e) => setSfCreateVariant(e.target.value)}
                  placeholder="e.g. R3 SMD, MH-B"
                  disabled={creatingFromSf}
                />
              </div>
            </div>

            <div className="flex flex-col sm:flex-row gap-2">
              <Input
                value={sfCreateQuery}
                onChange={(e) => setSfCreateQuery(e.target.value)}
                placeholder="Search Sketchfab keywords (or leave blank to search by Object Name)..."
                className="flex-1"
                disabled={creatingFromSf}
              />
              <Button type="button" onClick={handlePublicSketchfabSearch} disabled={sfCreateSearching || creatingFromSf} className="gap-1.5">
                {sfCreateSearching ? <Loader2 className="w-4 h-4 animate-spin" /> : <Search className="w-4 h-4" />}
                Search Sketchfab
              </Button>
            </div>

            {sfCreateCandidates.length > 0 && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-72 overflow-y-auto pr-1">
                {sfCreateCandidates.map((cand) => {
                  const selected = sfCreateSelectedUid === cand.uid;
                  const showingEmbed = sfCreatePreviewUid === cand.uid;
                  return (
                    <Card
                      key={cand.uid}
                      className={`overflow-hidden cursor-pointer transition-all ${
                        selected ? 'border-primary ring-2 ring-primary/30' : 'border-border'
                      }`}
                      onClick={() => setSfCreateSelectedUid(cand.uid)}
                    >
                      <div className="bg-muted/30 border-b border-border">
                        {showingEmbed && cand.embed_url ? (
                          <iframe
                            title={cand.title}
                            src={cand.embed_url}
                            allow="autoplay; fullscreen; xr-spatial-tracking"
                            className="w-full aspect-video"
                          />
                        ) : cand.thumbnail_url ? (
                          <img src={cand.thumbnail_url} alt={cand.title} className="w-full aspect-video object-cover" />
                        ) : null}
                      </div>
                      <div className="p-2.5 space-y-1.5 text-xs">
                        <div className="flex items-start justify-between gap-2">
                          <span className="font-semibold line-clamp-1">{cand.title}</span>
                          <Badge variant="outline" className="text-[10px] shrink-0">
                            {Math.round(Number(cand.match_score || 0) <= 1 ? Number(cand.match_score || 0) * 100 : Number(cand.match_score || 0))}%
                          </Badge>
                        </div>
                        <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                          <span className="truncate">by {cand.author_name}</span>
                          <Badge variant="secondary" className="text-[10px]">{cand.license_label}</Badge>
                        </div>
                        <div className="flex items-center justify-between gap-2 pt-1">
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="h-7 text-[11px] px-2"
                            onClick={(ev) => {
                              ev.stopPropagation();
                              setSfCreatePreviewUid(showingEmbed ? '' : cand.uid);
                            }}
                          >
                            {showingEmbed ? 'Thumbnail' : 'Preview 3D'}
                          </Button>
                          <Button
                            type="button"
                            size="sm"
                            variant={selected ? 'default' : 'outline'}
                            className="h-7 text-[11px] px-2.5"
                            onClick={(ev) => {
                              ev.stopPropagation();
                              setSfCreateSelectedUid(cand.uid);
                            }}
                          >
                            {selected ? 'Selected' : 'Select'}
                          </Button>
                        </div>
                      </div>
                    </Card>
                  );
                })}
              </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div className="space-y-1">
                <Label className="text-xs">Forward Axis</Label>
                <Select value={sfCreateAxis} onValueChange={setSfCreateAxis} disabled={creatingFromSf}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="auto">Auto</SelectItem>
                    <SelectItem value="+x">+X</SelectItem>
                    <SelectItem value="+z">+Z (+90°)</SelectItem>
                    <SelectItem value="-z">-Z (-90°)</SelectItem>
                    <SelectItem value="-x">-X (180°)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Domain / Simulation</Label>
                <Select value={sfCreateCategory} onValueChange={setSfCreateCategory} disabled={creatingFromSf}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="auto">Auto-detect from Name</SelectItem>
                    {CATEGORIES.map((c) => (
                      <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Target Semester</Label>
                <Select value={sfCreateSemester} onValueChange={setSfCreateSemester} disabled={creatingFromSf}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="0">All Semesters</SelectItem>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                      <SelectItem key={s} value={String(s)}>Semester {s}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>

            {!sfStatus.connected && (
              <Alert className="border-amber-500/40 bg-amber-500/5">
                <KeyRound className="h-4 w-4 text-amber-600" />
                <AlertTitle className="text-xs font-semibold">Sketchfab Authorization Required to Download</AlertTitle>
                <AlertDescription className="text-xs flex flex-wrap items-center justify-between gap-2">
                  <span>Searching &amp; 3D previews are open. Connect your Sketchfab account to download archives.</span>
                  <Button type="button" size="sm" variant="outline" className="h-7 text-xs" onClick={() => setSfConnectOpen(true)}>
                    Connect Sketchfab
                  </Button>
                </AlertDescription>
              </Alert>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setSfCreateOpen(false)} disabled={creatingFromSf}>
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={creatingFromSf || !sfCreateSelectedUid || sfCreateObjName.trim().length < 2}
                className="gap-2"
              >
                {creatingFromSf ? <Loader2 className="w-4 h-4 animate-spin" /> : <CheckCircle2 className="w-4 h-4" />}
                {creatingFromSf ? 'Importing & Building Lesson...' : 'Import Selected Asset & Create Lesson'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Sketchfab Official OAuth / Bearer Token Connection Dialog */}
      <Dialog open={sfConnectOpen} onOpenChange={setSfConnectOpen}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <KeyRound className="w-5 h-5 text-primary" />
              Authorize Sketchfab Download API
            </DialogTitle>
            <DialogDescription className="text-xs">
              ClassFlow uses Sketchfab&apos;s official v3 Download API strictly with teacher authorization. Public searches work without credentials; downloads require your Sketchfab OAuth or API token.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSaveSketchfabManualToken} className="space-y-4">
            {sfStatus.connected && (
              <Alert>
                <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                <AlertTitle className="text-xs">Connected as @{sfStatus.account_username || 'user'}</AlertTitle>
                <AlertDescription className="text-xs">
                  You can import verified glTF/GLB assets directly inside Lesson Studio &rarr; Assets &amp; Sketchfab.
                </AlertDescription>
              </Alert>
            )}

            {sfStatus.oauth_app_configured && (
              <div className="space-y-2">
                <Button type="button" className="w-full gap-2" onClick={handleConnectSketchfabOAuth} disabled={connectingSf}>
                  <ExternalLink className="w-4 h-4" />
                  Sign in with Sketchfab OAuth
                </Button>
                <p className="text-[11px] text-muted-foreground text-center">Or authorize with a Sketchfab Bearer / API token:</p>
              </div>
            )}

            <div className="space-y-1.5">
              <Label htmlFor="sf-token">Sketchfab OAuth / Personal API Token</Label>
              <Input
                id="sf-token"
                type="password"
                value={sfManualToken}
                onChange={(e) => setSfManualToken(e.target.value)}
                placeholder="Paste token from sketchfab.com/settings/password..."
              />
              <p className="text-[11px] text-muted-foreground">
                Stored privately on your teacher profile for Download API calls only. Never shared with students or other modules.
              </p>
            </div>

            <DialogFooter>
              {sfStatus.connected && (
                <Button type="button" variant="outline" className="text-destructive" onClick={handleDisconnectSketchfab}>
                  Disconnect
                </Button>
              )}
              <Button type="button" variant="outline" onClick={() => setSfConnectOpen(false)}>
                Close
              </Button>
              <Button type="submit" disabled={connectingSf || !sfManualToken.trim()}>
                {connectingSf ? 'Verifying...' : 'Verify & Save Token'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Student Progress Modal */}
      <Dialog open={Boolean(progressLesson)} onOpenChange={(o) => !o && setProgressLesson(null)}>
        <DialogContent className="max-w-2xl max-h-[85vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{progressLesson?.title} — Student Engagement</DialogTitle>
            <DialogDescription>
              Module-isolated 3D exploration and working-principle simulation progress for authorized assigned students.
            </DialogDescription>
          </DialogHeader>
          {loadingProgress ? (
            <div className="flex justify-center py-8">
              <Loader2 className="w-6 h-6 animate-spin text-primary" />
            </div>
          ) : progressRows.length === 0 ? (
            <p className="text-sm text-muted-foreground py-6 text-center">
              No assigned students found for this lesson yet.
            </p>
          ) : (
            <div className="divide-y divide-border border rounded-lg">
              {progressRows.map((row) => {
                let hotspotsCount = 0;
                try {
                  hotspotsCount = JSON.parse(row.hotspots_viewed_json || '[]').length;
                } catch {
                  hotspotsCount = 0;
                }
                return (
                  <div key={row.student_id} className="p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div>
                      <p className="font-semibold text-sm">{row.name}</p>
                      <p className="text-muted-foreground">
                        {row.enrollment_no} • Sem {row.semester}
                      </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      <Badge variant="outline">Hotspots: {hotspotsCount}</Badge>
                      <Badge variant="outline">Sim Plays: {row.simulation_plays}</Badge>
                      <Badge
                        variant={row.status === 'completed' ? 'default' : 'secondary'}
                      >
                        {row.status}
                      </Badge>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Lesson Dialog */}
      <AlertDialog open={Boolean(deletingLesson)} onOpenChange={(o) => !o && setDeletingLesson(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete 3D Learning Lesson?</AlertDialogTitle>
            <AlertDialogDescription>
              This permanently removes &ldquo;{deletingLesson?.title}&rdquo;, its uploaded private photo assets, assignments, and student progress.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={handleDeleteLesson} className="bg-destructive text-destructive-foreground hover:bg-destructive/90">
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}
