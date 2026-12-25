import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '@/contexts/AuthContext';
import { quizAPI } from '@/services/api';
import ExamGuidelines from '@/components/exam/ExamGuidelines';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { StatCard } from '@/components/ui/stat-card';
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
import { toast } from 'sonner';
import {
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  Award,
  BarChart3,
  BookOpen,
  CheckCircle2,
  Clock,
  Eraser,
  FileText,
  HelpCircle,
  Loader2,
  Save,
  Send,
  ShieldAlert,
  Sparkles,
  Target,
  XCircle,
} from 'lucide-react';

const QUESTION_TYPE_LABELS = {
  multiple_choice: 'Multiple Choice',
  true_false: 'True or False',
  fill_in_blank: 'Fill in the Blanks',
  assertion_reasoning: 'Assertion & Reasoning',
  competency_based: 'Competency Based',
  short_answer: 'Short Answer',
};

const DIFFICULTY_STYLES = {
  Easy: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/30',
  Moderate: 'bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-500/30',
  Hard: 'bg-destructive/10 text-destructive border-destructive/30',
};

function formatTime(seconds) {
  const safe = Math.max(0, Math.floor(seconds));
  const hrs = Math.floor(safe / 3600);
  const mins = Math.floor((safe % 3600) / 60);
  const secs = safe % 60;
  if (hrs > 0) {
    return `${hrs}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  }
  return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

function isAnswerProvided(val) {
  if (val === null || val === undefined) return false;
  if (typeof val === 'number') return !Number.isNaN(val);
  return String(val).trim().length > 0;
}

export default function TakeQuiz() {
  const { quizId } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();

  // Phase: 'loading' | 'guidelines' | 'exam' | 'result' | 'error'
  const [phase, setPhase] = useState('loading');
  const [errorMessage, setErrorMessage] = useState('');

  // Guidelines & Start metadata
  const [guidelinesData, setGuidelinesData] = useState(null);
  const [isStarting, setIsStarting] = useState(false);

  // Active exam state
  const [quizMeta, setQuizMeta] = useState(null);
  const [questions, setQuestions] = useState([]);
  const [currentIdx, setCurrentIdx] = useState(0);
  const [answers, setAnswers] = useState({});
  const [timeLeft, setTimeLeft] = useState(0);
  const [saveState, setSaveState] = useState('idle'); // 'idle' | 'saving' | 'saved' | 'error'
  const [showConfirmSubmit, setShowConfirmSubmit] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Completed result state
  const [resultData, setResultData] = useState(null);
  const [reviewFilter, setReviewFilter] = useState('all'); // 'all' | 'incorrect' | 'correct'

  // Refs for race-free auto-save, timer, and tab-switch enforcement
  const deadlineEpochRef = useRef(null);
  const serverOffsetSecRef = useRef(0);
  const answersRef = useRef({});
  const saveTimerRef = useRef(null);
  const isSubmittingRef = useRef(false);
  const hasViolatedRef = useRef(false);

  const localDraftKey = `quiz_draft_${quizId}_${user?.email || 'student'}`;

  useEffect(() => {
    answersRef.current = answers;
  }, [answers]);

  const hydrateExamSession = useCallback(
    (payload) => {
      if (!payload) return;
      if (payload.already_completed && payload.result) {
        localStorage.removeItem(localDraftKey);
        setResultData(payload.result);
        setPhase('result');
        return;
      }

      const nowSec = Math.floor(Date.now() / 1000);
      const serverNow = payload.server_now || nowSec;
      serverOffsetSecRef.current = serverNow - nowSec;

      const attempt = payload.attempt || {};
      const deadline =
        attempt.deadline_at !== null && attempt.deadline_at !== undefined
          ? Number(attempt.deadline_at)
          : serverNow + (Number(payload.quiz?.duration_minutes || 30) * 60);

      deadlineEpochRef.current = deadline;
      setTimeLeft(Math.max(0, deadline - serverNow));
      setQuizMeta(payload.quiz || null);
      setQuestions(Array.isArray(payload.questions) ? payload.questions : []);
      setCurrentIdx(0);

      // Merge server draft answers with any newer unsynced local draft backup
      let mergedDrafts = {};
      const serverDrafts =
        attempt.draft_answers && !Array.isArray(attempt.draft_answers)
          ? attempt.draft_answers
          : {};
      mergedDrafts = { ...serverDrafts };

      try {
        const localRaw = localStorage.getItem(localDraftKey);
        if (localRaw) {
          const parsedLocal = JSON.parse(localRaw);
          if (parsedLocal && typeof parsedLocal === 'object' && !Array.isArray(parsedLocal)) {
            mergedDrafts = { ...mergedDrafts, ...parsedLocal };
          }
        }
      } catch {
        // Ignore corrupt local backup
      }

      setAnswers(mergedDrafts);
      answersRef.current = mergedDrafts;
      setSaveState(Object.keys(mergedDrafts).length > 0 ? 'saved' : 'idle');
      setPhase('exam');
    },
    [localDraftKey]
  );

  // Initial load: fetch guidelines first so timer NEVER starts before Start Examination
  useEffect(() => {
    let active = true;
    const load = async () => {
      setPhase('loading');
      setErrorMessage('');
      try {
        const res = await quizAPI.getGuidelines(quizId);
        if (!active) return;
        const gData = res.data?.data;
        if (!gData) {
          throw new Error('Quiz not found');
        }
        setGuidelinesData(gData);

        const existingStatus = gData.existing_attempt?.status;
        if (existingStatus && existingStatus !== 'in_progress') {
          const rRes = await quizAPI.getResult(quizId);
          if (!active) return;
          setResultData(rRes.data?.data);
          setPhase('result');
          return;
        }

        // If already in_progress (page refresh mid-exam), resume without resetting elapsed timer
        if (existingStatus === 'in_progress') {
          const sRes = await quizAPI.startAttempt(quizId, { guidelines_accepted: true });
          if (!active) return;
          hydrateExamSession(sRes.data?.data);
          return;
        }

        // Fresh attempt: present mandatory Pre-Examination Guidelines page
        setPhase('guidelines');
      } catch (err) {
        if (!active) return;
        const msg = err?.response?.data?.message || err?.message || 'Unable to load examination.';
        setErrorMessage(msg);
        setPhase('error');
      }
    };

    load();
    return () => {
      active = false;
      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
    };
  }, [quizId, hydrateExamSession]);

  const handleStartExam = async () => {
    setIsStarting(true);
    try {
      const res = await quizAPI.startAttempt(quizId, { guidelines_accepted: true });
      const payload = res.data?.data;
      if (!payload) {
        throw new Error('Failed to start examination session');
      }
      hydrateExamSession(payload);
    } catch (err) {
      toast.error(err?.response?.data?.message || 'Could not start the examination.');
    } finally {
      setIsStarting(false);
    }
  };

  const executeSubmit = useCallback(
    async ({ timedOut = false, violationReason = null } = {}) => {
      if (isSubmittingRef.current) return;
      isSubmittingRef.current = true;
      setIsSubmitting(true);
      setShowConfirmSubmit(false);

      if (saveTimerRef.current) {
        clearTimeout(saveTimerRef.current);
      }

      try {
        const res = await quizAPI.submitAttempt(quizId, {
          answers: answersRef.current,
          timed_out: timedOut,
          violation_reason: violationReason,
        });
        localStorage.removeItem(localDraftKey);
        const resultPayload = res.data?.data?.result;
        if (resultPayload) {
          setResultData(resultPayload);
          setPhase('result');
        } else {
          const rRes = await quizAPI.getResult(quizId);
          setResultData(rRes.data?.data);
          setPhase('result');
        }

        if (violationReason) {
          toast.error('Tab switch or focus loss detected. Your examination has been submitted automatically.');
        } else if (timedOut) {
          toast.warning('Time expired! Your examination has been submitted automatically.');
        } else {
          toast.success('Examination submitted successfully!');
        }
      } catch (err) {
        isSubmittingRef.current = false;
        toast.error(err?.response?.data?.message || 'Failed to submit examination. Please try again.');
      } finally {
        setIsSubmitting(false);
      }
    },
    [quizId, localDraftKey]
  );

  // Live countdown timer while in active exam
  useEffect(() => {
    if (phase !== 'exam' || deadlineEpochRef.current === null) return;

    const tick = () => {
      const approxServerNow = Math.floor(Date.now() / 1000) + serverOffsetSecRef.current;
      const remaining = Math.max(0, deadlineEpochRef.current - approxServerNow);
      setTimeLeft(remaining);
      if (remaining <= 0 && !isSubmittingRef.current) {
        executeSubmit({ timedOut: true });
      }
    };

    tick();
    const interval = setInterval(tick, 1000);
    return () => clearInterval(interval);
  }, [phase, executeSubmit]);

  // Existing exam tab-switch / focus-loss auto-submit policy (active ONLY during 'exam' phase)
  useEffect(() => {
    if (phase !== 'exam') return;

    const triggerViolation = (reason) => {
      if (hasViolatedRef.current || isSubmittingRef.current) return;
      hasViolatedRef.current = true;
      executeSubmit({ violationReason: reason });
    };

    const handleVisibilityChange = () => {
      if (document.hidden) {
        triggerViolation('tab_hidden');
      }
    };

    const handleWindowBlur = () => {
      triggerViolation('window_blur');
    };

    const handleBeforeUnload = (e) => {
      if (!isSubmittingRef.current) {
        e.preventDefault();
        e.returnValue = '';
      }
    };

    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('blur', handleWindowBlur);
    window.addEventListener('beforeunload', handleBeforeUnload);

    return () => {
      document.removeEventListener('visibilitychange', handleVisibilityChange);
      window.removeEventListener('blur', handleWindowBlur);
      window.removeEventListener('beforeunload', handleBeforeUnload);
    };
  }, [phase, executeSubmit]);

  // Debounced auto-save when answers change
  const scheduleAutoSave = useCallback(
    (nextAnswers) => {
      try {
        localStorage.setItem(localDraftKey, JSON.stringify(nextAnswers));
      } catch {
        // Ignore storage quota errors
      }

      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
      setSaveState('saving');

      saveTimerRef.current = setTimeout(async () => {
        try {
          await quizAPI.saveDraft(quizId, { answers: nextAnswers });
          setSaveState('saved');
        } catch {
          setSaveState('error');
        }
      }, 450);
    },
    [quizId, localDraftKey]
  );

  const handleAnswerChange = (questionId, value) => {
    const key = `q_${questionId}`;
    const next = { ...answers, [key]: value };
    setAnswers(next);
    answersRef.current = next;
    scheduleAutoSave(next);
  };

  const handleClearAnswer = (questionId) => {
    const key = `q_${questionId}`;
    const next = { ...answers };
    delete next[key];
    setAnswers(next);
    answersRef.current = next;
    scheduleAutoSave(next);
  };

  const answeredCount = useMemo(() => {
    return questions.filter((q) => isAnswerProvided(answers[`q_${q.id}`])).length;
  }, [questions, answers]);

  const progressPercentage = questions.length > 0
    ? Math.round((answeredCount / questions.length) * 100)
    : 0;

  // 1. Loading Screen
  if (phase === 'loading') {
    return (
      <div className="flex flex-col items-center justify-center min-h-[55vh] gap-3">
        <Loader2 className="w-8 h-8 animate-spin text-primary" />
        <p className="text-sm text-muted-foreground">Loading examination details...</p>
      </div>
    );
  }

  // 2. Error Screen
  if (phase === 'error') {
    return (
      <div className="max-w-xl mx-auto py-12">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-destructive">
              <AlertTriangle className="w-5 h-5" />
              Unable to Open Examination
            </CardTitle>
            <CardDescription>{errorMessage}</CardDescription>
          </CardHeader>
          <CardContent>
            <Button onClick={() => navigate('/student/quizzes')} className="gap-2">
              <ArrowLeft className="w-4 h-4" />
              Back to Quizzes
            </Button>
          </CardContent>
        </Card>
      </div>
    );
  }

  // 3. Dedicated Pre-Examination Guidelines Page
  if (phase === 'guidelines' && guidelinesData) {
    return (
      <ExamGuidelines
        exam={{
          title: guidelinesData.title,
          subject: guidelinesData.subject || 'General',
          description: guidelinesData.description,
          totalQuestions: guidelinesData.question_count,
          maxMarks: guidelinesData.total_marks,
          durationMinutes: guidelinesData.duration_minutes,
          difficulty: guidelinesData.difficulty,
          negativeMarking: guidelinesData.negative_marking,
          easyPercentage: guidelinesData.easy_percentage,
          moderatePercentage: guidelinesData.moderate_percentage,
          questionTypeBreakdown: guidelinesData.question_type_breakdown || [],
          randomizeQuestions: guidelinesData.randomize_questions,
          randomizeOptions: guidelinesData.randomize_options,
          customInstructions: guidelinesData.custom_instructions || [],
          tabSwitchPolicy:
            'Switching browser tabs or losing window focus during an active quiz automatically submits your examination.',
        }}
        onStart={handleStartExam}
        onBack={() => navigate('/student/quizzes')}
        isStarting={isStarting}
        backLabel="Back to Quizzes"
      />
    );
  }

  // 4. Comprehensive Post-Submission Results View
  if (phase === 'result' && resultData) {
    const summary = resultData.summary || {};
    const qMeta = resultData.quiz || {};
    const topicBreakdown = Array.isArray(resultData.topic_breakdown) ? resultData.topic_breakdown : [];
    const reviewItems = Array.isArray(resultData.questions) ? resultData.questions : [];
    const attemptStatus = resultData.attempt?.status || 'submitted';

    const filteredReview = reviewItems.filter((item) => {
      if (reviewFilter === 'incorrect') return !item.is_correct;
      if (reviewFilter === 'correct') return item.is_correct;
      return true;
    });

    return (
      <div className="max-w-5xl mx-auto space-y-6 animate-fade-in pb-12">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Button variant="ghost" onClick={() => navigate('/student/quizzes')} className="gap-2">
            <ArrowLeft className="w-4 h-4" />
            Back to Quizzes
          </Button>
          <div className="flex items-center gap-2">
            <Badge variant="outline">{qMeta.subject || 'General'}</Badge>
            {qMeta.difficulty && <Badge variant="secondary">{qMeta.difficulty}</Badge>}
            {attemptStatus === 'timed_out' && (
              <Badge variant="outline" className="border-amber-500/40 text-amber-700 dark:text-amber-400">
                Auto-Submitted (Time Expired)
              </Badge>
            )}
            {attemptStatus === 'tab_switch_submitted' && (
              <Badge variant="destructive">
                Auto-Submitted (Tab Switch)
              </Badge>
            )}
          </div>
        </div>

        {/* Summary Banner */}
        <Card className="border-border shadow-card">
          <CardHeader className="pb-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
              <div>
                <CardTitle className="text-2xl sm:text-3xl font-bold">
                  {qMeta.title} — Results
                </CardTitle>
                <CardDescription className="mt-1">
                  Detailed performance report, topic-wise breakdown, and answer explanations.
                </CardDescription>
              </div>
              <Badge
                className={
                  summary.percentage >= 75
                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-500/30 text-sm px-3 py-1'
                    : summary.percentage >= 50
                      ? 'bg-amber-500/15 text-amber-700 dark:text-amber-400 border-amber-500/30 text-sm px-3 py-1'
                      : 'bg-destructive/15 text-destructive border-destructive/30 text-sm px-3 py-1'
                }
              >
                {summary.percentage >= 75 ? 'Excellent Performance' : summary.percentage >= 50 ? 'Good Effort' : 'Needs Practice'}
              </Badge>
            </div>
          </CardHeader>
          <CardContent className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <StatCard
              title="Marks Obtained"
              value={`${summary.score ?? 0} / ${summary.max_marks ?? 0}`}
              icon={Award}
              variant="primary"
            />
            <StatCard
              title="Percentage"
              value={`${summary.percentage ?? 0}%`}
              icon={Target}
              variant="success"
            />
            <StatCard
              title="Accuracy"
              value={`${summary.accuracy ?? 0}%`}
              icon={Sparkles}
              variant="accent"
            />
            <div className="rounded-xl border border-border bg-card p-4 flex flex-col justify-between">
              <p className="text-xs font-medium text-muted-foreground">Question Outcome</p>
              <div className="flex flex-wrap items-center gap-2 mt-2 text-xs font-semibold">
                <span className="text-emerald-600 dark:text-emerald-400">
                  {summary.correct_count ?? 0} Correct
                </span>
                <span className="text-muted-foreground">•</span>
                <span className="text-destructive">
                  {summary.incorrect_count ?? 0} Incorrect
                </span>
                {Number(summary.unanswered_count) > 0 && (
                  <>
                    <span className="text-muted-foreground">•</span>
                    <span className="text-amber-600 dark:text-amber-400">
                      {summary.unanswered_count} Unanswered
                    </span>
                  </>
                )}
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Topic-Wise Performance Breakdown */}
        {topicBreakdown.length > 0 && (
          <Card className="border-border shadow-card">
            <CardHeader>
              <CardTitle className="text-lg flex items-center gap-2">
                <BarChart3 className="w-5 h-5 text-primary" />
                Topic-Wise Performance
              </CardTitle>
              <CardDescription>
                Accuracy and marks earned across each syllabus topic tested.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              {topicBreakdown.map((t) => (
                <div key={t.topic} className="space-y-1.5">
                  <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span className="font-medium">{t.topic}</span>
                    <div className="flex items-center gap-3 text-xs text-muted-foreground">
                      <span>
                        {t.correct_questions}/{t.total_questions} correct
                      </span>
                      <span className="font-semibold text-foreground">
                        {t.earned_marks}/{t.max_marks} marks ({t.percentage}%)
                      </span>
                    </div>
                  </div>
                  <Progress value={t.percentage} className="h-2" />
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        {/* Question-by-Question Review & Explanations */}
        <Card className="border-border shadow-card">
          <CardHeader>
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <CardTitle className="text-lg flex items-center gap-2">
                  <FileText className="w-5 h-5 text-primary" />
                  Answer Review &amp; Explanations
                </CardTitle>
                <CardDescription>
                  Review your answers alongside verified answers and explanations.
                </CardDescription>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <Button
                  size="sm"
                  variant={reviewFilter === 'all' ? 'default' : 'outline'}
                  onClick={() => setReviewFilter('all')}
                >
                  All ({reviewItems.length})
                </Button>
                <Button
                  size="sm"
                  variant={reviewFilter === 'incorrect' ? 'default' : 'outline'}
                  onClick={() => setReviewFilter('incorrect')}
                >
                  Incorrect &amp; Unanswered ({reviewItems.filter((q) => !q.is_correct).length})
                </Button>
                <Button
                  size="sm"
                  variant={reviewFilter === 'correct' ? 'default' : 'outline'}
                  onClick={() => setReviewFilter('correct')}
                >
                  Correct ({reviewItems.filter((q) => q.is_correct).length})
                </Button>
              </div>
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            {filteredReview.length === 0 ? (
              <p className="text-sm text-muted-foreground py-6 text-center">
                No questions match the selected filter.
              </p>
            ) : (
              filteredReview.map((item, idx) => (
                <div
                  key={item.question_id}
                  className={`rounded-xl border p-4 sm:p-5 space-y-3 ${
                    item.is_correct
                      ? 'border-emerald-500/30 bg-emerald-500/5'
                      : item.is_unanswered
                        ? 'border-amber-500/30 bg-amber-500/5'
                        : 'border-destructive/30 bg-destructive/5'
                  }`}
                >
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <Badge variant="outline" className="font-semibold">
                        Q{reviewItems.findIndex((x) => x.question_id === item.question_id) + 1 || idx + 1}
                      </Badge>
                      <Badge variant="secondary">
                        {QUESTION_TYPE_LABELS[item.question_type] || item.question_type}
                      </Badge>
                      <Badge variant="outline">{item.topic}</Badge>
                      {item.difficulty && (
                        <Badge variant="outline" className={DIFFICULTY_STYLES[item.difficulty] || ''}>
                          {item.difficulty}
                        </Badge>
                      )}
                    </div>
                    <div className="flex items-center gap-2 text-sm font-semibold">
                      {item.is_correct ? (
                        <span className="flex items-center gap-1 text-emerald-600 dark:text-emerald-400">
                          <CheckCircle2 className="w-4 h-4" />+{item.earned_marks} / {item.marks}
                        </span>
                      ) : item.is_unanswered ? (
                        <span className="flex items-center gap-1 text-amber-600 dark:text-amber-400">
                          <HelpCircle className="w-4 h-4" />0 / {item.marks} (Unanswered)
                        </span>
                      ) : (
                        <span className="flex items-center gap-1 text-destructive">
                          <XCircle className="w-4 h-4" />
                          {item.earned_marks} / {item.marks}
                        </span>
                      )}
                    </div>
                  </div>

                  <p className="font-medium whitespace-pre-line text-sm sm:text-base">
                    {item.question}
                  </p>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                    <div className="rounded-lg border border-border/70 bg-background/80 p-3">
                      <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-1">
                        Your Answer
                      </p>
                      <p
                        className={`font-medium ${
                          item.is_correct
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : 'text-destructive'
                        }`}
                      >
                        {item.student_answer_display}
                      </p>
                    </div>
                    <div className="rounded-lg border border-emerald-500/30 bg-background/80 p-3">
                      <p className="text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-400 mb-1">
                        Verified Correct Answer
                      </p>
                      <p className="font-medium text-emerald-700 dark:text-emerald-400">
                        {item.correct_answer_display}
                      </p>
                    </div>
                  </div>

                  {(!item.is_correct || item.explanation) && item.explanation && (
                    <div className="rounded-lg border border-border bg-muted/40 p-3 text-xs sm:text-sm text-muted-foreground">
                      <span className="font-semibold text-foreground">Explanation: </span>
                      {item.explanation}
                    </div>
                  )}
                </div>
              ))
            )}
          </CardContent>
        </Card>
      </div>
    );
  }

  // 5. Active Examination Interface
  const currentQ = questions[currentIdx];
  if (!currentQ) {
    return (
      <div className="max-w-xl mx-auto py-12 text-center space-y-4">
        <p className="text-muted-foreground">No questions are currently configured for this quiz.</p>
        <Button onClick={() => navigate('/student/quizzes')}>Back to Quizzes</Button>
      </div>
    );
  }

  const qKey = `q_${currentQ.id}`;
  const currentAnswer = answers[qKey];
  const isTextInput =
    currentQ.question_type === 'fill_in_blank' || currentQ.question_type === 'short_answer';
  const unansweredCount = questions.length - answeredCount;
  const isLowTime = timeLeft > 0 && timeLeft < 300;

  return (
    <div className="max-w-6xl mx-auto space-y-5 animate-fade-in pb-12">
      {/* Top Exam Status Bar */}
      <Card className="border-border shadow-card sticky top-2 z-20 bg-card/95 backdrop-blur">
        <CardContent className="p-4 flex flex-wrap items-center justify-between gap-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2 mb-1">
              <Badge variant="outline" className="text-xs">
                <BookOpen className="w-3 h-3 mr-1" />
                {quizMeta?.subject || 'General'}
              </Badge>
              <Badge variant="secondary" className="text-xs">
                Question {currentIdx + 1} of {questions.length}
              </Badge>
              <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                <Save className="w-3.5 h-3.5" />
                {saveState === 'saving'
                  ? 'Saving...'
                  : saveState === 'saved'
                    ? 'Auto-saved'
                    : saveState === 'error'
                      ? 'Saved locally'
                      : 'Auto-save ready'}
              </span>
            </div>
            <h1 className="text-lg sm:text-xl font-bold truncate">{quizMeta?.title}</h1>
          </div>

          <div className="flex items-center gap-3">
            <div
              className={`flex items-center gap-2 px-3.5 py-2 rounded-lg border font-mono text-base sm:text-lg font-bold ${
                isLowTime
                  ? 'bg-destructive/10 text-destructive border-destructive/40 animate-pulse'
                  : 'bg-primary/10 text-primary border-primary/20'
              }`}
            >
              <Clock className="w-4 h-4 sm:w-5 sm:h-5" />
              <span>{formatTime(timeLeft)}</span>
            </div>
            <Button
              variant="default"
              size="sm"
              onClick={() => setShowConfirmSubmit(true)}
              disabled={isSubmitting}
              className="gap-1.5"
            >
              <Send className="w-4 h-4" />
              <span className="hidden sm:inline">Submit Examination</span>
              <span className="sm:hidden">Submit</span>
            </Button>
          </div>
        </CardContent>
      </Card>

      {/* Integrity Notice */}
      <Alert className="border-amber-500/30 bg-amber-500/5 py-2.5">
        <ShieldAlert className="h-4 w-4 text-amber-600 dark:text-amber-400" />
        <AlertTitle className="text-xs font-semibold">Active Examination Mode</AlertTitle>
        <AlertDescription className="text-xs text-muted-foreground">
          Stay on this page until you finish. Switching tabs auto-submits the attempt; responses auto-save continuously.
        </AlertDescription>
      </Alert>

      {/* Main Split Layout: Active Question + Right Palette */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* Question Card */}
        <Card className="lg:col-span-8 border-border shadow-card">
          <CardHeader className="border-b border-border/60 bg-muted/20 pb-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex flex-wrap items-center gap-2">
                <Badge className="bg-primary text-primary-foreground">
                  Question {currentIdx + 1}
                </Badge>
                <Badge variant="outline">
                  {QUESTION_TYPE_LABELS[currentQ.question_type] || currentQ.question_type}
                </Badge>
                {currentQ.topic && <Badge variant="secondary">{currentQ.topic}</Badge>}
                {currentQ.difficulty && (
                  <Badge variant="outline" className={DIFFICULTY_STYLES[currentQ.difficulty] || ''}>
                    {currentQ.difficulty}
                  </Badge>
                )}
              </div>
              <Badge variant="outline" className="font-semibold">
                {currentQ.marks} {Number(currentQ.marks) === 1 ? 'Mark' : 'Marks'}
              </Badge>
            </div>
          </CardHeader>

          <CardContent className="p-5 sm:p-6 space-y-6">
            <div className="text-base sm:text-lg font-medium leading-relaxed whitespace-pre-line">
              {currentQ.question}
            </div>

            {isTextInput ? (
              <div className="space-y-2.5">
                <Label htmlFor={`blank-input-${currentQ.id}`} className="text-sm font-medium">
                  Your Answer
                </Label>
                <Input
                  id={`blank-input-${currentQ.id}`}
                  value={currentAnswer !== undefined && currentAnswer !== null ? String(currentAnswer) : ''}
                  onChange={(e) => handleAnswerChange(currentQ.id, e.target.value)}
                  placeholder="Type your exact answer here..."
                  className="text-base h-11"
                  autoComplete="off"
                />
                <p className="text-xs text-muted-foreground">
                  Evaluation ignores extra spaces and letter casing.
                </p>
              </div>
            ) : (
              <div className="space-y-2.5">
                {(currentQ.options || []).map((opt, displayPos) => {
                  const canonicalIndex = opt.index !== undefined ? opt.index : displayPos;
                  const optText = opt.text !== undefined ? opt.text : String(opt);
                  const isSelected = currentAnswer === canonicalIndex;
                  const optionLetter = String.fromCharCode(65 + displayPos);

                  return (
                    <button
                      type="button"
                      key={`${currentQ.id}-${canonicalIndex}`}
                      onClick={() => handleAnswerChange(currentQ.id, canonicalIndex)}
                      className={`w-full text-left flex items-start gap-3.5 p-3.5 sm:p-4 rounded-xl border transition-all ${
                        isSelected
                          ? 'bg-primary/10 border-primary ring-1 ring-primary/40 shadow-sm'
                          : 'bg-card border-border hover:bg-muted/40'
                      }`}
                    >
                      <span
                        className={`shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold border ${
                          isSelected
                            ? 'bg-primary text-primary-foreground border-primary'
                            : 'bg-muted text-muted-foreground border-border'
                        }`}
                      >
                        {optionLetter}
                      </span>
                      <span className="text-sm sm:text-base pt-0.5 leading-snug">{optText}</span>
                    </button>
                  );
                })}
              </div>
            )}

            {/* Question Action Footer */}
            <div className="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-border/60">
              <Button
                type="button"
                variant="outline"
                onClick={() => setCurrentIdx((i) => Math.max(0, i - 1))}
                disabled={currentIdx === 0}
                className="gap-1.5"
              >
                <ArrowLeft className="w-4 h-4" />
                Previous
              </Button>

              {isAnswerProvided(currentAnswer) && (
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => handleClearAnswer(currentQ.id)}
                  className="text-muted-foreground hover:text-destructive gap-1.5"
                >
                  <Eraser className="w-4 h-4" />
                  Clear Answer
                </Button>
              )}

              {currentIdx < questions.length - 1 ? (
                <Button
                  type="button"
                  onClick={() => setCurrentIdx((i) => Math.min(questions.length - 1, i + 1))}
                  className="gap-1.5"
                >
                  Next
                  <ArrowRight className="w-4 h-4" />
                </Button>
              ) : (
                <Button
                  type="button"
                  onClick={() => setShowConfirmSubmit(true)}
                  className="gap-1.5"
                >
                  Review &amp; Submit
                  <Send className="w-4 h-4" />
                </Button>
              )}
            </div>
          </CardContent>
        </Card>

        {/* Right Panel: Progress & Question Navigation Palette */}
        <Card className="lg:col-span-4 border-border shadow-card">
          <CardHeader className="pb-3">
            <CardTitle className="text-base">Examination Progress</CardTitle>
            <CardDescription>
              {answeredCount} of {questions.length} answered ({progressPercentage}%)
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-5">
            <Progress value={progressPercentage} className="h-2.5" />

            <div>
              <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground mb-2.5">
                Question Navigation Palette
              </p>
              <div className="grid grid-cols-5 sm:grid-cols-6 lg:grid-cols-5 gap-2">
                {questions.map((q, idx) => {
                  const answered = isAnswerProvided(answers[`q_${q.id}`]);
                  const isCurrent = idx === currentIdx;
                  return (
                    <button
                      type="button"
                      key={q.id}
                      onClick={() => setCurrentIdx(idx)}
                      className={`h-9 rounded-lg text-xs font-semibold border transition-all ${
                        isCurrent
                          ? 'ring-2 ring-primary ring-offset-1 border-primary bg-primary text-primary-foreground'
                          : answered
                            ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/25'
                            : 'bg-muted/40 border-border text-muted-foreground hover:bg-muted'
                      }`}
                    >
                      {idx + 1}
                    </button>
                  );
                })}
              </div>
            </div>

            <div className="flex flex-wrap gap-3 text-xs text-muted-foreground pt-1">
              <span className="inline-flex items-center gap-1.5">
                <span className="w-3 h-3 rounded bg-primary inline-block" />
                Current
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="w-3 h-3 rounded bg-emerald-500/40 border border-emerald-500/60 inline-block" />
                Answered
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="w-3 h-3 rounded bg-muted border border-border inline-block" />
                Unanswered
              </span>
            </div>

            <Button
              className="w-full gap-2"
              size="lg"
              onClick={() => setShowConfirmSubmit(true)}
              disabled={isSubmitting}
            >
              <Send className="w-4 h-4" />
              Submit Examination
            </Button>
          </CardContent>
        </Card>
      </div>

      {/* Confirmation Dialog Before Final Submission */}
      <AlertDialog open={showConfirmSubmit} onOpenChange={setShowConfirmSubmit}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Submit Examination?</AlertDialogTitle>
            <AlertDialogDescription asChild>
              <div className="space-y-3 pt-1">
                <p>
                  Once submitted, your answers will be evaluated immediately and cannot be edited.
                </p>
                <div className="grid grid-cols-3 gap-2 rounded-lg border border-border bg-muted/40 p-3 text-center">
                  <div>
                    <p className="text-xs text-muted-foreground">Total</p>
                    <p className="text-base font-bold text-foreground">{questions.length}</p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">Answered</p>
                    <p className="text-base font-bold text-emerald-600 dark:text-emerald-400">
                      {answeredCount}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">Unanswered</p>
                    <p className="text-base font-bold text-amber-600 dark:text-amber-400">
                      {unansweredCount}
                    </p>
                  </div>
                </div>
                {unansweredCount > 0 && (
                  <p className="text-xs text-amber-600 dark:text-amber-400 font-medium">
                    You still have {unansweredCount} unanswered{' '}
                    {unansweredCount === 1 ? 'question' : 'questions'}.
                  </p>
                )}
              </div>
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isSubmitting}>Review Answers</AlertDialogCancel>
            <AlertDialogAction
              onClick={() => executeSubmit({ timedOut: false })}
              disabled={isSubmitting}
            >
              {isSubmitting ? 'Submitting...' : 'Confirm Final Submit'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}
