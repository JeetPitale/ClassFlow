import { useState, useEffect, useCallback } from 'react';
import {
  Database,
  Upload,
  Plus,
  Trash2,
  Pencil,
  RefreshCw,
  Send,
  FileDown,
  Users,
  Eye,
  Clock,
  Award,
  AlertTriangle,
  CheckCircle2,
  XCircle,
  Lock,
  Loader2,
  Sparkles,
  BookOpen,
} from 'lucide-react';
import { PageHeader } from '@/components/ui/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Checkbox } from '@/components/ui/checkbox';
import { ScrollArea } from '@/components/ui/scroll-area';
import { EmptyState } from '@/components/ui/empty-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { useToast } from '@/hooks/use-toast';
import { sqlPracticeAPI } from '@/services/api';
import { format } from 'date-fns';

const EMPTY_TEST_CASE = () => ({
  name: 'Sample Test',
  description: '',
  fixture_sql: '',
  verify_sql: '',
  weight: 1,
  is_hidden: false,
  order_sensitive: false,
  strict_column_names: false,
});

const EMPTY_QUESTION_FORM = () => ({
  question_type: 'query',
  topic: 'SELECT & WHERE',
  difficulty: 'Medium',
  prompt: '',
  points: 10,
  time_limit_seconds: 300,
  grading_criteria: 'Output rows must match expected results across all test cases.',
  schema_sql: '',
  reference_sql: '',
  order_sensitive: false,
  strict_column_names: false,
  options: ['', '', '', ''],
  correct_option: 0,
  rubric_keywords: '',
  test_cases: [EMPTY_TEST_CASE()],
});

function formatGenerationMode(mode) {
  if (mode === 'gemini') return 'AI Generated (Gemini)';
  if (mode === 'openai') return 'AI Generated (OpenAI)';
  if (mode === 'topic_heuristic') return 'Topic Draft Generator';
  if (mode === 'grounded_heuristic') return 'PDF-Grounded Draft Generator';
  return 'Manual';
}

function formatDuration(seconds) {
  const s = Number(seconds) || 0;
  const mins = Math.floor(s / 60);
  const rem = s % 60;
  return rem === 0 ? `${mins} min` : `${mins}m ${rem}s`;
}

function formatExpectedPreview(jsonStr) {
  try {
    const parsed = typeof jsonStr === 'string' ? JSON.parse(jsonStr) : jsonStr;
    if (!parsed || !Array.isArray(parsed.columns)) return null;
    return parsed;
  } catch {
    return null;
  }
}

