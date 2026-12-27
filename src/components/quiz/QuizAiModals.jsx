import { useEffect, useMemo, useRef, useState } from 'react';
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
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Progress } from '@/components/ui/progress';
import { Switch } from '@/components/ui/switch';
import { toast } from '@/hooks/use-toast';
import { quizAPI } from '@/services/api';
import {
  AlertTriangle,
  BookOpen,
  CheckCircle2,
  Download,
  Edit,
  FileText,
  Loader2,
  Lock,
  Plus,
  RefreshCw,
  Send,
  Sparkles,
  Trash2,
  Upload,
} from 'lucide-react';

const QUESTION_TYPE_OPTIONS = [
  { id: 'multiple_choice', label: 'Multiple Choice (MCQ)' },
  { id: 'true_false', label: 'True / False' },
  { id: 'fill_in_blank', label: 'Fill in the Blanks' },
  { id: 'assertion_reasoning', label: 'Assertion & Reasoning' },
  { id: 'competency_based', label: 'Competency / Scenario' },
  { id: 'short_answer', label: 'Short Answer' },
];

const DIFFICULTY_OPTIONS = ['Easy', 'Moderate', 'Easy to Moderate', 'Hard', 'Mixed'];

const TYPE_LABEL_MAP = Object.fromEntries(QUESTION_TYPE_OPTIONS.map((t) => [t.id, t.label]));

const makeIdempotencyKey = () =>
  `qai_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 10)}`;

const INITIAL_CREATE_FORM = {
  title: '',
  semester: '1',
  grade_class: '',
  subject: '',
  topic: '',
  language: 'English',
  question_count: '10',
  difficulty: 'Moderate',
  duration: '20',
  maxMarks: '10',
  negativeMarking: '0',
  custom_instructions: '',
  scheduledDate: '',
  scheduledTime: '',
  randomizeQuestions: true,
  randomizeOptions: true,
  requireGuidelines: true,
};

const EMPTY_MANUAL_Q = {
  question: '',
  question_type: 'multiple_choice',
  options: ['', '', '', ''],
  correctAnswer: '0',
  acceptedText: '',
  markingCriteria: '',
  sourceReference: 'Teacher Added',
  marks: '1',
  topic: 'General',
  difficulty: 'Moderate',
  explanation: '',
};

