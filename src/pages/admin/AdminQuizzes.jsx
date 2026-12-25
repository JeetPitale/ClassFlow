import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { quizAPI } from '@/services/api';
import { PageHeader } from '@/components/ui/page-header';
import { StatCard } from '@/components/ui/stat-card';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Separator } from '@/components/ui/separator';
import { EmptyState } from '@/components/ui/empty-state';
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
  Award,
  BookOpen,
  ClipboardCheck,
  Clock,
  Edit2,
  HelpCircle,
  Loader2,
  Plus,
  Search,
  Settings2,
  ShieldCheck,
  SlidersHorizontal,
  Trash2,
} from 'lucide-react';

const QUESTION_TYPE_OPTIONS = [
  { value: 'multiple_choice', label: 'Multiple Choice (MCQ)' },
  { value: 'true_false', label: 'True or False' },
  { value: 'fill_in_blank', label: 'Fill in the Blanks' },
  { value: 'assertion_reasoning', label: 'Assertion & Reasoning' },
  { value: 'competency_based', label: 'Competency Based' },
  { value: 'short_answer', label: 'Short Answer' },
];

const DIFFICULTY_OPTIONS = ['Easy', 'Moderate', 'Easy to Moderate', 'Mixed', 'Hard'];

const INITIAL_QUIZ_FORM = {
  title: '',
  description: '',
  subject: 'Computer Science',
  difficulty: 'Easy to Moderate',
  semester: '0',
  duration: '30',
  maxMarks: '30',
  negativeMarking: '0',
  easyPercentage: '60',
  moderatePercentage: '40',
  randomizeQuestions: true,
  randomizeOptions: true,
  requireGuidelines: true,
  instructionsText: '',
  scheduledAt: '',
};

const INITIAL_QUESTION_FORM = {
  question_type: 'multiple_choice',
  topic: 'General',
  difficulty: 'Easy',
  marks: '1',
  question: '',
  options: ['', '', '', ''],
  correctAnswer: '0',
  acceptedAnswersText: '',
  explanation: '',
};