export default function TeacherSqlPractice() {
  const { toast } = useToast();

  const [sets, setSets] = useState([]);
  const [loading, setLoading] = useState(true);

  // Upload & Generate dialog
  const [uploadOpen, setUploadOpen] = useState(false);
  const [uploadForm, setUploadForm] = useState({
    semester: '1',
    title: '',
    description: '',
    question_count: '5',
    file: null,
  });
  const [generating, setGenerating] = useState(false);
  const [generationError, setGenerationError] = useState('');

  // Generate with AI (Topic-only) dialog
  const [topicOpen, setTopicOpen] = useState(false);
  const [topicForm, setTopicForm] = useState({
    semester: '1',
    topic: '',
    difficulty: 'Mixed',
    question_count: '5',
    title: '',
    description: '',
  });
  const [generatingTopic, setGeneratingTopic] = useState(false);
  const [topicError, setTopicError] = useState('');

  // Draft Review / Manage dialog
  const [reviewOpen, setReviewOpen] = useState(false);
  const [activeSet, setActiveSet] = useState(null);
  const [loadingSet, setLoadingSet] = useState(false);
  const [actionBusy, setActionBusy] = useState(false);
  const [publishConfirmOpen, setPublishConfirmOpen] = useState(false);
  const [deleteConfirmSet, setDeleteConfirmSet] = useState(null);

  // Question Edit / Add dialog
  const [questionDialogOpen, setQuestionDialogOpen] = useState(false);
  const [editingQuestionId, setEditingQuestionId] = useState(null);
  const [questionForm, setQuestionForm] = useState(EMPTY_QUESTION_FORM());
  const [questionError, setQuestionError] = useState('');
  const [savingQuestion, setSavingQuestion] = useState(false);

  // Attempts tab
  const [selectedAttemptsSetId, setSelectedAttemptsSetId] = useState('');
  const [attempts, setAttempts] = useState([]);
  const [loadingAttempts, setLoadingAttempts] = useState(false);
  const [attemptDetailOpen, setAttemptDetailOpen] = useState(false);
  const [attemptDetail, setAttemptDetail] = useState(null);

  const fetchSets = useCallback(async () => {
    setLoading(true);
    try {
      const res = await sqlPracticeAPI.getSets();
      if (res.data.success) {
        const list = res.data.data || [];
        setSets(list);
        if (list.length > 0) {
          setSelectedAttemptsSetId((prev) => prev || String(list[0].id));
        }
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Failed to load SQL Practice sets.',
        variant: 'destructive',
      });
    } finally {
      setLoading(false);
    }
  }, [toast]);

  useEffect(() => {
    fetchSets();
  }, [fetchSets]);

  const fetchAttemptsForSet = useCallback(async (setId) => {
    if (!setId) {
      setAttempts([]);
      return;
    }
    setLoadingAttempts(true);
    try {
      const res = await sqlPracticeAPI.getSetAttempts(setId);
      if (res.data.success) {
        setAttempts(res.data.data || []);
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Failed to load student attempts.',
        variant: 'destructive',
      });
    } finally {
      setLoadingAttempts(false);
    }
  }, [toast]);

  useEffect(() => {
    if (selectedAttemptsSetId) {
      fetchAttemptsForSet(selectedAttemptsSetId);
    }
  }, [selectedAttemptsSetId, fetchAttemptsForSet]);

  const openSetReview = async (setId) => {
    setReviewOpen(true);
    setLoadingSet(true);
    setActiveSet(null);
    try {
      const res = await sqlPracticeAPI.getSet(setId);
      if (res.data.success) {
        setActiveSet(res.data.data);
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Failed to load SQL Practice set details.',
        variant: 'destructive',
      });
      setReviewOpen(false);
    } finally {
      setLoadingSet(false);
    }
  };

  const handleFileChange = (e) => {
    const file = e.target.files?.[0] || null;
    setGenerationError('');
    if (!file) {
      setUploadForm((prev) => ({ ...prev, file: null }));
      return;
    }
    if (!file.name.toLowerCase().endsWith('.pdf')) {
      setGenerationError('Only PDF (.pdf) files are accepted.');
      e.target.value = '';
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      setGenerationError('PDF exceeds the 10 MB maximum file size.');
      e.target.value = '';
      return;
    }
    setUploadForm((prev) => ({ ...prev, file }));
  };

  const handleGenerate = async () => {
    setGenerationError('');
    if (!uploadForm.file) {
      setGenerationError('Please select a PDF file to upload.');
      return;
    }

    const formData = new FormData();
    formData.append('semester', uploadForm.semester);
    formData.append('title', uploadForm.title.trim());
    formData.append('description', uploadForm.description.trim());
    formData.append('question_count', uploadForm.question_count);
    formData.append('pdf', uploadForm.file);

    setGenerating(true);
    try {
      const res = await sqlPracticeAPI.generateFromPdf(formData);
      if (res.data.success) {
        const created = res.data.data;
        toast({
          title: 'Drafts Generated',
          description: `Generated ${created.questions?.length || 0} draft question(s). Review before publishing to Semester ${created.semester}.`,
        });
        setUploadOpen(false);
        setUploadForm({ semester: uploadForm.semester, title: '', description: '', question_count: '5', file: null });
        fetchSets();
        setActiveSet(created);
        setReviewOpen(true);
      } else {
        setGenerationError(res.data.message || 'Generation failed. Nothing was published.');
      }
    } catch (error) {
      const msg = error.response?.data?.message || error.message || 'PDF extraction or question generation failed.';
      setGenerationError(msg);
    } finally {
      setGenerating(false);
    }
  };

  const handleGenerateFromTopic = async () => {
    setTopicError('');
    if (topicForm.topic.trim().length < 2) {
      setTopicError('Please enter a SQL topic (for example: Joins, GROUP BY, CRUD, or Subqueries).');
      return;
    }

    setGeneratingTopic(true);
    try {
      const res = await sqlPracticeAPI.generateFromTopic({
        semester: topicForm.semester,
        topic: topicForm.topic.trim(),
        difficulty: topicForm.difficulty,
        question_count: Number(topicForm.question_count),
        title: topicForm.title.trim(),
        description: topicForm.description.trim(),
      });
      if (res.data.success) {
        const created = res.data.data;
        toast({
          title: 'Drafts Generated',
          description: `Generated ${created.questions?.length || 0} draft question(s) for "${topicForm.topic.trim()}". Review before publishing to Semester ${created.semester}.`,
        });
        setTopicOpen(false);
        setTopicForm({
          semester: topicForm.semester,
          topic: '',
          difficulty: 'Mixed',
          question_count: '5',
          title: '',
          description: '',
        });
        fetchSets();
        setActiveSet(created);
        setReviewOpen(true);
      } else {
        setTopicError(res.data.message || 'Generation failed. Nothing was published.');
      }
    } catch (error) {
      const msg = error.response?.data?.message || error.message || 'Failed to generate questions from topic.';
      setTopicError(msg);
    } finally {
      setGeneratingTopic(false);
    }
  };

  const handleDownloadPdf = async (setId, fileName) => {
    try {
      const res = await sqlPracticeAPI.downloadPdf(setId);
      const blob = new Blob([res.data], { type: 'application/pdf' });
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', fileName || `sql-practice-${setId}.pdf`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);
    } catch (error) {
      toast({
        title: 'Download Failed',
        description: error.response?.data?.message || 'Could not download source PDF.',
        variant: 'destructive',
      });
    }
  };

  const handleRegenerateSet = async () => {
    if (!activeSet) return;
    setActionBusy(true);
    try {
      const res = await sqlPracticeAPI.regenerateSet(activeSet.id, {
        question_count: Math.max(3, activeSet.questions?.length || 5),
      });
      if (res.data.success) {
        const updated = res.data.data;
        const changed = updated.changed_count ?? null;
        setActiveSet(updated);
        toast({
          title: changed === 0 ? 'No New Questions Available' : 'Drafts Regenerated',
          description: res.data.message || 'Review the updated questions before publishing.',
          variant: changed === 0 ? 'destructive' : 'default',
        });
        fetchSets();
      }
    } catch (error) {
      toast({
        title: 'Regeneration Failed',
        description: error.response?.data?.message || 'Could not regenerate drafts. Existing drafts were preserved.',
        variant: 'destructive',
      });
    } finally {
      setActionBusy(false);
    }
  };

  const handleRegenerateQuestion = async (questionId) => {
    if (!activeSet) return;
    setActionBusy(true);
    try {
      const res = await sqlPracticeAPI.regenerateQuestion(activeSet.id, questionId);
      if (res.data.success) {
        const updatedQ = res.data.data;
        setActiveSet((prev) =>
          prev
            ? {
                ...prev,
                questions: prev.questions.map((q) => (q.id === questionId ? updatedQ : q)),
              }
            : null
        );
        toast({ title: 'Question Regenerated', description: 'Draft question replaced and verified.' });
      }
    } catch (error) {
      toast({
        title: 'Regeneration Failed',
        description: error.response?.data?.message || 'Failed to regenerate question. Original kept.',
        variant: 'destructive',
      });
    } finally {
      setActionBusy(false);
    }
  };

  const handleDeleteQuestion = async (questionId) => {
    if (!activeSet) return;
    setActionBusy(true);
    try {
      const res = await sqlPracticeAPI.deleteQuestion(activeSet.id, questionId);
      if (res.data.success) {
        setActiveSet((prev) =>
          prev ? { ...prev, questions: prev.questions.filter((q) => q.id !== questionId) } : null
        );
        toast({ title: 'Question Removed' });
        fetchSets();
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Failed to remove question.',
        variant: 'destructive',
      });
    } finally {
      setActionBusy(false);
    }
  };

  const handlePublish = async () => {
    if (!activeSet) return;
    setPublishConfirmOpen(false);
    setActionBusy(true);
    try {
      const res = await sqlPracticeAPI.publishSet(activeSet.id);
      if (res.data.success) {
        toast({
          title: 'Published',
          description: `SQL Practice set is now live for Semester ${activeSet.semester} students.`,
        });
        setActiveSet((prev) => (prev ? { ...prev, status: 'published', published_at: res.data.data.published_at } : null));
        fetchSets();
      }
    } catch (error) {
      const errList = error.response?.data?.errors;
      const detail = Array.isArray(errList) ? errList.join(' ') : '';
      toast({
        title: 'Publish Blocked',
        description: [error.response?.data?.message, detail].filter(Boolean).join(' '),
        variant: 'destructive',
      });
    } finally {
      setActionBusy(false);
    }
  };

  const handleDeleteSet = async () => {
    if (!deleteConfirmSet) return;
    const id = deleteConfirmSet.id;
    setDeleteConfirmSet(null);
    try {
      const res = await sqlPracticeAPI.deleteSet(id);
      if (res.data.success) {
        toast({ title: 'Deleted', description: 'SQL Practice set removed.' });
        if (activeSet?.id === id) {
          setReviewOpen(false);
          setActiveSet(null);
        }
        fetchSets();
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Failed to delete set.',
        variant: 'destructive',
      });
    }
  };

  const openAddQuestion = () => {
    setEditingQuestionId(null);
    setQuestionForm(EMPTY_QUESTION_FORM());
    setQuestionError('');
    setQuestionDialogOpen(true);
  };

  const openEditQuestion = (q) => {
    setEditingQuestionId(q.id);
    setQuestionError('');
    let parsedOptions = ['', '', '', ''];
    try {
      if (q.options_json) {
        const arr = JSON.parse(q.options_json);
        if (Array.isArray(arr) && arr.length > 0) parsedOptions = arr;
      }
    } catch {
      // keep default
    }
    let parsedKeywords = '';
    try {
      if (q.rubric_keywords_json) {
        const arr = JSON.parse(q.rubric_keywords_json);
        if (Array.isArray(arr)) parsedKeywords = arr.join(', ');
      }
    } catch {
      // keep empty
    }

    setQuestionForm({
      question_type: q.question_type || 'query',
      topic: q.topic || 'SQL',
      difficulty: q.difficulty || 'Medium',
      prompt: q.prompt || '',
      points: Number(q.points) || 10,
      time_limit_seconds: Number(q.time_limit_seconds) || 300,
      grading_criteria: q.grading_criteria || '',
      schema_sql: q.schema_sql || '',
      reference_sql: q.reference_sql || '',
      order_sensitive: Boolean(Number(q.order_sensitive)),
      strict_column_names: Boolean(Number(q.strict_column_names)),
      options: parsedOptions,
      correct_option: q.correct_option !== null && q.correct_option !== undefined ? Number(q.correct_option) : 0,
      rubric_keywords: parsedKeywords,
      test_cases:
        Array.isArray(q.test_cases) && q.test_cases.length > 0
          ? q.test_cases.map((tc) => ({
              name: tc.name || 'Test Case',
              description: tc.description || '',
              fixture_sql: tc.fixture_sql || '',
              verify_sql: tc.verify_sql || '',
              weight: Number(tc.weight) || 1,
              is_hidden: Boolean(Number(tc.is_hidden)),
              order_sensitive: Boolean(Number(tc.order_sensitive)),
              strict_column_names: Boolean(Number(tc.strict_column_names)),
            }))
          : [EMPTY_TEST_CASE()],
    });
    setQuestionDialogOpen(true);
  };

  const handleSaveQuestion = async () => {
    if (!activeSet) return;
    setQuestionError('');

    const payload = {
      question_type: questionForm.question_type,
      topic: questionForm.topic,
      difficulty: questionForm.difficulty,
      prompt: questionForm.prompt,
      points: Number(questionForm.points),
      time_limit_seconds: Number(questionForm.time_limit_seconds),
      grading_criteria: questionForm.grading_criteria,
      order_sensitive: questionForm.order_sensitive,
      strict_column_names: questionForm.strict_column_names,
    };

    if (['query', 'dml', 'ddl'].includes(questionForm.question_type)) {
      payload.schema_sql = questionForm.schema_sql;
      payload.reference_sql = questionForm.reference_sql;
      payload.test_cases = questionForm.test_cases;
    } else if (questionForm.question_type === 'mcq') {
      payload.options = questionForm.options.filter((o) => o.trim() !== '');
      payload.correct_option = Number(questionForm.correct_option);
    } else {
      payload.rubric_keywords = questionForm.rubric_keywords
        .split(',')
        .map((k) => k.trim())
        .filter(Boolean);
    }

    setSavingQuestion(true);
    try {
      const res = editingQuestionId
        ? await sqlPracticeAPI.updateQuestion(activeSet.id, editingQuestionId, payload)
        : await sqlPracticeAPI.addQuestion(activeSet.id, payload);

      if (res.data.success) {
        const savedQ = res.data.data;
        setActiveSet((prev) => {
          if (!prev) return null;
          const nextQs = editingQuestionId
            ? prev.questions.map((q) => (q.id === editingQuestionId ? savedQ : q))
            : [...(prev.questions || []), savedQ];
          return { ...prev, questions: nextQs };
        });
        toast({
          title: editingQuestionId ? 'Question Updated' : 'Question Added',
          description: 'Verified successfully against the isolated SQL sandbox.',
        });
        setQuestionDialogOpen(false);
        fetchSets();
      }
    } catch (error) {
      const errors = error.response?.data?.errors;
      const errDetail =
        errors && typeof errors === 'object' ? Object.values(errors).join(' ') : '';
      setQuestionError([error.response?.data?.message, errDetail].filter(Boolean).join(' '));
    } finally {
      setSavingQuestion(false);
    }
  };

  const handleViewAttemptDetail = async (attemptId) => {
    try {
      const res = await sqlPracticeAPI.getAttemptResults(attemptId);
      if (res.data.success) {
        setAttemptDetail(res.data.data);
        setAttemptDetailOpen(true);
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Could not load attempt breakdown.',
        variant: 'destructive',
      });
    }
  };

  const updateTestCase = (idx, field, value) => {
    setQuestionForm((prev) => ({
      ...prev,
      test_cases: prev.test_cases.map((tc, i) => (i === idx ? { ...tc, [field]: value } : tc)),
    }));
  };

  const removeTestCase = (idx) => {
    setQuestionForm((prev) => ({
      ...prev,
      test_cases: prev.test_cases.filter((_, i) => i !== idx),
    }));
  };

  return (
    <div className="page-container">
      <PageHeader
        title="SQL Practice"
        description="Upload a course PDF to generate grounded SQL drafts, review and verify them, then publish to one semester."
        action={
          <div className="flex flex-wrap gap-2">
            <Button
              variant="outline"
              onClick={() => {
                setTopicError('');
                setTopicOpen(true);
              }}
            >
              <Sparkles className="w-4 h-4 mr-2" />
              Generate with AI
            </Button>
            <Button
              onClick={() => {
                setGenerationError('');
                setUploadOpen(true);
              }}
            >
              <Upload className="w-4 h-4 mr-2" />
              New Set from PDF
            </Button>
          </div>
        }
      />

      <Tabs defaultValue="sets" className="space-y-6">
        <TabsList>
          <TabsTrigger value="sets" className="gap-2">
            <Database className="w-4 h-4" />
            Drafts & Published
          </TabsTrigger>
          <TabsTrigger value="attempts" className="gap-2">
            <Users className="w-4 h-4" />
            Student Attempts
          </TabsTrigger>
        </TabsList>

        <TabsContent value="sets" className="space-y-4">
          {loading ? (
            <div className="flex justify-center py-12">
              <Loader2 className="w-8 h-8 animate-spin text-muted-foreground" />
            </div>
          ) : sets.length === 0 ? (
            <EmptyState
              icon={Database}
              title="No SQL Practice sets yet"
              description="Upload a text-based SQL or database PDF to generate verified draft questions for review."
              action={{
                label: 'Upload PDF & Generate Drafts',
                onClick: () => setUploadOpen(true),
              }}
            />
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
              {sets.map((s, index) => (
                <div
                  key={s.id}
                  className="card-elevated p-5 animate-slide-up flex flex-col justify-between"
                  style={{ animationDelay: `${index * 40}ms` }}
                >
                  <div>
                    <div className="flex items-start justify-between gap-2 mb-3">
                      <h4 className="font-medium text-foreground line-clamp-1">{s.title}</h4>
                      <div className="flex items-center gap-1.5 flex-shrink-0">
                        <Badge variant="outline" className="text-xs">
                          Sem {s.semester}
                        </Badge>
                        <Badge
                          variant="secondary"
                          className={
                            s.status === 'published'
                              ? 'bg-success/10 text-success'
                              : 'bg-warning/10 text-warning'
                          }
                        >
                          {s.status === 'published' ? 'Published' : 'Draft'}
                        </Badge>
                      </div>
                    </div>

                    <p className="text-sm text-muted-foreground line-clamp-2 mb-4">
                      {s.description || (s.pdf_original_name ? `Source PDF: ${s.pdf_original_name}` : 'SQL Practice question set')}
                    </p>

                    <div className="flex flex-wrap gap-2 mb-4">
                      <Badge variant="secondary" className="gap-1">
                        <BookOpen className="w-3 h-3" />
                        {s.question_count || 0} Qs
                      </Badge>
                      <Badge variant="secondary" className="gap-1">
                        <Award className="w-3 h-3" />
                        {Number(s.total_points || 0)} pts
                      </Badge>
                      <Badge variant="secondary" className="gap-1">
                        <Users className="w-3 h-3" />
                        {s.submission_count || 0} subs
                      </Badge>
                    </div>
                  </div>

                  <div className="flex items-center justify-between pt-4 border-t border-border gap-2">
                    <span className="text-xs text-muted-foreground truncate">
                      {s.created_at ? format(new Date(s.created_at.replace(' ', 'T')), 'MMM d, yyyy') : ''}
                    </span>
                    <div className="flex gap-2">
                      <Button variant="outline" size="sm" onClick={() => openSetReview(s.id)}>
                        <Eye className="w-3.5 h-3.5 mr-1" />
                        {s.status === 'draft' ? 'Review' : 'View'}
                      </Button>
                      <Button
                        variant="ghost"
                        size="icon"
                        className="h-8 w-8 text-destructive"
                        onClick={() => setDeleteConfirmSet(s)}
                        title="Delete set"
                      >
                        <Trash2 className="w-4 h-4" />
                      </Button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </TabsContent>

        <TabsContent value="attempts" className="space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center gap-3">
            <Label className="text-sm font-medium whitespace-nowrap">Practice Set:</Label>
            <Select value={selectedAttemptsSetId} onValueChange={setSelectedAttemptsSetId}>
              <SelectTrigger className="w-full sm:w-80">
                <SelectValue placeholder="Select a SQL Practice set" />
              </SelectTrigger>
              <SelectContent>
                {sets.map((s) => (
                  <SelectItem key={s.id} value={String(s.id)}>
                    {s.title} (Sem {s.semester} • {s.status})
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          {loadingAttempts ? (
            <div className="flex justify-center py-10">
              <Loader2 className="w-6 h-6 animate-spin text-muted-foreground" />
            </div>
          ) : attempts.length === 0 ? (
            <div className="text-center py-12 text-muted-foreground bg-muted/30 rounded-lg">
              No student attempts recorded for this set yet.
            </div>
          ) : (
            <div className="space-y-3">
              {attempts.map((a) => (
                <div key={a.id} className="card-elevated p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div>
                    <div className="flex items-center gap-2 flex-wrap">
                      <h4 className="font-medium text-foreground">{a.student_name || `Student #${a.student_id}`}</h4>
                      {a.enrollment_no && <Badge variant="outline" className="text-xs">{a.enrollment_no}</Badge>}
                      <Badge
                        variant="secondary"
                        className={
                          a.status === 'submitted'
                            ? 'bg-success/10 text-success'
                            : a.status === 'tab_switch_submitted'
                            ? 'bg-destructive/10 text-destructive'
                            : 'bg-warning/10 text-warning'
                        }
                      >
                        {a.status.replace(/_/g, ' ')}
                      </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {a.submitted_at
                        ? `Submitted ${format(new Date(a.submitted_at * 1000), 'MMM d, yyyy HH:mm')}`
                        : `Started ${format(new Date(a.started_at * 1000), 'MMM d, yyyy HH:mm')}`}
                      {a.violation_reason ? ` • Policy note: ${a.violation_reason}` : ''}
                    </p>
                  </div>
                  <div className="flex items-center gap-4">
                    <div className="text-right">
                      <span className="font-semibold text-foreground">{Number(a.score || 0)}</span>
                      <span className="text-muted-foreground text-sm"> / {Number(a.max_score || 0)}</span>
                    </div>
                    {a.status !== 'in_progress' && (
                      <Button variant="outline" size="sm" onClick={() => handleViewAttemptDetail(a.id)}>
                        <Eye className="w-4 h-4 mr-1" />
                        Breakdown
                      </Button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          )}
        </TabsContent>
      </Tabs>

      {/* Generate with AI (Topic-only) Dialog */}
      <Dialog open={topicOpen} onOpenChange={setTopicOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Sparkles className="w-5 h-5 text-primary" />
              Generate SQL Practice with AI
            </DialogTitle>
            <DialogDescription>
              Enter a SQL topic and questions will be generated automatically as private drafts for you to review, edit, and publish.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            {topicError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Generation Error</AlertTitle>
                <AlertDescription>{topicError}</AlertDescription>
              </Alert>
            )}

            <div className="space-y-2">
              <Label>SQL Topic *</Label>
              <Input
                value={topicForm.topic}
                onChange={(e) => setTopicForm((prev) => ({ ...prev, topic: e.target.value }))}
                placeholder="e.g. Joins, CRUD (INSERT/UPDATE/DELETE), GROUP BY, Subqueries"
              />
            </div>

            <div className="grid grid-cols-3 gap-3">
              <div className="space-y-2">
                <Label>Semester *</Label>
                <Select
                  value={topicForm.semester}
                  onValueChange={(val) => setTopicForm((prev) => ({ ...prev, semester: val }))}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Semester" />
                  </SelectTrigger>
                  <SelectContent>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((sem) => (
                      <SelectItem key={sem} value={String(sem)}>
                        Sem {sem}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Difficulty</Label>
                <Select
                  value={topicForm.difficulty}
                  onValueChange={(val) => setTopicForm((prev) => ({ ...prev, difficulty: val }))}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="Mixed">Mixed</SelectItem>
                    <SelectItem value="Easy">Easy</SelectItem>
                    <SelectItem value="Medium">Medium</SelectItem>
                    <SelectItem value="Hard">Hard</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Questions</Label>
                <Select
                  value={topicForm.question_count}
                  onValueChange={(val) => setTopicForm((prev) => ({ ...prev, question_count: val }))}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {[3, 4, 5, 6, 8, 10].map((n) => (
                      <SelectItem key={n} value={String(n)}>
                        {n}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div className="space-y-2">
              <Label>Set Title (optional)</Label>
              <Input
                value={topicForm.title}
                onChange={(e) => setTopicForm((prev) => ({ ...prev, title: e.target.value }))}
                placeholder="Defaults to <Topic> - SQL Practice"
              />
            </div>

            <div className="space-y-2">
              <Label>Description (optional)</Label>
              <Textarea
                rows={2}
                value={topicForm.description}
                onChange={(e) => setTopicForm((prev) => ({ ...prev, description: e.target.value }))}
                placeholder="Short instructions for students..."
              />
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setTopicOpen(false)} disabled={generatingTopic}>
              Cancel
            </Button>
            <Button onClick={handleGenerateFromTopic} disabled={generatingTopic}>
              {generatingTopic ? (
                <>
                  <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                  Generating...
                </>
              ) : (
                <>
                  <Sparkles className="w-4 h-4 mr-2" />
                  Generate Drafts
                </>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Upload PDF & Generate Drafts Dialog */}
      <Dialog open={uploadOpen} onOpenChange={setUploadOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Sparkles className="w-5 h-5 text-primary" />
              Generate SQL Practice from PDF
            </DialogTitle>
            <DialogDescription>
              Uploaded PDFs remain private to you. Generated questions are saved strictly as drafts for review — never auto-published.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            {generationError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Extraction or Generation Error</AlertTitle>
                <AlertDescription>{generationError}</AlertDescription>
              </Alert>
            )}

            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label>Target Semester *</Label>
                <Select
                  value={uploadForm.semester}
                  onValueChange={(val) => setUploadForm((prev) => ({ ...prev, semester: val }))}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Semester" />
                  </SelectTrigger>
                  <SelectContent>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((sem) => (
                      <SelectItem key={sem} value={String(sem)}>
                        Semester {sem}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-2">
                <Label>Draft Question Count</Label>
                <Select
                  value={uploadForm.question_count}
                  onValueChange={(val) => setUploadForm((prev) => ({ ...prev, question_count: val }))}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {[3, 4, 5, 6, 8, 10].map((n) => (
                      <SelectItem key={n} value={String(n)}>
                        {n} questions
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>

            <div className="space-y-2">
              <Label>Set Title (optional)</Label>
              <Input
                value={uploadForm.title}
                onChange={(e) => setUploadForm((prev) => ({ ...prev, title: e.target.value }))}
                placeholder="Defaults to uploaded PDF filename"
              />
            </div>

            <div className="space-y-2">
              <Label>Description (optional)</Label>
              <Textarea
                rows={2}
                value={uploadForm.description}
                onChange={(e) => setUploadForm((prev) => ({ ...prev, description: e.target.value }))}
                placeholder="Short instructions for students..."
              />
            </div>

            <div className="space-y-2">
              <Label>Course PDF (.pdf, text-based, max 10 MB) *</Label>
              <Input type="file" accept=".pdf,application/pdf" onChange={handleFileChange} />
              {uploadForm.file && (
                <p className="text-xs text-muted-foreground">
                  Selected: {uploadForm.file.name} ({(uploadForm.file.size / 1024).toFixed(1)} KB)
                </p>
              )}
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setUploadOpen(false)} disabled={generating}>
              Cancel
            </Button>
            <Button onClick={handleGenerate} disabled={generating}>
              {generating ? (
                <>
                  <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                  Extracting & Generating...
                </>
              ) : (
                <>
                  <Upload className="w-4 h-4 mr-2" />
                  Generate Drafts
                </>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Review Drafts / Manage Set Dialog */}
      <Dialog open={reviewOpen} onOpenChange={setReviewOpen}>
        <DialogContent className="max-w-5xl h-[90vh] max-h-[90vh] flex flex-col overflow-hidden">
          <DialogHeader>
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pr-6">
              <div>
                <DialogTitle className="flex items-center gap-2 flex-wrap">
                  <span>{activeSet?.title || 'Loading...'}</span>
                  {activeSet && (
                    <>
                      <Badge variant="outline">Semester {activeSet.semester}</Badge>
                      <Badge
                        variant="secondary"
                        className={
                          activeSet.status === 'published'
                            ? 'bg-success/10 text-success'
                            : 'bg-warning/10 text-warning'
                        }
                      >
                        {activeSet.status === 'published' ? 'Published' : 'Private Draft'}
                      </Badge>
                    </>
                  )}
                </DialogTitle>
                {activeSet && (
                  <DialogDescription className="mt-1">
                    {formatGenerationMode(activeSet.generation_mode)}
                    {activeSet.pdf_original_name ? ` • Private PDF: ${activeSet.pdf_original_name}` : ''}
                  </DialogDescription>
                )}
              </div>
              {activeSet && (
                <div className="flex flex-wrap gap-2">
                  {Number(activeSet.has_pdf) > 0 && (
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => handleDownloadPdf(activeSet.id, activeSet.pdf_original_name)}
                    >
                      <FileDown className="w-4 h-4 mr-1" />
                      Private PDF
                    </Button>
                  )}
                  {activeSet.status === 'draft' && (
                    <>
                      <Button variant="outline" size="sm" onClick={handleRegenerateSet} disabled={actionBusy}>
                        <RefreshCw className={`w-4 h-4 mr-1 ${actionBusy ? 'animate-spin' : ''}`} />
                        Regenerate All
                      </Button>
                      <Button variant="outline" size="sm" onClick={openAddQuestion} disabled={actionBusy}>
                        <Plus className="w-4 h-4 mr-1" />
                        Add Question
                      </Button>
                      <Button size="sm" onClick={() => setPublishConfirmOpen(true)} disabled={actionBusy}>
                        <Send className="w-4 h-4 mr-1" />
                        Publish
                      </Button>
                    </>
                  )}
                </div>
              )}
            </div>
          </DialogHeader>

          {loadingSet || !activeSet ? (
            <div className="flex justify-center py-12">
              <Loader2 className="w-8 h-8 animate-spin text-muted-foreground" />
            </div>
          ) : (
            <div className="flex-1 min-h-0 overflow-y-auto pr-2 mt-2 scrollbar-thin">
              <div className="space-y-4 pb-4">
                {(activeSet.generation_mode === 'grounded_heuristic' || activeSet.generation_mode === 'topic_heuristic') && activeSet.status === 'draft' && (
                  <Alert>
                    <Lock className="h-4 w-4" />
                    <AlertTitle>Review Required Before Publishing</AlertTitle>
                    <AlertDescription>
                      Drafts were generated using the built-in template generator (no external LLM API key is configured on the server; set <code>GEMINI_API_KEY</code> or <code>OPENAI_API_KEY</code> to enable full AI generation). Hidden tests stay private.
                    </AlertDescription>
                  </Alert>
                )}

                {(!activeSet.questions || activeSet.questions.length === 0) ? (
                  <div className="text-center py-10 text-muted-foreground">
                    No questions in this set.
                  </div>
                ) : (
                  activeSet.questions.map((q, idx) => (
                    <Card key={q.id}>
                      <CardHeader className="pb-3">
                        <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                          <div className="space-y-1">
                            <div className="flex items-center gap-2 flex-wrap">
                              <span className="font-semibold text-sm">Q{idx + 1}</span>
                              <Badge variant="outline">{q.topic}</Badge>
                              <Badge
                                variant={
                                  q.difficulty === 'Easy'
                                    ? 'default'
                                    : q.difficulty === 'Medium'
                                    ? 'secondary'
                                    : 'destructive'
                                }
                              >
                                {q.difficulty}
                              </Badge>
                              <Badge variant="secondary" className="uppercase text-[10px]">
                                {q.question_type}
                              </Badge>
                              <span className="text-xs text-muted-foreground flex items-center gap-1">
                                <Award className="w-3 h-3" /> {Number(q.points)} pts
                              </span>
                              <span className="text-xs text-muted-foreground flex items-center gap-1">
                                <Clock className="w-3 h-3" /> {formatDuration(q.time_limit_seconds)}
                              </span>
                            </div>
                            <CardTitle className="text-base font-medium mt-1">{q.prompt}</CardTitle>
                          </div>

                          {activeSet.status === 'draft' && (
                            <div className="flex gap-1 flex-shrink-0">
                              <Button variant="outline" size="sm" onClick={() => openEditQuestion(q)} disabled={actionBusy}>
                                <Pencil className="w-3.5 h-3.5 mr-1" />
                                Edit
                              </Button>
                              <Button
                                variant="outline"
                                size="sm"
                                onClick={() => handleRegenerateQuestion(q.id)}
                                disabled={actionBusy}
                                title="Regenerate this question"
                              >
                                <RefreshCw className="w-3.5 h-3.5" />
                              </Button>
                              <Button
                                variant="ghost"
                                size="icon"
                                className="h-8 w-8 text-destructive"
                                onClick={() => handleDeleteQuestion(q.id)}
                                disabled={actionBusy}
                              >
                                <Trash2 className="w-4 h-4" />
                              </Button>
                            </div>
                          )}
                        </div>
                        {q.source_excerpt && (
                          <CardDescription className="text-xs italic mt-2 bg-muted/40 p-2 rounded">
                            PDF excerpt: "{q.source_excerpt}"
                          </CardDescription>
                        )}
                      </CardHeader>

                      <CardContent className="space-y-3 text-sm">
                        <div>
                          <span className="text-xs font-semibold text-muted-foreground uppercase">Grading Criteria</span>
                          <p className="text-foreground/90 mt-0.5">{q.grading_criteria || '—'}</p>
                        </div>

                        {['query', 'dml', 'ddl'].includes(q.question_type) && (
                          <>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                              <div>
                                <span className="text-xs font-semibold text-muted-foreground uppercase">Schema SQL (Student-visible)</span>
                                <pre className="bg-muted p-2 rounded text-xs font-mono overflow-x-auto mt-1 whitespace-pre-wrap">
                                  {q.schema_sql}
                                </pre>
                              </div>
                              <div>
                                <span className="text-xs font-semibold text-destructive uppercase flex items-center gap-1">
                                  <Lock className="w-3 h-3" /> Reference Solution (Private)
                                </span>
                                <pre className="bg-destructive/5 border border-destructive/20 p-2 rounded text-xs font-mono overflow-x-auto mt-1 whitespace-pre-wrap">
                                  {q.reference_sql}
                                </pre>
                              </div>
                            </div>

                            <div>
                              <span className="text-xs font-semibold text-muted-foreground uppercase">
                                Test Cases ({q.test_cases?.length || 0})
                              </span>
                              <div className="grid grid-cols-1 md:grid-cols-2 gap-2 mt-1.5">
                                {(q.test_cases || []).map((tc, tIdx) => {
                                  const preview = formatExpectedPreview(tc.expected_result_json);
                                  return (
                                    <div key={tc.id || tIdx} className="border rounded-md p-2.5 text-xs space-y-1.5 bg-background">
                                      <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold">{tc.name || `Test ${tIdx + 1}`}</span>
                                        <div className="flex gap-1">
                                          <Badge variant={Number(tc.is_hidden) ? 'secondary' : 'outline'} className="text-[10px]">
                                            {Number(tc.is_hidden) ? 'Hidden' : 'Visible Sample'}
                                          </Badge>
                                          <Badge variant="outline" className="text-[10px]">
                                            w:{Number(tc.weight)}
                                          </Badge>
                                        </div>
                                      </div>
                                      <pre className="bg-muted/60 p-1.5 rounded font-mono overflow-x-auto whitespace-pre-wrap">
                                        {tc.fixture_sql}
                                      </pre>
                                      {preview && (
                                        <div className="text-[11px] text-muted-foreground">
                                          Verified expected: {preview.row_count ?? preview.rows.length} row(s), cols [{preview.columns.join(', ')}]
                                        </div>
                                      )}
                                    </div>
                                  );
                                })}
                              </div>
                            </div>
                          </>
                        )}

                        {q.question_type === 'short_answer' && q.rubric_keywords_json && (
                          <div>
                            <span className="text-xs font-semibold text-destructive uppercase flex items-center gap-1">
                              <Lock className="w-3 h-3" /> Private Rubric Keywords
                            </span>
                            <p className="text-xs font-mono mt-1">
                              {(() => {
                                try {
                                  return JSON.parse(q.rubric_keywords_json).join(', ');
                                } catch {
                                  return '';
                                }
                              })()}
                            </p>
                          </div>
                        )}
                      </CardContent>
                    </Card>
                  ))
                )}
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add / Edit Question Dialog */}
      <Dialog open={questionDialogOpen} onOpenChange={setQuestionDialogOpen}>
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingQuestionId ? 'Edit Draft Question' : 'Add Draft Question'}</DialogTitle>
            <DialogDescription>
              Query questions are automatically executed and verified in the disposable SQLite sandbox when saved.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            {questionError && (
              <Alert variant="destructive">
                <AlertTriangle className="h-4 w-4" />
                <AlertTitle>Validation Failed</AlertTitle>
                <AlertDescription>{questionError}</AlertDescription>
              </Alert>
            )}

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div className="space-y-1.5">
                <Label>Type</Label>
                <Select
                  value={questionForm.question_type}
                  onValueChange={(v) => setQuestionForm((prev) => ({ ...prev, question_type: v }))}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="query">SQL Query (SELECT)</SelectItem>
                    <SelectItem value="dml">SQL DML (INSERT/UPDATE/DELETE)</SelectItem>
                    <SelectItem value="ddl">SQL DDL</SelectItem>
                    <SelectItem value="short_answer">Short Answer</SelectItem>
                    <SelectItem value="mcq">MCQ</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label>Difficulty</Label>
                <Select
                  value={questionForm.difficulty}
                  onValueChange={(v) => setQuestionForm((prev) => ({ ...prev, difficulty: v }))}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="Easy">Easy</SelectItem>
                    <SelectItem value="Medium">Medium</SelectItem>
                    <SelectItem value="Hard">Hard</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label>Points</Label>
                <Input
                  type="number"
                  min="1"
                  value={questionForm.points}
                  onChange={(e) => setQuestionForm((prev) => ({ ...prev, points: e.target.value }))}
                />
              </div>
              <div className="space-y-1.5">
                <Label>Time Limit (sec)</Label>
                <Input
                  type="number"
                  min="60"
                  max="3600"
                  value={questionForm.time_limit_seconds}
                  onChange={(e) => setQuestionForm((prev) => ({ ...prev, time_limit_seconds: e.target.value }))}
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <Label>Topic</Label>
              <Input
                value={questionForm.topic}
                onChange={(e) => setQuestionForm((prev) => ({ ...prev, topic: e.target.value }))}
              />
            </div>

            <div className="space-y-1.5">
              <Label>Prompt *</Label>
              <Textarea
                rows={3}
                value={questionForm.prompt}
                onChange={(e) => setQuestionForm((prev) => ({ ...prev, prompt: e.target.value }))}
              />
            </div>

            <div className="space-y-1.5">
              <Label>Grading Criteria</Label>
              <Textarea
                rows={2}
                value={questionForm.grading_criteria}
                onChange={(e) => setQuestionForm((prev) => ({ ...prev, grading_criteria: e.target.value }))}
              />
            </div>

            {['query', 'dml', 'ddl'].includes(questionForm.question_type) && (
              <>
                <div className="flex flex-wrap gap-6">
                  <div className="flex items-center gap-2">
                    <Checkbox
                      id="order-sensitive"
                      checked={questionForm.order_sensitive}
                      onCheckedChange={(c) => setQuestionForm((prev) => ({ ...prev, order_sensitive: Boolean(c) }))}
                    />
                    <Label htmlFor="order-sensitive" className="text-sm font-normal">
                      Order sensitive (row order matters)
                    </Label>
                  </div>
                  <div className="flex items-center gap-2">
                    <Checkbox
                      id="strict-cols"
                      checked={questionForm.strict_column_names}
                      onCheckedChange={(c) => setQuestionForm((prev) => ({ ...prev, strict_column_names: Boolean(c) }))}
                    />
                    <Label htmlFor="strict-cols" className="text-sm font-normal">
                      Require exact column names
                    </Label>
                  </div>
                </div>

                <div className="space-y-1.5">
                  <Label>Schema SQL (CREATE TABLE statements) *</Label>
                  <Textarea
                    rows={4}
                    className="font-mono text-xs"
                    value={questionForm.schema_sql}
                    onChange={(e) => setQuestionForm((prev) => ({ ...prev, schema_sql: e.target.value }))}
                  />
                </div>

                <div className="space-y-1.5">
                  <Label className="flex items-center gap-1">
                    <Lock className="w-3.5 h-3.5 text-destructive" />
                    Reference SQL Solution (Private) *
                  </Label>
                  <Textarea
                    rows={3}
                    className="font-mono text-xs"
                    value={questionForm.reference_sql}
                    onChange={(e) => setQuestionForm((prev) => ({ ...prev, reference_sql: e.target.value }))}
                  />
                </div>

                <div className="space-y-3">
                  <div className="flex items-center justify-between">
                    <Label>Test Cases & Fixtures</Label>
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() =>
                        setQuestionForm((prev) => ({
                          ...prev,
                          test_cases: [
                            ...prev.test_cases,
                            { ...EMPTY_TEST_CASE(), name: `Hidden Test ${prev.test_cases.length}`, is_hidden: true },
                          ],
                        }))
                      }
                    >
                      <Plus className="w-3.5 h-3.5 mr-1" /> Add Test Case
                    </Button>
                  </div>

                  {questionForm.test_cases.map((tc, idx) => (
                    <div key={idx} className="border rounded-md p-3 space-y-2">
                      <div className="flex items-center justify-between gap-2">
                        <Input
                          className="h-8 text-xs"
                          value={tc.name}
                          onChange={(e) => updateTestCase(idx, 'name', e.target.value)}
                          placeholder="Test case name"
                        />
                        <div className="flex items-center gap-3 flex-shrink-0">
                          <div className="flex items-center gap-1.5">
                            <Checkbox
                              checked={tc.is_hidden}
                              onCheckedChange={(c) => updateTestCase(idx, 'is_hidden', Boolean(c))}
                            />
                            <span className="text-xs">Hidden</span>
                          </div>
                          <Input
                            type="number"
                            min="0.5"
                            step="0.5"
                            className="w-16 h-8 text-xs"
                            value={tc.weight}
                            onChange={(e) => updateTestCase(idx, 'weight', Number(e.target.value))}
                            title="Weight"
                          />
                          {questionForm.test_cases.length > 1 && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon"
                              className="h-8 w-8 text-destructive"
                              onClick={() => removeTestCase(idx)}
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                            </Button>
                          )}
                        </div>
                      </div>
                      <Textarea
                        rows={3}
                        className="font-mono text-xs"
                        placeholder="INSERT INTO ... VALUES (...);"
                        value={tc.fixture_sql}
                        onChange={(e) => updateTestCase(idx, 'fixture_sql', e.target.value)}
                      />
                      {['dml', 'ddl'].includes(questionForm.question_type) && (
                        <Input
                          className="h-8 font-mono text-xs"
                          placeholder="Verification SELECT SQL (e.g. SELECT * FROM table ORDER BY id;)"
                          value={tc.verify_sql || ''}
                          onChange={(e) => updateTestCase(idx, 'verify_sql', e.target.value)}
                        />
                      )}
                    </div>
                  ))}
                </div>
              </>
            )}

            {questionForm.question_type === 'short_answer' && (
              <div className="space-y-1.5">
                <Label>Private Rubric Keywords (comma-separated)</Label>
                <Input
                  value={questionForm.rubric_keywords}
                  onChange={(e) => setQuestionForm((prev) => ({ ...prev, rubric_keywords: e.target.value }))}
                  placeholder="atomicity, consistency, isolation, durability"
                />
              </div>
            )}

            {questionForm.question_type === 'mcq' && (
              <div className="space-y-2">
                <Label>Options (select index of correct answer)</Label>
                {questionForm.options.map((opt, idx) => (
                  <div key={idx} className="flex items-center gap-2">
                    <input
                      type="radio"
                      name="correct_option"
                      checked={Number(questionForm.correct_option) === idx}
                      onChange={() => setQuestionForm((prev) => ({ ...prev, correct_option: idx }))}
                    />
                    <Input
                      value={opt}
                      onChange={(e) => {
                        const next = [...questionForm.options];
                        next[idx] = e.target.value;
                        setQuestionForm((prev) => ({ ...prev, options: next }));
                      }}
                      placeholder={`Option ${idx + 1}`}
                    />
                  </div>
                ))}
              </div>
            )}
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setQuestionDialogOpen(false)} disabled={savingQuestion}>
              Cancel
            </Button>
            <Button onClick={handleSaveQuestion} disabled={savingQuestion}>
              {savingQuestion ? (
                <>
                  <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                  Verifying & Saving...
                </>
              ) : (
                'Save & Verify'
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Publish Confirmation Dialog */}
      <AlertDialog open={publishConfirmOpen} onOpenChange={setPublishConfirmOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Publish to Semester {activeSet?.semester}?</AlertDialogTitle>
            <AlertDialogDescription>
              All query questions and test cases will be re-verified. Once published, eligible Semester {activeSet?.semester} students can start isolated attempts. Reference answers, source PDFs, and hidden tests stay private.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={handlePublish}>Publish Set</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* Delete Set Confirmation */}
      <AlertDialog open={Boolean(deleteConfirmSet)} onOpenChange={(open) => !open && setDeleteConfirmSet(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete SQL Practice Set?</AlertDialogTitle>
            <AlertDialogDescription>
              This permanently removes "{deleteConfirmSet?.title}", its private PDF, draft/published questions, test cases, and attempts.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={handleDeleteSet}>Delete</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* Attempt Breakdown Dialog */}
      <Dialog open={attemptDetailOpen} onOpenChange={setAttemptDetailOpen}>
        <DialogContent className="max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
          <DialogHeader>
            <DialogTitle>Attempt Breakdown: {attemptDetail?.set?.title}</DialogTitle>
            <DialogDescription>
              Score: {attemptDetail?.attempt?.score} / {attemptDetail?.attempt?.max_score} ({attemptDetail?.attempt?.percentage}%) • Status: {attemptDetail?.attempt?.status?.replace(/_/g, ' ')}
            </DialogDescription>
          </DialogHeader>
          <div className="flex-1 min-h-0 overflow-y-auto pr-2 scrollbar-thin">
            <div className="space-y-3">
              {attemptDetail?.questions?.map((item, idx) => (
                <div key={item.question_id} className="border rounded-lg p-3 space-y-2 text-sm">
                  <div className="flex items-start justify-between gap-2">
                    <span className="font-medium">Q{idx + 1}. {item.prompt}</span>
                    <Badge variant="outline">
                      {item.score} / {item.max_score}
                    </Badge>
                  </div>
                  <div className="text-xs text-muted-foreground">
                    {item.feedback?.summary || item.status}
                  </div>
                  {item.student_answer && (
                    <div>
                      <span className="text-[11px] font-semibold uppercase text-muted-foreground">Student Answer</span>
                      <pre className="bg-muted p-2 rounded text-xs font-mono overflow-x-auto whitespace-pre-wrap mt-1">
                        {item.student_answer}
                      </pre>
                    </div>
                  )}
                  {item.feedback?.test_results?.length > 0 && (
                    <div className="flex flex-wrap gap-2 pt-1">
                      {item.feedback.test_results.map((tr, tIdx) => (
                        <Badge
                          key={tIdx}
                          variant="secondary"
                          className={tr.passed ? 'bg-success/10 text-success' : 'bg-destructive/10 text-destructive'}
                        >
                          {tr.passed ? <CheckCircle2 className="w-3 h-3 mr-1" /> : <XCircle className="w-3 h-3 mr-1" />}
                          {tr.name}
                        </Badge>
                      ))}
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