export function CreateQuizAiDialog({ open, onOpenChange, onDraftCreated }) {
  const [form, setForm] = useState(INITIAL_CREATE_FORM);
  const [selectedTypes, setSelectedTypes] = useState(['multiple_choice', 'true_false', 'fill_in_blank']);
  const [pdfFile, setPdfFile] = useState(null);
  const [errorMsg, setErrorMsg] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [uploadPct, setUploadPct] = useState(0);
  const [statusStage, setStatusStage] = useState('');
  const fileInputRef = useRef(null);
  const idempotencyKeyRef = useRef(makeIdempotencyKey());

  const resetIdempotency = () => {
    idempotencyKeyRef.current = makeIdempotencyKey();
  };

  useEffect(() => {
    if (!open) {
      setErrorMsg('');
      setUploadPct(0);
      setStatusStage('');
    }
  }, [open]);

  const updateField = (key, value) => {
    setForm((prev) => {
      const next = { ...prev, [key]: value };
      if (key === 'question_count') {
        const cnt = Math.max(1, Math.min(30, parseInt(value, 10) || 1));
        if (!prev._marksTouched) {
          next.maxMarks = String(cnt);
        }
      }
      if (key === 'maxMarks') {
        next._marksTouched = true;
      }
      return next;
    });
    setErrorMsg('');
    resetIdempotency();
  };

  const toggleType = (typeId) => {
    setSelectedTypes((prev) => {
      const exists = prev.includes(typeId);
      const next = exists ? prev.filter((t) => t !== typeId) : [...prev, typeId];
      return next.length > 0 ? next : prev;
    });
    setErrorMsg('');
    resetIdempotency();
  };

  const handleFilePick = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
    if (!isPdf) {
      setErrorMsg('Please select a valid PDF (.pdf) file.');
      return;
    }
    if (file.size <= 0 || file.size > 10 * 1024 * 1024) {
      setErrorMsg('PDF file must be non-empty and under 10 MB.');
      return;
    }
    setPdfFile(file);
    setErrorMsg('');
    resetIdempotency();
    if (!form.title.trim()) {
      const cleanName = file.name.replace(/\.pdf$/i, '').replace(/[_-]+/g, ' ').trim();
      setForm((prev) => ({ ...prev, title: cleanName }));
    }
  };

  const handleGenerate = async () => {
    if (!pdfFile) {
      setErrorMsg('Please upload a PDF document containing study material, chapters, or a question bank.');
      return;
    }
    if (!form.title.trim()) {
      setErrorMsg('Please enter a quiz title.');
      return;
    }
    const qCount = parseInt(form.question_count, 10);
    if (isNaN(qCount) || qCount < 1 || qCount > 30) {
      setErrorMsg('Number of questions must be between 1 and 30.');
      return;
    }
    const durationVal = parseInt(form.duration, 10);
    if (isNaN(durationVal) || durationVal < 5) {
      setErrorMsg('Duration must be at least 5 minutes.');
      return;
    }
    if (selectedTypes.length === 0) {
      setErrorMsg('Select at least one question type.');
      return;
    }

    setSubmitting(true);
    setErrorMsg('');
    setUploadPct(10);
    setStatusStage('Uploading PDF privately...');

    try {
      const fd = new FormData();
      fd.append('pdf', pdfFile);
      fd.append('title', form.title.trim());
      fd.append('semester', form.semester);
      fd.append('grade_class', form.grade_class.trim());
      fd.append('subject', (form.subject.trim() || form.topic.trim() || 'General'));
      fd.append('topic', (form.topic.trim() || 'General'));
      fd.append('language', form.language.trim() || 'English');
      fd.append('question_count', String(qCount));
      fd.append('difficulty', form.difficulty);
      fd.append('duration', String(durationVal));
      fd.append('maxMarks', String(Math.max(qCount, parseInt(form.maxMarks, 10) || qCount)));
      fd.append('negativeMarking', String(Math.max(0, parseFloat(form.negativeMarking) || 0)));
      fd.append('custom_instructions', form.custom_instructions.trim());
      fd.append('question_types', JSON.stringify(selectedTypes));
      fd.append('randomizeQuestions', form.randomizeQuestions ? '1' : '0');
      fd.append('randomizeOptions', form.randomizeOptions ? '1' : '0');
      fd.append('requireGuidelines', form.requireGuidelines ? '1' : '0');
      fd.append('idempotency_key', idempotencyKeyRef.current);
      if (form.scheduledDate && form.scheduledTime) {
        fd.append('scheduledAt', `${form.scheduledDate} ${form.scheduledTime}:00`);
      }

      const res = await quizAPI.generateWithAi(fd, (evt) => {
        if (evt.total) {
          const pct = Math.min(85, Math.round((evt.loaded / evt.total) * 70) + 15);
          setUploadPct(pct);
          if (pct >= 80) {
            setStatusStage('Extracting PDF content & generating grounded quiz questions...');
          }
        }
      });

      const data = res.data;
      if (!data?.success || !data?.data?.quiz) {
        throw new Error(data?.message || 'Failed to generate AI quiz draft.');
      }

      setUploadPct(100);
      setStatusStage('Draft created and schema-validated!');
      toast({
        title: 'AI Draft Quiz Created',
        description: `${data.data.questions?.length || 0} questions generated for review before publishing.`,
      });

      const payload = data.data;
      setForm(INITIAL_CREATE_FORM);
      setPdfFile(null);
      resetIdempotency();
      onOpenChange(false);
      onDraftCreated?.(payload);
    } catch (err) {
      const serverMsg =
        err?.response?.data?.message ||
        err?.message ||
        'Could not generate quiz from this PDF. Please review the file and try again.';
      setErrorMsg(serverMsg);
      setStatusStage('');
      setUploadPct(0);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(v) => !submitting && onOpenChange(v)}>
      <DialogContent className="w-[95vw] sm:max-w-2xl max-h-[90vh] flex flex-col p-0 overflow-hidden gap-0">
        <DialogHeader className="px-6 pt-6 pb-4 border-b shrink-0">
          <DialogTitle className="flex items-center gap-2 text-lg">
            <Sparkles className="h-5 w-5 text-primary" />
            Create Quiz with AI
          </DialogTitle>
          <DialogDescription>
            Upload a course PDF (chapter, notes, or question bank) to generate grounded quiz questions. Saved as a private draft for your review before publishing.
          </DialogDescription>
        </DialogHeader>

        <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-5">
          {errorMsg && (
            <Alert variant="destructive">
              <AlertTriangle className="h-4 w-4" />
              <AlertTitle>Generation Error</AlertTitle>
              <AlertDescription className="flex flex-col gap-2">
                <span>{errorMsg}</span>
                {pdfFile && !submitting && (
                  <div>
                    <Button type="button" size="sm" variant="outline" onClick={handleGenerate}>
                      <RefreshCw className="h-3.5 w-3.5 mr-1.5" />
                      Retry Generation
                    </Button>
                  </div>
                )}
              </AlertDescription>
            </Alert>
          )}

          {/* PDF Upload */}
          <div className="space-y-2">
            <Label className="font-medium">
              Study Material PDF (.pdf, max 10 MB) *
            </Label>
            <input
              ref={fileInputRef}
              type="file"
              accept="application/pdf,.pdf"
              className="hidden"
              onChange={handleFilePick}
              disabled={submitting}
            />
            <div
              onClick={() => !submitting && fileInputRef.current?.click()}
              className="border-2 border-dashed rounded-lg p-4 cursor-pointer hover:border-primary/60 hover:bg-muted/30 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            >
              <div className="flex items-center gap-3 min-w-0">
                <div className="h-10 w-10 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                  {pdfFile ? <FileText className="h-5 w-5" /> : <Upload className="h-5 w-5" />}
                </div>
                <div className="min-w-0">
                  <p className="text-sm font-medium truncate">
                    {pdfFile ? pdfFile.name : 'Click to choose a PDF file'}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {pdfFile
                      ? `${(pdfFile.size / 1024).toFixed(1)} KB • Private to Quiz module`
                      : 'Course notes, textbook chapter, or question bank'}
                  </p>
                </div>
              </div>
              <Button type="button" size="sm" variant="secondary" disabled={submitting} className="shrink-0">
                {pdfFile ? 'Change PDF' : 'Browse PDF'}
              </Button>
            </div>
          </div>

          {/* Core Quiz Info */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div className="space-y-1.5 sm:col-span-2">
              <Label htmlFor="ai-quiz-title">Quiz Title *</Label>
              <Input
                id="ai-quiz-title"
                placeholder="e.g., Chapter 6 – Creating an App"
                value={form.title}
                onChange={(e) => updateField('title', e.target.value)}
                disabled={submitting}
              />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-sem">Target Semester / Cohort *</Label>
              <select
                id="ai-quiz-sem"
                className="w-full h-10 rounded-md border border-input bg-background px-3 py-2 text-sm"
                value={form.semester}
                onChange={(e) => updateField('semester', e.target.value)}
                disabled={submitting}
              >
                <option value="0">All Semesters</option>
                {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                  <option key={s} value={String(s)}>Semester {s}</option>
                ))}
              </select>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-grade">Grade / Class (Optional)</Label>
              <Input
                id="ai-quiz-grade"
                placeholder="e.g., Grade 10 / B.Tech Year 2"
                value={form.grade_class}
                onChange={(e) => updateField('grade_class', e.target.value)}
                disabled={submitting}
              />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-subject">Subject</Label>
              <Input
                id="ai-quiz-subject"
                placeholder="e.g., Computer Science"
                value={form.subject}
                onChange={(e) => updateField('subject', e.target.value)}
                disabled={submitting}
              />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-topic">Topic / Chapter Focus</Label>
              <Input
                id="ai-quiz-topic"
                placeholder="e.g., UI Design & Event Blocks"
                value={form.topic}
                onChange={(e) => updateField('topic', e.target.value)}
                disabled={submitting}
              />
            </div>
          </div>

          {/* Generation Controls */}
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-count">Questions</Label>
              <Input
                id="ai-quiz-count"
                type="number"
                min={1}
                max={30}
                value={form.question_count}
                onChange={(e) => updateField('question_count', e.target.value)}
                disabled={submitting}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-diff">Difficulty</Label>
              <select
                id="ai-quiz-diff"
                className="w-full h-10 rounded-md border border-input bg-background px-2.5 py-2 text-sm"
                value={form.difficulty}
                onChange={(e) => updateField('difficulty', e.target.value)}
                disabled={submitting}
              >
                {DIFFICULTY_OPTIONS.map((d) => (
                  <option key={d} value={d}>{d}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-lang">Language</Label>
              <Input
                id="ai-quiz-lang"
                placeholder="English"
                value={form.language}
                onChange={(e) => updateField('language', e.target.value)}
                disabled={submitting}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-dur">Duration (min)</Label>
              <Input
                id="ai-quiz-dur"
                type="number"
                min={5}
                max={300}
                value={form.duration}
                onChange={(e) => updateField('duration', e.target.value)}
                disabled={submitting}
              />
            </div>
          </div>

          {/* Question Types */}
          <div className="space-y-2">
            <Label>Supported Question Types *</Label>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
              {QUESTION_TYPE_OPTIONS.map((qt) => {
                const checked = selectedTypes.includes(qt.id);
                return (
                  <label
                    key={qt.id}
                    className={`flex items-center gap-2.5 rounded-md border px-3 py-2 text-sm cursor-pointer transition-colors ${
                      checked ? 'border-primary/60 bg-primary/5' : 'border-border'
                    }`}
                  >
                    <Checkbox
                      checked={checked}
                      onCheckedChange={() => toggleType(qt.id)}
                      disabled={submitting}
                    />
                    <span>{qt.label}</span>
                  </label>
                );
              })}
            </div>
          </div>

          {/* Marks, Negative Marking & Exam Controls */}
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-marks">Total Marks</Label>
              <Input
                id="ai-quiz-marks"
                type="number"
                min={1}
                value={form.maxMarks}
                onChange={(e) => updateField('maxMarks', e.target.value)}
                disabled={submitting}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-neg">Negative Mark</Label>
              <Input
                id="ai-quiz-neg"
                type="number"
                min={0}
                step="0.25"
                value={form.negativeMarking}
                onChange={(e) => updateField('negativeMarking', e.target.value)}
                disabled={submitting}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-date">Schedule Date</Label>
              <Input
                id="ai-quiz-date"
                type="date"
                value={form.scheduledDate}
                onChange={(e) => updateField('scheduledDate', e.target.value)}
                disabled={submitting}
              />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="ai-quiz-time">Schedule Time</Label>
              <Input
                id="ai-quiz-time"
                type="time"
                value={form.scheduledTime}
                onChange={(e) => updateField('scheduledTime', e.target.value)}
                disabled={submitting}
              />
            </div>
          </div>

          {/* Toggles */}
          <div className="flex flex-wrap gap-5 pt-1 text-sm">
            <label className="flex items-center gap-2 cursor-pointer">
              <Switch
                checked={form.requireGuidelines}
                onCheckedChange={(v) => updateField('requireGuidelines', v)}
                disabled={submitting}
              />
              <span>Require Pre-Exam Guidelines</span>
            </label>
            <label className="flex items-center gap-2 cursor-pointer">
              <Switch
                checked={form.randomizeQuestions}
                onCheckedChange={(v) => updateField('randomizeQuestions', v)}
                disabled={submitting}
              />
              <span>Randomize Questions</span>
            </label>
            <label className="flex items-center gap-2 cursor-pointer">
              <Switch
                checked={form.randomizeOptions}
                onCheckedChange={(v) => updateField('randomizeOptions', v)}
                disabled={submitting}
              />
              <span>Randomize Options</span>
            </label>
          </div>

          {/* Custom Instructions */}
          <div className="space-y-1.5">
            <Label htmlFor="ai-quiz-instr">Custom Instructions (Optional)</Label>
            <Textarea
              id="ai-quiz-instr"
              rows={2}
              placeholder="e.g., Focus on practical examples and definitions; keep questions unambiguous."
              value={form.custom_instructions}
              onChange={(e) => updateField('custom_instructions', e.target.value)}
              disabled={submitting}
            />
          </div>

          {/* Upload & Generation Progress */}
          {submitting && (
            <div className="rounded-lg border bg-muted/40 p-3 space-y-2">
              <div className="flex items-center justify-between text-xs font-medium">
                <span className="flex items-center gap-1.5">
                  <Loader2 className="h-3.5 w-3.5 animate-spin text-primary" />
                  {statusStage || 'Generating quiz draft...'}
                </span>
                <span>{uploadPct}%</span>
              </div>
              <Progress value={uploadPct} className="h-2" />
            </div>
          )}
        </div>

        <DialogFooter className="px-6 py-4 border-t bg-muted/20 shrink-0 gap-2">
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={submitting}>
            Cancel
          </Button>
          <Button type="button" onClick={handleGenerate} disabled={submitting}>
            {submitting ? (
              <>
                <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                Generating Quiz...
              </>
            ) : (
              <>
                <Sparkles className="h-4 w-4 mr-2" />
                Generate Quiz Draft
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

export function AiDraftReviewDialog({
  open,
  onOpenChange,
  quiz,
  initialQuestions = [],
  onQuizChanged,
}) {
  const [questions, setQuestions] = useState(initialQuestions);
  const [loadingQs, setLoadingQs] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [editDraft, setEditDraft] = useState(null);
  const [savingId, setSavingId] = useState(null);
  const [regenId, setRegenId] = useState(null);
  const [deletingId, setDeletingId] = useState(null);
  const [downloadingPdf, setDownloadingPdf] = useState(false);
  const [showAddForm, setShowAddForm] = useState(false);
  const [manualQ, setManualQ] = useState(EMPTY_MANUAL_Q);
  const [addingManual, setAddingManual] = useState(false);
  const [publishConfirmOpen, setPublishConfirmOpen] = useState(false);
  const [publishing, setPublishing] = useState(false);

  const meta = useMemo(() => {
    try {
      return quiz?.ai_source_metadata_json ? JSON.parse(quiz.ai_source_metadata_json) : {};
    } catch {
      return {};
    }
  }, [quiz]);

  const loadQuestions = async () => {
    if (!quiz?.id) return;
    setLoadingQs(true);
    try {
      const res = await quizAPI.getQuestions(quiz.id);
      if (res.data?.success) {
        setQuestions(res.data.data || []);
      }
    } catch (err) {
      toast({
        title: 'Error',
        description: err?.response?.data?.message || 'Failed to load draft questions',
        variant: 'destructive',
      });
    } finally {
      setLoadingQs(false);
    }
  };

  useEffect(() => {
    if (open && quiz?.id) {
      setEditingId(null);
      setEditDraft(null);
      setShowAddForm(false);
      if (initialQuestions && initialQuestions.length > 0) {
        setQuestions(initialQuestions);
      } else {
        loadQuestions();
      }
    }
  }, [open, quiz?.id]);

  const totalComputedMarks = useMemo(
    () => questions.reduce((sum, q) => sum + Math.max(1, parseInt(q.marks, 10) || 1), 0),
    [questions]
  );

  const startEdit = (q) => {
    const qType = q.question_type || 'multiple_choice';
    const rawOpts = Array.isArray(q.options) ? q.options : [];
    const paddedOpts =
      qType === 'true_false'
        ? ['True', 'False']
        : qType === 'fill_in_blank' || qType === 'short_answer'
          ? []
          : [rawOpts[0] || '', rawOpts[1] || '', rawOpts[2] || '', rawOpts[3] || ''];

    setEditingId(q.id);
    setEditDraft({
      question: q.question || '',
      question_type: qType,
      options: paddedOpts,
      correctAnswer: String(q.correctAnswer ?? '0'),
      acceptedText: Array.isArray(q.acceptedAnswers) ? q.acceptedAnswers.join(', ') : '',
      markingCriteria: q.markingCriteria || '',
      sourceReference: q.sourceReference || '',
      marks: String(q.marks || 1),
      topic: q.topic || 'General',
      difficulty: q.difficulty || 'Moderate',
      explanation: q.explanation || '',
    });
  };

  const handleSaveEdit = async () => {
    if (!editDraft || !editingId || !quiz?.id) return;
    if (!editDraft.question.trim()) {
      toast({ title: 'Validation', description: 'Question text cannot be empty.', variant: 'destructive' });
      return;
    }

    const isTextType = editDraft.question_type === 'fill_in_blank' || editDraft.question_type === 'short_answer';
    const finalOptions =
      editDraft.question_type === 'true_false'
        ? ['True', 'False']
        : isTextType
          ? []
          : editDraft.options.map((o) => o.trim()).filter(Boolean);

    if (!isTextType && finalOptions.length < 2) {
      toast({ title: 'Validation', description: 'Option-based questions need at least 2 options.', variant: 'destructive' });
      return;
    }

    const acceptedArr = isTextType
      ? Array.from(
          new Set([
            editDraft.correctAnswer.trim(),
            ...editDraft.acceptedText
              .split(',')
              .map((s) => s.trim())
              .filter(Boolean),
          ])
        ).filter(Boolean)
      : null;

    setSavingId(editingId);
    try {
      const payload = {
        question: editDraft.question.trim(),
        question_type: editDraft.question_type,
        options: finalOptions,
        correctAnswer: String(editDraft.correctAnswer).trim(),
        acceptedAnswers: acceptedArr,
        markingCriteria: editDraft.markingCriteria.trim(),
        sourceReference: editDraft.sourceReference.trim(),
        marks: Math.max(1, parseInt(editDraft.marks, 10) || 1),
        topic: editDraft.topic.trim() || 'General',
        difficulty: editDraft.difficulty,
        explanation: editDraft.explanation.trim(),
      };
      const res = await quizAPI.updateQuestion(quiz.id, editingId, payload);
      if (!res.data?.success) {
        throw new Error(res.data?.message || 'Failed to update question');
      }
      setQuestions((prev) =>
        prev.map((q) => (q.id === editingId ? { ...q, ...payload } : q))
      );
      setEditingId(null);
      setEditDraft(null);
      toast({ title: 'Question Updated', description: 'Your edits have been saved.' });
      onQuizChanged?.();
    } catch (err) {
      toast({
        title: 'Save Failed',
        description: err?.response?.data?.message || err.message,
        variant: 'destructive',
      });
    } finally {
      setSavingId(null);
    }
  };

  const handleRegenerateOne = async (qId) => {
    if (!quiz?.id) return;
    setRegenId(qId);
    try {
      const res = await quizAPI.regenerateAiQuestion(quiz.id, qId);
      const updated = res.data?.data?.question;
      if (!res.data?.success || !updated) {
        throw new Error(res.data?.message || 'Regeneration failed');
      }
      setQuestions((prev) => prev.map((q) => (q.id === qId ? updated : q)));
      if (editingId === qId) {
        setEditingId(null);
        setEditDraft(null);
      }
      toast({ title: 'Question Regenerated', description: 'Replaced with another question grounded in the PDF.' });
    } catch (err) {
      toast({
        title: 'Regeneration Error',
        description: err?.response?.data?.message || err.message,
        variant: 'destructive',
      });
    } finally {
      setRegenId(null);
    }
  };

  const handleDeleteOne = async (qId) => {
    if (!quiz?.id) return;
    setDeletingId(qId);
    try {
      const res = await quizAPI.deleteQuestion(quiz.id, qId);
      if (!res.data?.success) {
        throw new Error(res.data?.message || 'Delete failed');
      }
      setQuestions((prev) => prev.filter((q) => q.id !== qId));
      toast({ title: 'Question Removed' });
      onQuizChanged?.();
    } catch (err) {
      toast({
        title: 'Delete Failed',
        description: err?.response?.data?.message || err.message,
        variant: 'destructive',
      });
    } finally {
      setDeletingId(null);
    }
  };

  const handleAddManualQuestion = async () => {
    if (!quiz?.id) return;
    if (!manualQ.question.trim()) {
      toast({ title: 'Validation', description: 'Please enter the question text.', variant: 'destructive' });
      return;
    }

    const isText = manualQ.question_type === 'fill_in_blank' || manualQ.question_type === 'short_answer';
    const options =
      manualQ.question_type === 'true_false'
        ? ['True', 'False']
        : isText
          ? []
          : manualQ.options.map((o) => o.trim()).filter(Boolean);

    if (!isText && options.length < 2) {
      toast({ title: 'Validation', description: 'Please provide at least 2 options.', variant: 'destructive' });
      return;
    }
    if (isText && !String(manualQ.correctAnswer).trim()) {
      toast({ title: 'Validation', description: 'Please enter the expected answer.', variant: 'destructive' });
      return;
    }

    setAddingManual(true);
    try {
      const acceptedAnswers = isText
        ? Array.from(
            new Set([
              manualQ.correctAnswer.trim(),
              ...manualQ.acceptedText.split(',').map((s) => s.trim()).filter(Boolean),
            ])
          )
        : null;

      const payload = {
        question: manualQ.question.trim(),
        question_type: manualQ.question_type,
        options,
        correctAnswer: String(manualQ.correctAnswer).trim(),
        acceptedAnswers,
        markingCriteria: manualQ.markingCriteria.trim(),
        sourceReference: manualQ.sourceReference.trim() || 'Teacher Added',
        marks: Math.max(1, parseInt(manualQ.marks, 10) || 1),
        topic: manualQ.topic.trim() || 'General',
        difficulty: manualQ.difficulty,
        explanation: manualQ.explanation.trim(),
      };
      const res = await quizAPI.addQuestion(quiz.id, payload);
      if (!res.data?.success) {
        throw new Error(res.data?.message || 'Failed to add question');
      }
      await loadQuestions();
      setManualQ(EMPTY_MANUAL_Q);
      setShowAddForm(false);
      toast({ title: 'Question Added', description: 'Manual question added to quiz.' });
      onQuizChanged?.();
    } catch (err) {
      toast({
        title: 'Add Failed',
        description: err?.response?.data?.message || err.message,
        variant: 'destructive',
      });
    } finally {
      setAddingManual(false);
    }
  };

  const handleDownloadPdf = async () => {
    if (!quiz?.id) return;
    setDownloadingPdf(true);
    try {
      const res = await quizAPI.downloadAiPdf(quiz.id);
      const blob = new Blob([res.data], { type: 'application/pdf' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = meta?.file_name || `quiz-${quiz.id}-source.pdf`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    } catch (err) {
      toast({
        title: 'Download Failed',
        description: err?.response?.data?.message || 'Could not download private source PDF.',
        variant: 'destructive',
      });
    } finally {
      setDownloadingPdf(false);
    }
  };

  const handlePublishConfirm = async () => {
    if (!quiz?.id) return;
    setPublishing(true);
    try {
      const res = await quizAPI.publishDraft(quiz.id, { syncTotalMarks: true });
      if (!res.data?.success) {
        throw new Error(res.data?.message || 'Failed to publish quiz');
      }
      setPublishConfirmOpen(false);
      toast({
        title: 'Quiz Published!',
        description:
          Number(quiz.semester) === 0
            ? 'Published to All Semesters.'
            : `Published to Semester ${quiz.semester} students.`,
      });
      onQuizChanged?.();
      onOpenChange(false);
    } catch (err) {
      toast({
        title: 'Publish Failed',
        description: err?.response?.data?.message || err.message,
        variant: 'destructive',
      });
    } finally {
      setPublishing(false);
    }
  };

  const isDraft = (quiz?.status || 'published') === 'draft';

  return (
    <>
      <Dialog open={open} onOpenChange={onOpenChange}>
        <DialogContent className="w-[96vw] sm:max-w-4xl h-[90vh] max-h-[90vh] flex flex-col p-0 overflow-hidden gap-0">
          <DialogHeader className="px-6 pt-5 pb-4 border-b shrink-0">
            <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 pr-6">
              <div>
                <div className="flex flex-wrap items-center gap-2 mb-1">
                  <DialogTitle className="text-lg">{quiz?.title || 'Review AI Quiz Draft'}</DialogTitle>
                  <Badge variant={isDraft ? 'secondary' : 'default'}>
                    {isDraft ? 'Private Draft' : 'Published'}
                  </Badge>
                  <Badge variant="outline">
                    {Number(quiz?.semester) === 0 ? 'All Semesters' : `Semester ${quiz?.semester}`}
                  </Badge>
                  {quiz?.ai_generation_mode && (
                    <Badge variant="outline" className="text-xs">
                      <Sparkles className="h-3 w-3 mr-1" />
                      {quiz.ai_generation_mode === 'gemini'
                        ? 'Gemini AI'
                        : quiz.ai_generation_mode === 'openai'
                          ? 'OpenAI'
                          : 'PDF-Grounded Analyzer'}
                    </Badge>
                  )}
                </div>
                <DialogDescription className="text-xs sm:text-sm">
                  {quiz?.subject || 'General'} • {questions.length} Questions • {totalComputedMarks} Marks • {quiz?.duration_minutes || 20} mins
                  {meta?.file_name ? ` • Source: ${meta.file_name} (${meta.page_count || 1} pg)` : ''}
                  {meta?.ocr_used ? ' • OCR Applied' : ''}
                </DialogDescription>
              </div>
              <div className="flex flex-wrap items-center gap-2 shrink-0">
                {meta?.file_name && (
                  <Button type="button" size="sm" variant="outline" onClick={handleDownloadPdf} disabled={downloadingPdf}>
                    {downloadingPdf ? <Loader2 className="h-3.5 w-3.5 mr-1.5 animate-spin" /> : <Download className="h-3.5 w-3.5 mr-1.5" />}
                    Private PDF
                  </Button>
                )}
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => setShowAddForm((v) => !v)}
                >
                  <Plus className="h-3.5 w-3.5 mr-1" />
                  Add Question
                </Button>
              </div>
            </div>
          </DialogHeader>

          <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
            {isDraft && (
              <Alert className="bg-muted/50">
                <Lock className="h-4 w-4" />
                <AlertTitle>Review Required Before Publishing</AlertTitle>
                <AlertDescription className="text-xs sm:text-sm">
                  This quiz is a private draft. Students cannot view or attempt it, and uploaded PDFs & answer keys remain private. Review, edit, or regenerate questions below before publishing.
                </AlertDescription>
              </Alert>
            )}

            {(meta?.insufficient_material || meta?.sufficiency_note) && (
              <Alert className="border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200">
                <AlertTriangle className="h-4 w-4 text-amber-600" />
                <AlertTitle>PDF Material Sufficiency Notice</AlertTitle>
                <AlertDescription className="text-xs sm:text-sm">
                  {meta.sufficiency_note || 'The uploaded PDF contained limited distinct material; only grounded questions supported by the text were generated.'}
                </AlertDescription>
              </Alert>
            )}

            {/* Add Manual Question Panel */}
            {showAddForm && (
              <div className="rounded-lg border border-primary/40 bg-primary/5 p-4 space-y-3">
                <div className="flex items-center justify-between">
                  <h4 className="font-semibold text-sm flex items-center gap-1.5">
                    <Plus className="h-4 w-4 text-primary" />
                    Add Manual Question to Draft
                  </h4>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setShowAddForm(false)}>
                    Close
                  </Button>
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div>
                    <Label className="text-xs">Question Type</Label>
                    <select
                      className="w-full h-9 rounded-md border border-input bg-background px-2.5 text-sm mt-1"
                      value={manualQ.question_type}
                      onChange={(e) => {
                        const nt = e.target.value;
                        setManualQ((p) => ({
                          ...p,
                          question_type: nt,
                          options: nt === 'true_false' ? ['True', 'False'] : p.options,
                          correctAnswer: nt === 'fill_in_blank' || nt === 'short_answer' ? '' : '0',
                        }));
                      }}
                    >
                      {QUESTION_TYPE_OPTIONS.map((t) => (
                        <option key={t.id} value={t.id}>{t.label}</option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <Label className="text-xs">Difficulty</Label>
                    <select
                      className="w-full h-9 rounded-md border border-input bg-background px-2.5 text-sm mt-1"
                      value={manualQ.difficulty}
                      onChange={(e) => setManualQ((p) => ({ ...p, difficulty: e.target.value }))}
                    >
                      {['Easy', 'Moderate', 'Hard'].map((d) => (
                        <option key={d} value={d}>{d}</option>
                      ))}
                    </select>
                  </div>
                  <div className="grid grid-cols-2 gap-2">
                    <div>
                      <Label className="text-xs">Marks</Label>
                      <Input
                        type="number"
                        min={1}
                        className="h-9 mt-1"
                        value={manualQ.marks}
                        onChange={(e) => setManualQ((p) => ({ ...p, marks: e.target.value }))}
                      />
                    </div>
                    <div>
                      <Label className="text-xs">Topic</Label>
                      <Input
                        className="h-9 mt-1"
                        value={manualQ.topic}
                        onChange={(e) => setManualQ((p) => ({ ...p, topic: e.target.value }))}
                      />
                    </div>
                  </div>
                </div>
                <div>
                  <Label className="text-xs">Question Prompt *</Label>
                  <Textarea
                    rows={2}
                    className="mt-1"
                    value={manualQ.question}
                    onChange={(e) => setManualQ((p) => ({ ...p, question: e.target.value }))}
                  />
                </div>
                {(manualQ.question_type === 'fill_in_blank' || manualQ.question_type === 'short_answer') ? (
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <Label className="text-xs">Expected Answer *</Label>
                      <Input
                        className="mt-1"
                        value={manualQ.correctAnswer}
                        onChange={(e) => setManualQ((p) => ({ ...p, correctAnswer: e.target.value }))}
                      />
                    </div>
                    <div>
                      <Label className="text-xs">Marking Criteria / Accepted Variants (comma-separated)</Label>
                      <Input
                        className="mt-1"
                        value={manualQ.markingCriteria}
                        onChange={(e) => setManualQ((p) => ({ ...p, markingCriteria: e.target.value, acceptedText: e.target.value }))}
                      />
                    </div>
                  </div>
                ) : (
                  <div className="space-y-2">
                    <Label className="text-xs">Options & Correct Selection</Label>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      {(manualQ.question_type === 'true_false' ? ['True', 'False'] : manualQ.options).map((opt, idx) => (
                        <div key={idx} className="flex items-center gap-2">
                          <input
                            type="radio"
                            name="manual-correct"
                            checked={String(manualQ.correctAnswer) === String(idx)}
                            onChange={() => setManualQ((p) => ({ ...p, correctAnswer: String(idx) }))}
                          />
                          <Input
                            value={opt}
                            readOnly={manualQ.question_type === 'true_false'}
                            placeholder={`Option ${idx + 1}`}
                            onChange={(e) => {
                              const nextOpts = [...manualQ.options];
                              nextOpts[idx] = e.target.value;
                              setManualQ((p) => ({ ...p, options: nextOpts }));
                            }}
                          />
                        </div>
                      ))}
                    </div>
                  </div>
                )}
                <div>
                  <Label className="text-xs">Explanation (shown post-exam)</Label>
                  <Input
                    className="mt-1"
                    value={manualQ.explanation}
                    onChange={(e) => setManualQ((p) => ({ ...p, explanation: e.target.value }))}
                  />
                </div>
                <div className="flex justify-end gap-2">
                  <Button type="button" size="sm" onClick={handleAddManualQuestion} disabled={addingManual}>
                    {addingManual && <Loader2 className="h-3.5 w-3.5 mr-1.5 animate-spin" />}
                    Save Question
                  </Button>
                </div>
              </div>
            )}

            {/* Questions List */}
            {loadingQs ? (
              <div className="py-12 flex items-center justify-center text-muted-foreground gap-2">
                <Loader2 className="h-5 w-5 animate-spin" />
                Loading generated questions...
              </div>
            ) : questions.length === 0 ? (
              <div className="py-12 text-center border rounded-lg text-muted-foreground text-sm">
                No questions left in this draft. Click &quot;Add Question&quot; above to add one manually.
              </div>
            ) : (
              <div className="space-y-3">
                {questions.map((q, index) => {
                  const isEditing = editingId === q.id;
                  const qType = q.question_type || 'multiple_choice';
                  const opts = Array.isArray(q.options) ? q.options : [];
                  const isTextQ = qType === 'fill_in_blank' || qType === 'short_answer';

                  return (
                    <div key={q.id} className="rounded-lg border bg-card p-4 space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <Badge variant="outline" className="font-semibold">Q{index + 1}</Badge>
                          <Badge variant="secondary" className="text-xs">
                            {TYPE_LABEL_MAP[qType] || qType}
                          </Badge>
                          <Badge variant="outline" className="text-xs">{q.difficulty || 'Moderate'}</Badge>
                          <Badge variant="outline" className="text-xs">{q.topic || 'General'}</Badge>
                          <Badge variant="outline" className="text-xs">{q.marks || 1} mark{(q.marks || 1) > 1 ? 's' : ''}</Badge>
                          {q.sourceReference && (
                            <Badge variant="outline" className="text-xs text-primary border-primary/40">
                              <BookOpen className="h-3 w-3 mr-1" />
                              {q.sourceReference}
                            </Badge>
                          )}
                        </div>
                        <div className="flex items-center gap-1.5">
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => (isEditing ? setEditingId(null) : startEdit(q))}
                          >
                            <Edit className="h-3.5 w-3.5 mr-1" />
                            {isEditing ? 'Cancel' : 'Edit'}
                          </Button>
                          {meta?.file_name && (
                            <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              disabled={regenId === q.id}
                              onClick={() => handleRegenerateOne(q.id)}
                              title="Regenerate this question from the PDF"
                            >
                              {regenId === q.id ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                              ) : (
                                <RefreshCw className="h-3.5 w-3.5 mr-1" />
                              )}
                              {regenId === q.id ? 'Regenerating' : 'Regenerate'}
                            </Button>
                          )}
                          <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            className="text-destructive hover:text-destructive"
                            disabled={deletingId === q.id}
                            onClick={() => handleDeleteOne(q.id)}
                            title="Delete question"
                          >
                            {deletingId === q.id ? (
                              <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                              <Trash2 className="h-3.5 w-3.5" />
                            )}
                          </Button>
                        </div>
                      </div>

                      {isEditing && editDraft ? (
                        <div className="space-y-3 pt-2 border-t">
                          <div>
                            <Label className="text-xs">Question Wording</Label>
                            <Textarea
                              rows={2}
                              className="mt-1"
                              value={editDraft.question}
                              onChange={(e) => setEditDraft((p) => ({ ...p, question: e.target.value }))}
                            />
                          </div>
                          <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div>
                              <Label className="text-xs">Topic</Label>
                              <Input
                                className="h-8 mt-1"
                                value={editDraft.topic}
                                onChange={(e) => setEditDraft((p) => ({ ...p, topic: e.target.value }))}
                              />
                            </div>
                            <div>
                              <Label className="text-xs">Difficulty</Label>
                              <select
                                className="w-full h-8 rounded-md border border-input bg-background px-2 text-xs mt-1"
                                value={editDraft.difficulty}
                                onChange={(e) => setEditDraft((p) => ({ ...p, difficulty: e.target.value }))}
                              >
                                {['Easy', 'Moderate', 'Hard'].map((d) => (
                                  <option key={d} value={d}>{d}</option>
                                ))}
                              </select>
                            </div>
                            <div>
                              <Label className="text-xs">Marks</Label>
                              <Input
                                type="number"
                                min={1}
                                className="h-8 mt-1"
                                value={editDraft.marks}
                                onChange={(e) => setEditDraft((p) => ({ ...p, marks: e.target.value }))}
                              />
                            </div>
                            <div>
                              <Label className="text-xs">Source Ref</Label>
                              <Input
                                className="h-8 mt-1"
                                value={editDraft.sourceReference}
                                onChange={(e) => setEditDraft((p) => ({ ...p, sourceReference: e.target.value }))}
                              />
                            </div>
                          </div>

                          {(editDraft.question_type === 'fill_in_blank' || editDraft.question_type === 'short_answer') ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                              <div>
                                <Label className="text-xs">Correct Answer</Label>
                                <Input
                                  className="h-9 mt-1"
                                  value={editDraft.correctAnswer}
                                  onChange={(e) => setEditDraft((p) => ({ ...p, correctAnswer: e.target.value }))}
                                />
                              </div>
                              <div>
                                <Label className="text-xs">Accepted Answers (comma-separated)</Label>
                                <Input
                                  className="h-9 mt-1"
                                  value={editDraft.acceptedText}
                                  onChange={(e) => setEditDraft((p) => ({ ...p, acceptedText: e.target.value }))}
                                />
                              </div>
                              <div className="sm:col-span-2">
                                <Label className="text-xs">Marking Criteria</Label>
                                <Input
                                  className="h-9 mt-1"
                                  value={editDraft.markingCriteria}
                                  onChange={(e) => setEditDraft((p) => ({ ...p, markingCriteria: e.target.value }))}
                                />
                              </div>
                            </div>
                          ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                              {editDraft.options.map((opt, idx) => (
                                <div key={idx} className="flex items-center gap-2">
                                  <input
                                    type="radio"
                                    name={`edit-correct-${q.id}`}
                                    checked={String(editDraft.correctAnswer) === String(idx)}
                                    onChange={() => setEditDraft((p) => ({ ...p, correctAnswer: String(idx) }))}
                                  />
                                  <Input
                                    value={opt}
                                    readOnly={editDraft.question_type === 'true_false'}
                                    onChange={(e) => {
                                      const next = [...editDraft.options];
                                      next[idx] = e.target.value;
                                      setEditDraft((p) => ({ ...p, options: next }));
                                    }}
                                  />
                                </div>
                              ))}
                            </div>
                          )}

                          <div>
                            <Label className="text-xs">Explanation</Label>
                            <Textarea
                              rows={2}
                              className="mt-1"
                              value={editDraft.explanation}
                              onChange={(e) => setEditDraft((p) => ({ ...p, explanation: e.target.value }))}
                            />
                          </div>

                          <div className="flex justify-end gap-2">
                            <Button type="button" size="sm" onClick={handleSaveEdit} disabled={savingId === q.id}>
                              {savingId === q.id && <Loader2 className="h-3.5 w-3.5 mr-1.5 animate-spin" />}
                              Save Changes
                            </Button>
                          </div>
                        </div>
                      ) : (
                        <div className="space-y-2.5">
                          <p className="text-sm font-medium whitespace-pre-line">{q.question}</p>

                          {isTextQ ? (
                            <div className="rounded-md bg-muted/50 p-2.5 text-xs space-y-1">
                              <div>
                                <span className="font-semibold text-emerald-700 dark:text-emerald-400">
                                  Expected Answer:{' '}
                                </span>
                                <span>{q.correctAnswer}</span>
                              </div>
                              {Array.isArray(q.acceptedAnswers) && q.acceptedAnswers.length > 1 && (
                                <div className="text-muted-foreground">
                                  Accepted variants: {q.acceptedAnswers.join(' • ')}
                                </div>
                              )}
                              {q.markingCriteria && (
                                <div className="text-muted-foreground">
                                  Marking criteria: {q.markingCriteria}
                                </div>
                              )}
                            </div>
                          ) : (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                              {opts.map((opt, idx) => {
                                const isRight = String(q.correctAnswer) === String(idx);
                                return (
                                  <div
                                    key={idx}
                                    className={`text-xs rounded-md border px-2.5 py-2 flex items-center gap-2 ${
                                      isRight
                                        ? 'border-emerald-500/60 bg-emerald-500/10 font-medium text-emerald-900 dark:text-emerald-200'
                                        : 'border-border/70 bg-background'
                                    }`}
                                  >
                                    {isRight ? (
                                      <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                    ) : (
                                      <span className="w-4 text-center text-muted-foreground shrink-0">
                                        {String.fromCharCode(65 + idx)}.
                                      </span>
                                    )}
                                    <span className="break-words">{opt}</span>
                                  </div>
                                );
                              })}
                            </div>
                          )}

                          {q.explanation && (
                            <p className="text-xs text-muted-foreground">
                              <span className="font-medium text-foreground">Explanation: </span>
                              {q.explanation}
                            </p>
                          )}
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            )}
          </div>

          <DialogFooter className="px-6 py-4 border-t bg-muted/20 shrink-0 flex-row items-center justify-between gap-2">
            <span className="text-xs text-muted-foreground hidden sm:inline">
              {questions.length} questions • {totalComputedMarks} marks total
            </span>
            <div className="flex items-center gap-2 ml-auto">
              <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                {isDraft ? 'Save Draft for Later' : 'Close'}
              </Button>
              {isDraft && (
                <Button
                  type="button"
                  disabled={questions.length === 0 || publishing}
                  onClick={() => setPublishConfirmOpen(true)}
                >
                  <Send className="h-4 w-4 mr-1.5" />
                  Publish Quiz
                </Button>
              )}
            </div>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <AlertDialog open={publishConfirmOpen} onOpenChange={setPublishConfirmOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Publish Quiz to Students?</AlertDialogTitle>
            <AlertDialogDescription>
              &quot;{quiz?.title}&quot; ({questions.length} questions, {totalComputedMarks} marks) will become visible to{' '}
              {Number(quiz?.semester) === 0 ? 'All Semesters' : `Semester ${quiz?.semester}`} students via ClassFlow&apos;s examination flow. Uploaded source PDFs and answer keys stay private until authorized submission review.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={publishing}>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={handlePublishConfirm} disabled={publishing}>
              {publishing ? 'Publishing...' : 'Confirm & Publish'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