function toDateTimeLocal(dbValue) {
  if (!dbValue) return '';
  const d = new Date(dbValue.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function parseInstructionsArray(instructionsJson) {
  if (!instructionsJson) return '';
  try {
    const arr = JSON.parse(instructionsJson);
    return Array.isArray(arr) ? arr.join('\n') : '';
  } catch {
    return '';
  }
}

export default function AdminQuizzes() {
  const [quizzes, setQuizzes] = useState([]);
  const [loading, setLoading] = useState(true);
  const [searchTerm, setSearchTerm] = useState('');
  const [semesterFilter, setSemesterFilter] = useState('all');

  // Create / Edit Exam Config Dialog
  const [isQuizModalOpen, setIsQuizModalOpen] = useState(false);
  const [editingQuizId, setEditingQuizId] = useState(null);
  const [quizForm, setQuizForm] = useState(INITIAL_QUIZ_FORM);
  const [savingQuiz, setSavingQuiz] = useState(false);

  // Delete Quiz Dialog
  const [deletingQuiz, setDeletingQuiz] = useState(null);

  // Question Manager Dialog
  const [managingQuiz, setManagingQuiz] = useState(null);
  const [questions, setQuestions] = useState([]);
  const [loadingQuestions, setLoadingQuestions] = useState(false);
  const [qTypeFilter, setQTypeFilter] = useState('all');
  const [isQEditorOpen, setIsQEditorOpen] = useState(false);
  const [editingQuestionId, setEditingQuestionId] = useState(null);
  const [qForm, setQForm] = useState(INITIAL_QUESTION_FORM);
  const [savingQuestion, setSavingQuestion] = useState(false);

  const fetchQuizzes = useCallback(async () => {
    setLoading(true);
    try {
      const res = await quizAPI.getAll();
      setQuizzes(res.data?.data || []);
    } catch (error) {
      console.error('Failed to load quizzes:', error);
      toast.error('Failed to load examinations.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchQuizzes();
  }, [fetchQuizzes]);

  const filteredQuizzes = useMemo(() => {
    return quizzes.filter((q) => {
      const matchesSearch =
        !searchTerm.trim() ||
        q.title?.toLowerCase().includes(searchTerm.toLowerCase()) ||
        q.subject?.toLowerCase().includes(searchTerm.toLowerCase());
      const matchesSem =
        semesterFilter === 'all' || String(q.semester) === semesterFilter;
      return matchesSearch && matchesSem;
    });
  }, [quizzes, searchTerm, semesterFilter]);

  const stats = useMemo(() => {
    const total = quizzes.length;
    const totalQuestions = quizzes.reduce((sum, q) => sum + Number(q.question_count || 0), 0);
    const allSemesterCount = quizzes.filter((q) => Number(q.semester) === 0).length;
    const guidelinesEnabled = quizzes.filter((q) => q.require_guidelines !== 0).length;
    return { total, totalQuestions, allSemesterCount, guidelinesEnabled };
  }, [quizzes]);

  const openCreateModal = () => {
    setEditingQuizId(null);
    setQuizForm(INITIAL_QUIZ_FORM);
    setIsQuizModalOpen(true);
  };

  const openEditModal = (quiz) => {
    setEditingQuizId(quiz.id);
    setQuizForm({
      title: quiz.title || '',
      description: quiz.description || '',
      subject: quiz.subject || 'General',
      difficulty: quiz.difficulty || 'Mixed',
      semester: String(quiz.semester ?? '1'),
      duration: String(quiz.duration_minutes ?? 30),
      maxMarks: String(quiz.total_marks ?? 30),
      negativeMarking: String(quiz.negative_marking ?? 0),
      easyPercentage: String(quiz.easy_percentage ?? 50),
      moderatePercentage: String(quiz.moderate_percentage ?? 50),
      randomizeQuestions: Boolean(Number(quiz.randomize_questions)),
      randomizeOptions: Boolean(Number(quiz.randomize_options)),
      requireGuidelines: quiz.require_guidelines === undefined ? true : Boolean(Number(quiz.require_guidelines)),
      instructionsText: parseInstructionsArray(quiz.instructions_json),
      scheduledAt: toDateTimeLocal(quiz.scheduled_at),
    });
    setIsQuizModalOpen(true);
  };

  const handleSaveQuiz = async (e) => {
    e.preventDefault();
    const titleTrimmed = quizForm.title.trim();
    if (!titleTrimmed) {
      toast.error('Examination title is required.');
      return;
    }

    const easyPct = Number(quizForm.easyPercentage) || 0;
    const modPct = Number(quizForm.moderatePercentage) || 0;
    if (easyPct + modPct > 100 || easyPct < 0 || modPct < 0) {
      toast.error('Easy % + Moderate % must be between 0 and 100.');
      return;
    }

    const payload = {
      title: titleTrimmed,
      description: quizForm.description.trim(),
      subject: quizForm.subject.trim() || 'General',
      difficulty: quizForm.difficulty || 'Mixed',
      semester: Number(quizForm.semester),
      duration: Math.max(1, Number(quizForm.duration) || 30),
      maxMarks: Math.max(1, Number(quizForm.maxMarks) || 10),
      negativeMarking: Math.max(0, Number(quizForm.negativeMarking) || 0),
      easyPercentage: easyPct,
      moderatePercentage: modPct,
      randomizeQuestions: quizForm.randomizeQuestions,
      randomizeOptions: quizForm.randomizeOptions,
      requireGuidelines: quizForm.requireGuidelines,
      instructions: quizForm.instructionsText
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean),
      scheduledAt: quizForm.scheduledAt || null,
    };

    setSavingQuiz(true);
    try {
      if (editingQuizId) {
        await quizAPI.update(editingQuizId, payload);
        toast.success('Examination configuration updated.');
      } else {
        await quizAPI.create(payload);
        toast.success('Examination created successfully.');
      }
      setIsQuizModalOpen(false);
      await fetchQuizzes();
    } catch (error) {
      const msg = error?.response?.data?.message || 'Failed to save examination.';
      toast.error(msg);
    } finally {
      setSavingQuiz(false);
    }
  };

  const handleConfirmDeleteQuiz = async () => {
    if (!deletingQuiz) return;
    try {
      await quizAPI.delete(deletingQuiz.id);
      toast.success(`Deleted "${deletingQuiz.title}"`);
      setDeletingQuiz(null);
      await fetchQuizzes();
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to delete examination.');
    }
  };

  // Question Manager Handlers
  const openQuestionManager = async (quiz) => {
    setManagingQuiz(quiz);
    setQTypeFilter('all');
    setLoadingQuestions(true);
    try {
      const res = await quizAPI.getQuestions(quiz.id);
      setQuestions(res.data?.data || []);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to load questions.');
      setQuestions([]);
    } finally {
      setLoadingQuestions(false);
    }
  };

  const refreshManagedQuestions = async (quizId) => {
    const res = await quizAPI.getQuestions(quizId);
    setQuestions(res.data?.data || []);
    await fetchQuizzes();
  };

  const openAddQuestion = () => {
    setEditingQuestionId(null);
    setQForm(INITIAL_QUESTION_FORM);
    setIsQEditorOpen(true);
  };

  const openEditQuestion = (q) => {
    const qType = q.question_type || 'multiple_choice';
    const rawOpts = Array.isArray(q.options) ? q.options : [];
    const normalizedOpts =
      qType === 'true_false'
        ? ['True', 'False']
        : qType === 'fill_in_blank' || qType === 'short_answer'
          ? []
          : [
              rawOpts[0] || '',
              rawOpts[1] || '',
              rawOpts[2] || '',
              rawOpts[3] || '',
            ];

    setEditingQuestionId(q.id);
    setQForm({
      question_type: qType,
      topic: q.topic || 'General',
      difficulty: q.difficulty || 'Easy',
      marks: String(q.marks ?? 1),
      question: q.question || '',
      options: normalizedOpts,
      correctAnswer: String(q.correctAnswer ?? '0'),
      acceptedAnswersText: Array.isArray(q.acceptedAnswers) ? q.acceptedAnswers.join(', ') : '',
      explanation: q.explanation || '',
    });
    setIsQEditorOpen(true);
  };

  const handleQuestionTypeChange = (nextType) => {
    if (nextType === 'true_false') {
      setQForm((prev) => ({
        ...prev,
        question_type: nextType,
        options: ['True', 'False'],
        correctAnswer: prev.correctAnswer === '1' ? '1' : '0',
      }));
    } else if (nextType === 'fill_in_blank' || nextType === 'short_answer') {
      setQForm((prev) => ({
        ...prev,
        question_type: nextType,
        options: [],
        correctAnswer: prev.correctAnswer && !['0', '1', '2', '3'].includes(prev.correctAnswer)
          ? prev.correctAnswer
          : '',
      }));
    } else {
      setQForm((prev) => ({
        ...prev,
        question_type: nextType,
        options: prev.options?.length >= 4 ? prev.options : ['', '', '', ''],
        correctAnswer: ['0', '1', '2', '3'].includes(String(prev.correctAnswer))
          ? String(prev.correctAnswer)
          : '0',
      }));
    }
  };

  const handleSaveQuestion = async (e) => {
    e.preventDefault();
    if (!managingQuiz) return;
    if (!qForm.question.trim()) {
      toast.error('Question prompt is required.');
      return;
    }

    const isTextType = qForm.question_type === 'fill_in_blank' || qForm.question_type === 'short_answer';
    const optionsToSave =
      qForm.question_type === 'true_false'
        ? ['True', 'False']
        : isTextType
          ? []
          : qForm.options.map((o) => o.trim());

    if (!isTextType && optionsToSave.some((o) => !o)) {
      toast.error('All options must be filled in.');
      return;
    }
    if (isTextType && !String(qForm.correctAnswer).trim()) {
      toast.error('Verified correct text answer is required.');
      return;
    }

    const acceptedList = isTextType
      ? qForm.acceptedAnswersText
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean)
      : null;

    if (isTextType && acceptedList && !acceptedList.includes(String(qForm.correctAnswer).trim())) {
      acceptedList.unshift(String(qForm.correctAnswer).trim());
    }

    const payload = {
      question: qForm.question.trim(),
      question_type: qForm.question_type,
      options: optionsToSave,
      correctAnswer: isTextType ? String(qForm.correctAnswer).trim() : String(qForm.correctAnswer),
      marks: Math.max(1, Number(qForm.marks) || 1),
      topic: qForm.topic.trim() || 'General',
      difficulty: qForm.difficulty || 'Easy',
      explanation: qForm.explanation.trim(),
      acceptedAnswers: acceptedList,
    };

    setSavingQuestion(true);
    try {
      if (editingQuestionId) {
        await quizAPI.updateQuestion(managingQuiz.id, editingQuestionId, payload);
        toast.success('Question updated.');
      } else {
        await quizAPI.addQuestion(managingQuiz.id, payload);
        toast.success('Question added.');
      }
      setIsQEditorOpen(false);
      await refreshManagedQuestions(managingQuiz.id);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to save question.');
    } finally {
      setSavingQuestion(false);
    }
  };

  const handleDeleteQuestion = async (qid) => {
    if (!managingQuiz) return;
    try {
      await quizAPI.deleteQuestion(managingQuiz.id, qid);
      toast.success('Question removed.');
      await refreshManagedQuestions(managingQuiz.id);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Failed to delete question.');
    }
  };

  const displayedQuestions = useMemo(() => {
    if (qTypeFilter === 'all') return questions;
    return questions.filter((q) => (q.question_type || 'multiple_choice') === qTypeFilter);
  }, [questions, qTypeFilter]);

  return (
    <div className="space-y-6 animate-fade-in">
      <PageHeader
        title="Examinations & Quizzes"
        description="Configure examination rules, guidelines, randomization, negative marking, and question banks across semesters."
        action={
          <Button onClick={openCreateModal} className="gap-2">
            <Plus className="w-4 h-4" />
            Create Examination
          </Button>
        }
      />

      {/* Top Metrics */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard title="Total Examinations" value={stats.total} icon={ClipboardCheck} variant="primary" />
        <StatCard title="Total Bank Questions" value={stats.totalQuestions} icon={HelpCircle} variant="accent" />
        <StatCard title="All-Semester Exams" value={stats.allSemesterCount} icon={BookOpen} variant="success" />
        <StatCard title="Guidelines Enforced" value={stats.guidelinesEnabled} icon={ShieldCheck} variant="warning" />
      </div>

      {/* Filters */}
      <div className="flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1 max-w-md">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Search by examination title or subject..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="pl-9"
          />
        </div>
        <Select value={semesterFilter} onValueChange={setSemesterFilter}>
          <SelectTrigger className="w-full sm:w-52">
            <SelectValue placeholder="Filter by semester" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All Semesters (Filter Off)</SelectItem>
            <SelectItem value="0">All Semesters (Global)</SelectItem>
            {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
              <SelectItem key={s} value={String(s)}>
                Semester {s}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      {/* Quiz Grid */}
      {loading ? (
        <div className="flex justify-center py-12">
          <Loader2 className="w-8 h-8 animate-spin text-primary" />
        </div>
      ) : filteredQuizzes.length === 0 ? (
        <EmptyState
          icon={ClipboardCheck}
          title="No examinations found"
          description="Create an examination or adjust your search and semester filters."
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
          {filteredQuizzes.map((quiz) => {
            const neg = Number(quiz.negative_marking || 0);
            const semLabel = Number(quiz.semester) === 0 ? 'All Semesters' : `Semester ${quiz.semester}`;
            return (
              <Card key={quiz.id} className="flex flex-col justify-between border-border hover:shadow-md transition-shadow">
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div className="flex flex-wrap items-center gap-1.5">
                      <Badge variant="outline" className="text-xs">
                        {quiz.subject || 'General'}
                      </Badge>
                      <Badge variant="secondary" className="text-xs">
                        {semLabel}
                      </Badge>
                    </div>
                    {quiz.difficulty && (
                      <Badge variant="outline" className="text-xs">
                        {quiz.difficulty}
                      </Badge>
                    )}
                  </div>
                  <CardTitle className="text-lg">{quiz.title}</CardTitle>
                  <CardDescription className="line-clamp-2">
                    {quiz.description || 'No description provided.'}
                  </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                  <div className="grid grid-cols-2 gap-2.5 text-xs text-muted-foreground rounded-lg border border-border bg-muted/20 p-3">
                    <div className="flex items-center gap-1.5">
                      <Clock className="w-3.5 h-3.5 text-primary" />
                      <span>{quiz.duration_minutes} mins</span>
                    </div>
                    <div className="flex items-center gap-1.5">
                      <Award className="w-3.5 h-3.5 text-primary" />
                      <span>{quiz.total_marks} marks</span>
                    </div>
                    <div className="flex items-center gap-1.5">
                      <HelpCircle className="w-3.5 h-3.5 text-primary" />
                      <span>{quiz.question_count ?? 0} questions</span>
                    </div>
                    <div className="flex items-center gap-1.5">
                      <ShieldCheck className="w-3.5 h-3.5 text-primary" />
                      <span>Neg: {neg > 0 ? `-${neg}` : 'None'}</span>
                    </div>
                  </div>

                  <div className="flex flex-wrap gap-1.5 text-[11px]">
                    {Boolean(Number(quiz.randomize_questions)) && (
                      <Badge variant="secondary">Shuffle Questions</Badge>
                    )}
                    {Boolean(Number(quiz.randomize_options)) && (
                      <Badge variant="secondary">Shuffle Options</Badge>
                    )}
                    {quiz.require_guidelines !== 0 && (
                      <Badge variant="secondary">Guidelines Gate</Badge>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-border/60">
                    <Button
                      variant="outline"
                      size="sm"
                      className="flex-1 gap-1.5"
                      onClick={() => openEditModal(quiz)}
                    >
                      <Settings2 className="w-3.5 h-3.5" />
                      Configure
                    </Button>
                    <Button
                      variant="default"
                      size="sm"
                      className="flex-1 gap-1.5"
                      onClick={() => openQuestionManager(quiz)}
                    >
                      <SlidersHorizontal className="w-3.5 h-3.5" />
                      Questions ({quiz.question_count ?? 0})
                    </Button>
                    <Button
                      variant="ghost"
                      size="icon"
                      className="text-destructive hover:text-destructive hover:bg-destructive/10"
                      onClick={() => setDeletingQuiz(quiz)}
                      title="Delete Examination"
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

      {/* Create / Edit Examination Configuration Modal */}
      <Dialog open={isQuizModalOpen} onOpenChange={setIsQuizModalOpen}>
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>
              {editingQuizId ? 'Edit Examination Configuration' : 'Create New Examination'}
            </DialogTitle>
            <DialogDescription>
              Duplicate titles within the same semester are prevented automatically.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSaveQuiz} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="sm:col-span-2 space-y-1.5">
                <Label htmlFor="adm-quiz-title">Examination Title *</Label>
                <Input
                  id="adm-quiz-title"
                  value={quizForm.title}
                  onChange={(e) => setQuizForm({ ...quizForm, title: e.target.value })}
                  placeholder="e.g., Chapter 6 – Creating an App"
                  required
                />
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-subject">Subject</Label>
                <Input
                  id="adm-quiz-subject"
                  value={quizForm.subject}
                  onChange={(e) => setQuizForm({ ...quizForm, subject: e.target.value })}
                  placeholder="e.g., Computer Science"
                />
              </div>

              <div className="space-y-1.5">
                <Label>Difficulty Level</Label>
                <Select
                  value={quizForm.difficulty}
                  onValueChange={(v) => setQuizForm({ ...quizForm, difficulty: v })}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {DIFFICULTY_OPTIONS.map((d) => (
                      <SelectItem key={d} value={d}>
                        {d}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-1.5">
                <Label>Target Semester</Label>
                <Select
                  value={quizForm.semester}
                  onValueChange={(v) => setQuizForm({ ...quizForm, semester: v })}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="0">All Semesters (Global)</SelectItem>
                    {[1, 2, 3, 4, 5, 6, 7, 8].map((s) => (
                      <SelectItem key={s} value={String(s)}>
                        Semester {s}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-sched">Scheduled Date &amp; Time (optional)</Label>
                <Input
                  id="adm-quiz-sched"
                  type="datetime-local"
                  value={quizForm.scheduledAt}
                  onChange={(e) => setQuizForm({ ...quizForm, scheduledAt: e.target.value })}
                />
              </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-dur">Duration (min)</Label>
                <Input
                  id="adm-quiz-dur"
                  type="number"
                  min={1}
                  value={quizForm.duration}
                  onChange={(e) => setQuizForm({ ...quizForm, duration: e.target.value })}
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-marks">Total Marks</Label>
                <Input
                  id="adm-quiz-marks"
                  type="number"
                  min={1}
                  value={quizForm.maxMarks}
                  onChange={(e) => setQuizForm({ ...quizForm, maxMarks: e.target.value })}
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-neg">Negative Mark</Label>
                <Input
                  id="adm-quiz-neg"
                  type="number"
                  step="0.25"
                  min={0}
                  value={quizForm.negativeMarking}
                  onChange={(e) => setQuizForm({ ...quizForm, negativeMarking: e.target.value })}
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-easy">Easy %</Label>
                <Input
                  id="adm-quiz-easy"
                  type="number"
                  min={0}
                  max={100}
                  value={quizForm.easyPercentage}
                  onChange={(e) => setQuizForm({ ...quizForm, easyPercentage: e.target.value })}
                />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="adm-quiz-mod">Moderate %</Label>
                <Input
                  id="adm-quiz-mod"
                  type="number"
                  min={0}
                  max={100}
                  value={quizForm.moderatePercentage}
                  onChange={(e) => setQuizForm({ ...quizForm, moderatePercentage: e.target.value })}
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="adm-quiz-desc">Description</Label>
              <Textarea
                id="adm-quiz-desc"
                rows={2}
                value={quizForm.description}
                onChange={(e) => setQuizForm({ ...quizForm, description: e.target.value })}
                placeholder="Syllabus coverage and assessment overview..."
              />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="adm-quiz-inst">Custom Guidelines (one rule per line)</Label>
              <Textarea
                id="adm-quiz-inst"
                rows={3}
                value={quizForm.instructionsText}
                onChange={(e) => setQuizForm({ ...quizForm, instructionsText: e.target.value })}
                placeholder="One instruction per line displayed on the Pre-Examination Guidelines page..."
              />
            </div>

            <Separator />

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div className="flex items-center justify-between rounded-lg border border-border p-3">
                <div>
                  <Label className="text-xs font-semibold">Guidelines Page</Label>
                  <p className="text-[11px] text-muted-foreground">Require check before start</p>
                </div>
                <Switch
                  checked={quizForm.requireGuidelines}
                  onCheckedChange={(v) => setQuizForm({ ...quizForm, requireGuidelines: v })}
                />
              </div>

              <div className="flex items-center justify-between rounded-lg border border-border p-3">
                <div>
                  <Label className="text-xs font-semibold">Randomize Order</Label>
                  <p className="text-[11px] text-muted-foreground">Shuffle question sequence</p>
                </div>
                <Switch
                  checked={quizForm.randomizeQuestions}
                  onCheckedChange={(v) => setQuizForm({ ...quizForm, randomizeQuestions: v })}
                />
              </div>

              <div className="flex items-center justify-between rounded-lg border border-border p-3">
                <div>
                  <Label className="text-xs font-semibold">Randomize Options</Label>
                  <p className="text-[11px] text-muted-foreground">Shuffle MCQ choices</p>
                </div>
                <Switch
                  checked={quizForm.randomizeOptions}
                  onCheckedChange={(v) => setQuizForm({ ...quizForm, randomizeOptions: v })}
                />
              </div>
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setIsQuizModalOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={savingQuiz}>
                {savingQuiz ? 'Saving...' : editingQuizId ? 'Save Changes' : 'Create Examination'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Delete Quiz Confirmation */}
      <AlertDialog open={Boolean(deletingQuiz)} onOpenChange={(o) => !o && setDeletingQuiz(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete Examination?</AlertDialogTitle>
            <AlertDialogDescription>
              This permanently deletes &ldquo;{deletingQuiz?.title}&rdquo;, all its questions, and student attempt records.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={handleConfirmDeleteQuiz} className="bg-destructive text-destructive-foreground hover:bg-destructive/90">
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* Question Bank Manager Modal */}
      <Dialog open={Boolean(managingQuiz)} onOpenChange={(o) => !o && setManagingQuiz(null)}>
        <DialogContent className="max-w-4xl max-h-[90vh] flex flex-col">
          <DialogHeader>
            <div className="flex flex-wrap items-center justify-between gap-2 pr-6">
              <div>
                <DialogTitle>{managingQuiz?.title} — Question Bank</DialogTitle>
                <DialogDescription>
                  {questions.length} questions configured • Subject: {managingQuiz?.subject || 'General'}
                </DialogDescription>
              </div>
              <Button size="sm" onClick={openAddQuestion} className="gap-1.5">
                <Plus className="w-4 h-4" />
                Add Question
              </Button>
            </div>
          </DialogHeader>

          <div className="flex flex-wrap items-center gap-2 py-2 border-b border-border">
            <Button
              size="sm"
              variant={qTypeFilter === 'all' ? 'default' : 'outline'}
              onClick={() => setQTypeFilter('all')}
            >
              All ({questions.length})
            </Button>
            {QUESTION_TYPE_OPTIONS.map((t) => {
              const cnt = questions.filter((q) => (q.question_type || 'multiple_choice') === t.value).length;
              if (cnt === 0) return null;
              return (
                <Button
                  key={t.value}
                  size="sm"
                  variant={qTypeFilter === t.value ? 'default' : 'outline'}
                  onClick={() => setQTypeFilter(t.value)}
                >
                  {t.label} ({cnt})
                </Button>
              );
            })}
          </div>

          <div className="flex-1 overflow-y-auto space-y-3 pr-1 py-2">
            {loadingQuestions ? (
              <div className="flex justify-center py-10">
                <Loader2 className="w-6 h-6 animate-spin text-primary" />
              </div>
            ) : displayedQuestions.length === 0 ? (
              <p className="text-sm text-muted-foreground text-center py-10">
                No questions found for this filter.
              </p>
            ) : (
              displayedQuestions.map((q, idx) => (
                <div key={q.id} className="rounded-lg border border-border bg-card p-4 space-y-2">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-1.5">
                      <Badge variant="outline">Q{idx + 1}</Badge>
                      <Badge variant="secondary">{q.question_type || 'multiple_choice'}</Badge>
                      <Badge variant="outline">{q.topic || 'General'}</Badge>
                      <Badge variant="outline">{q.difficulty || 'Easy'}</Badge>
                      <Badge variant="outline">{q.marks} mk</Badge>
                    </div>
                    <div className="flex items-center gap-1">
                      <Button variant="ghost" size="icon" onClick={() => openEditQuestion(q)}>
                        <Edit2 className="w-4 h-4" />
                      </Button>
                      <Button
                        variant="ghost"
                        size="icon"
                        className="text-destructive hover:text-destructive"
                        onClick={() => handleDeleteQuestion(q.id)}
                      >
                        <Trash2 className="w-4 h-4" />
                      </Button>
                    </div>
                  </div>
                  <p className="text-sm font-medium whitespace-pre-line">{q.question}</p>
                  {Array.isArray(q.options) && q.options.length > 0 ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs">
                      {q.options.map((opt, oi) => (
                        <div
                          key={oi}
                          className={`px-2.5 py-1.5 rounded border ${
                            String(oi) === String(q.correctAnswer)
                              ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 font-medium'
                              : 'border-border bg-muted/30 text-muted-foreground'
                          }`}
                        >
                          {String.fromCharCode(65 + oi)}. {opt}
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="text-xs text-emerald-700 dark:text-emerald-400 font-medium">
                      Verified Answer: {q.correctAnswer}
                    </p>
                  )}
                  {q.explanation && (
                    <p className="text-xs text-muted-foreground">
                      <span className="font-semibold text-foreground">Explanation: </span>
                      {q.explanation}
                    </p>
                  )}
                </div>
              ))
            )}
          </div>
        </DialogContent>
      </Dialog>

      {/* Add / Edit Single Question Dialog */}
      <Dialog open={isQEditorOpen} onOpenChange={setIsQEditorOpen}>
        <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingQuestionId ? 'Edit Question' : 'Add Question'}</DialogTitle>
            <DialogDescription>
              Configure question type, topic, difficulty, verified answer, and explanation.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSaveQuestion} className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>Question Type</Label>
                <Select value={qForm.question_type} onValueChange={handleQuestionTypeChange}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {QUESTION_TYPE_OPTIONS.map((t) => (
                      <SelectItem key={t.value} value={t.value}>
                        {t.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label>Difficulty</Label>
                <Select
                  value={qForm.difficulty}
                  onValueChange={(v) => setQForm({ ...qForm, difficulty: v })}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="Easy">Easy</SelectItem>
                    <SelectItem value="Moderate">Moderate</SelectItem>
                    <SelectItem value="Hard">Hard</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label>Topic</Label>
                <Input
                  value={qForm.topic}
                  onChange={(e) => setQForm({ ...qForm, topic: e.target.value })}
                  placeholder="e.g., UI Control Blocks"
                />
              </div>
              <div className="space-y-1.5">
                <Label>Marks</Label>
                <Input
                  type="number"
                  min={1}
                  value={qForm.marks}
                  onChange={(e) => setQForm({ ...qForm, marks: e.target.value })}
                />
              </div>
            </div>

            <div className="space-y-1.5">
              <Label>Question Prompt *</Label>
              <Textarea
                rows={3}
                value={qForm.question}
                onChange={(e) => setQForm({ ...qForm, question: e.target.value })}
                required
              />
            </div>

            {qForm.question_type === 'fill_in_blank' || qForm.question_type === 'short_answer' ? (
              <div className="space-y-3">
                <div className="space-y-1.5">
                  <Label>Verified Correct Answer *</Label>
                  <Input
                    value={qForm.correctAnswer}
                    onChange={(e) => setQForm({ ...qForm, correctAnswer: e.target.value })}
                    placeholder="Exact expected answer"
                    required
                  />
                </div>
                <div className="space-y-1.5">
                  <Label>Alternative Accepted Answers (comma-separated, optional)</Label>
                  <Input
                    value={qForm.acceptedAnswersText}
                    onChange={(e) => setQForm({ ...qForm, acceptedAnswersText: e.target.value })}
                    placeholder="e.g., onEvent, onEvent()"
                  />
                </div>
              </div>
            ) : (
              <div className="space-y-2.5">
                <Label>Options (select the correct option)</Label>
                {(qForm.options || []).map((opt, idx) => (
                  <div key={idx} className="flex items-center gap-2">
                    <input
                      type="radio"
                      name="adm-correct-opt"
                      checked={String(qForm.correctAnswer) === String(idx)}
                      onChange={() => setQForm({ ...qForm, correctAnswer: String(idx) })}
                    />
                    <Input
                      value={opt}
                      disabled={qForm.question_type === 'true_false'}
                      onChange={(e) => {
                        const next = [...qForm.options];
                        next[idx] = e.target.value;
                        setQForm({ ...qForm, options: next });
                      }}
                      placeholder={`Option ${String.fromCharCode(65 + idx)}`}
                      required
                    />
                  </div>
                ))}
              </div>
            )}

            <div className="space-y-1.5">
              <Label>Explanation (shown after submission)</Label>
              <Textarea
                rows={2}
                value={qForm.explanation}
                onChange={(e) => setQForm({ ...qForm, explanation: e.target.value })}
                placeholder="Explain why the verified answer is correct..."
              />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setIsQEditorOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={savingQuestion}>
                {savingQuestion ? 'Saving...' : editingQuestionId ? 'Update Question' : 'Add Question'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
