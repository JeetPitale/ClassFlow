import { useState, useEffect, useRef, useCallback } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import {
  Clock,
  ArrowLeft,
  Play,
  CheckCircle,
  XCircle,
  AlertTriangle,
  Loader2,
  Database,
  Award,
  Save,
  Lock,
  Terminal,
  FileText,
  BookOpen,
} from 'lucide-react';
import Editor from '@monaco-editor/react';
import { useTheme } from 'next-themes';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Textarea } from '@/components/ui/textarea';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { StatCard } from '@/components/ui/stat-card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { sqlPracticeAPI } from '@/services/api';
import { toast } from '@/hooks/use-toast';
import { cn } from '@/lib/utils';
import ExamGuidelines from '@/components/exam/ExamGuidelines';

function formatTime(seconds) {
  const s = Math.max(0, Math.floor(seconds));
  const mins = Math.floor(s / 60);
  const secs = s % 60;
  return `${mins}:${secs.toString().padStart(2, '0')}`;
}

function getGradeColor(percentage) {
  if (percentage >= 90) return 'text-success';
  if (percentage >= 80) return 'text-primary';
  if (percentage >= 70) return 'text-info';
  if (percentage >= 60) return 'text-warning';
  return 'text-destructive';
}

function getGradeBadge(percentage) {
  if (percentage >= 90) return { grade: 'A', color: 'bg-success/10 text-success' };
  if (percentage >= 80) return { grade: 'B', color: 'bg-primary/10 text-primary' };
  if (percentage >= 70) return { grade: 'C', color: 'bg-info/10 text-info' };
  if (percentage >= 60) return { grade: 'D', color: 'bg-warning/10 text-warning' };
  return { grade: 'F', color: 'bg-destructive/10 text-destructive' };
}

function ResultTable({ data }) {
  if (!data || !Array.isArray(data.columns)) return null;
  return (
    <div className="overflow-x-auto border rounded-md bg-background">
      <table className="w-full text-xs font-mono">
        <thead className="bg-muted">
          <tr>
            {data.columns.map((col, idx) => (
              <th key={idx} className="px-2 py-1.5 text-left font-semibold border-b whitespace-nowrap">
                {col}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.rows.length === 0 ? (
            <tr>
              <td colSpan={Math.max(1, data.columns.length)} className="px-2 py-2 text-muted-foreground italic">
                (0 rows)
              </td>
            </tr>
          ) : (
            data.rows.map((row, rIdx) => (
              <tr key={rIdx} className="border-b last:border-b-0">
                {row.map((cell, cIdx) => (
                  <td key={cIdx} className="px-2 py-1 whitespace-nowrap">
                    {cell === null ? <span className="text-muted-foreground italic">NULL</span> : String(cell)}
                  </td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  );
}

export default function TakeSqlPractice() {
  const { setId } = useParams();
  const navigate = useNavigate();
  const { theme } = useTheme();

  const [isLoading, setIsLoading] = useState(true);
  const [guidelinesSet, setGuidelinesSet] = useState(null);
  const [isStartingExam, setIsStartingExam] = useState(false);
  const [accessError, setAccessError] = useState('');
  const [practiceSet, setPracticeSet] = useState(null);
  const [attempt, setAttempt] = useState(null);
  const [questions, setQuestions] = useState([]);
  const [currentIndex, setCurrentIndex] = useState(0);
  const [answers, setAnswers] = useState({}); // { [qid]: { answer_text, selected_option } }
  const [resultsPayload, setResultsPayload] = useState(null);

  const [clockOffsetMs, setClockOffsetMs] = useState(0);
  const [nowTick, setNowTick] = useState(Math.floor(Date.now() / 1000));

  const [leftTab, setLeftTab] = useState('prompt');
  const [saveState, setSaveState] = useState('idle'); // 'idle' | 'saving' | 'saved' | 'error'
  const [runningSample, setRunningSample] = useState(false);
  const [sampleOutputByQid, setSampleOutputByQid] = useState({});
  const [submittingQuestion, setSubmittingQuestion] = useState(false);
  const [isSubmittingAttempt, setIsSubmittingAttempt] = useState(false);
  const [showConfirmSubmit, setShowConfirmSubmit] = useState(false);

  // Refs for anti-cheat, timers, and latest state
  const hasViolatedRef = useRef(false);
  const autoSubmittedQidsRef = useRef(new Set());
  const attemptRef = useRef(null);
  const questionsRef = useRef([]);
  const answersRef = useRef({});
  const isSubmittingAttemptRef = useRef(false);
  const saveTimerRef = useRef(null);

  useEffect(() => {
    attemptRef.current = attempt;
  }, [attempt]);

  useEffect(() => {
    questionsRef.current = questions;
  }, [questions]);

  useEffect(() => {
    answersRef.current = answers;
  }, [answers]);

  useEffect(() => {
    isSubmittingAttemptRef.current = isSubmittingAttempt;
  }, [isSubmittingAttempt]);

  // Start or resume isolated server-backed attempt (only after guidelines acceptance for new attempts)
  const loadAttempt = useCallback(async (showSpinner = true) => {
    if (showSpinner) setIsLoading(true);
    setAccessError('');
    try {
      const res = await sqlPracticeAPI.startOrResumeAttempt(setId);
      if (!res.data.success) {
        throw new Error(res.data.message || 'Unable to load SQL Practice set.');
      }

      const payload = res.data.data;
      const offset = payload.server_now * 1000 - Date.now();
      setClockOffsetMs(offset);
      setNowTick(payload.server_now);
      setPracticeSet(payload.set);
      setAttempt(payload.attempt);
      setQuestions(payload.questions || []);
      setGuidelinesSet(null);

      const initialAnswers = {};
      (payload.questions || []).forEach((q) => {
        initialAnswers[q.id] = {
          answer_text: q.attempt_state?.answer_text || '',
          selected_option:
            q.attempt_state?.selected_option !== null && q.attempt_state?.selected_option !== undefined
              ? q.attempt_state.selected_option
              : null,
        };
      });
      setAnswers(initialAnswers);
      answersRef.current = initialAnswers;

      const idx = Math.max(0, Math.min((payload.questions?.length || 1) - 1, payload.attempt?.current_question_index || 0));
      setCurrentIndex(idx);

      if (payload.attempt?.status !== 'in_progress') {
        const resResults = await sqlPracticeAPI.getAttemptResults(payload.attempt.id);
        if (resResults.data.success) {
          setResultsPayload(resResults.data.data);
        }
      }
    } catch (error) {
      const msg = error.response?.data?.message || error.message || 'Access denied or set not found.';
      setAccessError(msg);
    } finally {
      setIsLoading(false);
    }
  }, [setId]);

  useEffect(() => {
    let active = true;
    const init = async () => {
      setIsLoading(true);
      setAccessError('');
      try {
        const setRes = await sqlPracticeAPI.getSet(setId);
        if (!active) return;
        const setInfo = setRes.data?.data;
        if (!setInfo) {
          throw new Error('SQL Practice set not found.');
        }

        // Skip guidelines only if the student already started or completed an attempt
        if (setInfo.attempt) {
          await loadAttempt(true);
          return;
        }

        setGuidelinesSet(setInfo);
        setIsLoading(false);
      } catch (error) {
        if (!active) return;
        const msg = error.response?.data?.message || error.message || 'Access denied or set not found.';
        setAccessError(msg);
        setIsLoading(false);
      }
    };

    init();
    return () => {
      active = false;
    };
  }, [setId, loadAttempt]);

  const handleStartFromGuidelines = async () => {
    setIsStartingExam(true);
    await loadAttempt(false);
    setIsStartingExam(false);
  };

  // Persist server-side answer draft
  const persistAnswer = useCallback(async (questionId, draftObj) => {
    const currentAttempt = attemptRef.current;
    if (!currentAttempt || currentAttempt.status !== 'in_progress') return;
    setSaveState('saving');
    try {
      await sqlPracticeAPI.saveQuestionAnswer(currentAttempt.id, questionId, {
        answer_text: draftObj.answer_text ?? '',
        selected_option: draftObj.selected_option ?? null,
      });
      setSaveState('saved');
    } catch {
      setSaveState('error');
    }
  }, []);

  const scheduleSave = useCallback(
    (questionId, draftObj) => {
      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
      setSaveState('saving');
      saveTimerRef.current = setTimeout(() => {
        persistAnswer(questionId, draftObj);
      }, 850);
    },
    [persistAnswer]
  );

  // Finalize entire attempt (manual, all-expired, or tab-switch auto-submit)
  const handleFinalizeAttempt = useCallback(
    async ({ violationReason = null, timedOut = false } = {}) => {
      const currentAttempt = attemptRef.current;
      if (!currentAttempt || currentAttempt.status !== 'in_progress' || isSubmittingAttemptRef.current) return;

      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
      setIsSubmittingAttempt(true);
      isSubmittingAttemptRef.current = true;
      setShowConfirmSubmit(false);

      try {
        const res = await sqlPracticeAPI.submitAttempt(currentAttempt.id, {
          violation_reason: violationReason,
          timed_out: timedOut,
          answers: answersRef.current,
        });
        if (res.data.success) {
          setResultsPayload(res.data.data);
          setAttempt(res.data.data.attempt);
          toast({
            title:
              violationReason === 'tab_switch'
                ? 'Violation Detected'
                : timedOut
                ? "Time's Up!"
                : 'Practice Submitted',
            description: `You scored ${res.data.data.attempt.score} out of ${res.data.data.attempt.max_score}`,
            variant: violationReason === 'tab_switch' ? 'destructive' : 'default',
          });
        }
      } catch (error) {
        toast({
          title: 'Submission Error',
          description: error.response?.data?.message || 'Failed to submit attempt.',
          variant: 'destructive',
        });
      } finally {
        setIsSubmittingAttempt(false);
        isSubmittingAttemptRef.current = false;
      }
    },
    []
  );

  // Submit a single question (manual lock or per-question timer expiry)
  const handleSubmitQuestion = useCallback(
    async (question, { timedOut = false } = {}) => {
      const currentAttempt = attemptRef.current;
      if (!currentAttempt || !question || currentAttempt.status !== 'in_progress') return;
      if (['submitted', 'timed_out', 'graded'].includes(question.attempt_state?.status)) return;

      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
      if (!timedOut) setSubmittingQuestion(true);

      const draft = answersRef.current[question.id] || { answer_text: '', selected_option: null };

      try {
        const res = await sqlPracticeAPI.submitQuestion(currentAttempt.id, question.id, {
          answer_text: draft.answer_text ?? '',
          selected_option: draft.selected_option ?? null,
          timed_out: timedOut,
        });
        if (res.data.success) {
          const data = res.data.data;
          const updatedQuestions = questionsRef.current.map((q) =>
            q.id === question.id
              ? {
                  ...q,
                  attempt_state: {
                    ...q.attempt_state,
                    status: data.status,
                    timed_out: data.timed_out,
                    score: data.score,
                    max_score: data.max_score,
                    feedback: data.feedback,
                  },
                }
              : q
          );
          questionsRef.current = updatedQuestions;
          setQuestions(updatedQuestions);

          setAttempt((prev) =>
            prev
              ? {
                  ...prev,
                  score: data.attempt_score,
                  status: data.attempt_status,
                }
              : null
          );

          toast({
            title: timedOut ? "Question Time's Up" : 'Question Submitted',
            description: `${data.score} / ${data.max_score} pts • ${data.feedback?.summary || ''}`,
            variant: timedOut ? 'destructive' : 'default',
          });

          if (data.attempt_status !== 'in_progress') {
            const resResults = await sqlPracticeAPI.getAttemptResults(currentAttempt.id);
            if (resResults.data.success) {
              setResultsPayload(resResults.data.data);
            }
          } else if (timedOut) {
            // Auto-advance to next unlocked question matching exam timeout flow
            const nextUnlockedIdx = updatedQuestions.findIndex(
              (q) => !['submitted', 'timed_out', 'graded'].includes(q.attempt_state?.status)
            );
            if (nextUnlockedIdx !== -1) {
              const targetQ = updatedQuestions[nextUnlockedIdx];
              setCurrentIndex(nextUnlockedIdx);
              try {
                const openRes = await sqlPracticeAPI.openQuestion(currentAttempt.id, targetQ.id);
                if (openRes.data.success) {
                  const openData = openRes.data.data;
                  setQuestions((prev) =>
                    prev.map((q) =>
                      q.id === targetQ.id
                        ? {
                            ...q,
                            attempt_state: {
                              ...q.attempt_state,
                              started_at: openData.started_at,
                              deadline_at: openData.deadline_at,
                              status: openData.status,
                            },
                          }
                        : q
                    )
                  );
                }
              } catch {
                // handled on next tick
              }
            }
          }
        }
      } catch (error) {
        if (!timedOut) {
          toast({
            title: 'Error',
            description: error.response?.data?.message || 'Failed to submit question.',
            variant: 'destructive',
          });
        }
      } finally {
        if (!timedOut) setSubmittingQuestion(false);
      }
    },
    []
  );

  // Per-question server-anchored 1s clock tick (never resets on refresh or navigation)
  useEffect(() => {
    if (!attempt || attempt.status !== 'in_progress') return;

    const interval = setInterval(() => {
      const serverNow = Math.floor((Date.now() + clockOffsetMs) / 1000);
      setNowTick(serverNow);

      const qs = questionsRef.current;
      qs.forEach((q) => {
        const st = q.attempt_state;
        if (!st || ['submitted', 'timed_out', 'graded'].includes(st.status)) return;
        if (st.deadline_at && serverNow >= st.deadline_at && !autoSubmittedQidsRef.current.has(q.id)) {
          autoSubmittedQidsRef.current.add(q.id);
          handleSubmitQuestion(q, { timedOut: true });
        }
      });
    }, 1000);

    return () => clearInterval(interval);
  }, [attempt, clockOffsetMs, handleSubmitQuestion]);

  // Anti-cheat mechanism: matches TakeQuiz.jsx (visibilitychange + window blur)
  // Note: Browsers cannot prevent tab switching; we detect visibility/focus changes and auto-submit.
  useEffect(() => {
    const handleViolation = () => {
      if (hasViolatedRef.current) return;
      const currentAttempt = attemptRef.current;
      if (currentAttempt && currentAttempt.status === 'in_progress' && !isSubmittingAttemptRef.current) {
        hasViolatedRef.current = true;
        toast({
          title: 'Violation Detected',
          description: 'Leaving the exam tab was detected. Your SQL Practice attempt has been automatically submitted.',
          variant: 'destructive',
        });
        handleFinalizeAttempt({ violationReason: 'tab_switch' });
      }
    };

    const handleVisibilityChange = () => {
      if (document.hidden) handleViolation();
    };

    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('blur', handleViolation);

    return () => {
      document.removeEventListener('visibilitychange', handleVisibilityChange);
      window.removeEventListener('blur', handleViolation);
    };
  }, [handleFinalizeAttempt]);

  // Navigation: save current answer, switch question, and start/sync target question timer on server
  const navigateToQuestion = async (nextIdx) => {
    if (!attempt || attempt.status !== 'in_progress') return;
    if (nextIdx < 0 || nextIdx >= questions.length || nextIdx === currentIndex) return;

    const currentQ = questions[currentIndex];
    if (currentQ && !['submitted', 'timed_out', 'graded'].includes(currentQ.attempt_state?.status)) {
      if (saveTimerRef.current) clearTimeout(saveTimerRef.current);
      await persistAnswer(currentQ.id, answers[currentQ.id] || { answer_text: '', selected_option: null });
    }

    const targetQ = questions[nextIdx];
    setCurrentIndex(nextIdx);
    setLeftTab('prompt');

    if (!['submitted', 'timed_out', 'graded'].includes(targetQ.attempt_state?.status)) {
      try {
        const res = await sqlPracticeAPI.openQuestion(attempt.id, targetQ.id);
        if (res.data.success) {
          const data = res.data.data;
          if (data.attempt) {
            // All questions expired during sync
            setAttempt(data.attempt);
            const resResults = await sqlPracticeAPI.getAttemptResults(attempt.id);
            if (resResults.data.success) setResultsPayload(resResults.data.data);
            return;
          }
          setClockOffsetMs(data.server_now * 1000 - Date.now());
          setQuestions((prev) =>
            prev.map((q) =>
              q.id === targetQ.id
                ? {
                    ...q,
                    attempt_state: {
                      ...q.attempt_state,
                      started_at: data.started_at,
                      deadline_at: data.deadline_at,
                      status: data.status,
                    },
                  }
                : q
            )
          );
        }
      } catch {
        // non-fatal, server will enforce timer on save/submit
      }
    }
  };

  const handleAnswerChange = (questionId, patch) => {
    const currentQ = questions.find((q) => q.id === questionId);
    if (!currentQ || ['submitted', 'timed_out', 'graded'].includes(currentQ.attempt_state?.status)) return;

    setAnswers((prev) => {
      const next = {
        ...prev,
        [questionId]: {
          ...(prev[questionId] || { answer_text: '', selected_option: null }),
          ...patch,
        },
      };
      answersRef.current = next;
      if (patch.selected_option !== undefined) {
        persistAnswer(questionId, next[questionId]);
      } else {
        scheduleSave(questionId, next[questionId]);
      }
      return next;
    });
  };

  const handleRunSample = async () => {
    const q = questions[currentIndex];
    if (!q || !attempt || !['query', 'dml', 'ddl'].includes(q.question_type)) return;
    if (saveTimerRef.current) clearTimeout(saveTimerRef.current);

    setRunningSample(true);
    setLeftTab('output');
    try {
      const res = await sqlPracticeAPI.runQuestionSample(attempt.id, q.id, {
        answer_text: answers[q.id]?.answer_text ?? '',
      });
      if (res.data.success) {
        setSampleOutputByQid((prev) => ({ ...prev, [q.id]: res.data.data }));
      }
    } catch (error) {
      toast({
        title: 'Execution Error',
        description: error.response?.data?.message || 'Failed to run SQL query.',
        variant: 'destructive',
      });
    } finally {
      setRunningSample(false);
    }
  };

  const getQuestionRemaining = (q) => {
    if (!q?.attempt_state) return 0;
    if (['submitted', 'timed_out', 'graded'].includes(q.attempt_state.status)) return 0;
    if (q.attempt_state.deadline_at) {
      return Math.max(0, q.attempt_state.deadline_at - nowTick);
    }
    return q.time_limit_seconds || 0;
  };

  if (isLoading) {
    return (
      <div className="page-container flex flex-col items-center justify-center py-16 gap-3">
        <Loader2 className="w-8 h-8 animate-spin text-primary" />
        <p className="text-sm text-muted-foreground">Loading isolated SQL Practice attempt...</p>
      </div>
    );
  }

  if (accessError) {
    return (
      <div className="container max-w-2xl mx-auto py-16 px-4">
        <Card className="p-6 text-center space-y-4">
          <Lock className="w-10 h-10 text-destructive mx-auto" />
          <h2 className="text-xl font-semibold">Access Restricted</h2>
          <p className="text-muted-foreground">{accessError}</p>
          <Button onClick={() => navigate('/student/sql-practice')}>
            <ArrowLeft className="w-4 h-4 mr-2" />
            Back to SQL Practice
          </Button>
        </Card>
      </div>
    );
  }

  if (guidelinesSet && !attempt) {
    const approxMins = Math.max(1, Math.round(Number(guidelinesSet.total_time_seconds || 0) / 60));
    return (
      <div className="page-container">
        <ExamGuidelines
          exam={{
            title: guidelinesSet.title,
            subject: 'SQL & Relational Databases',
            description: guidelinesSet.description || 'Execute queries against isolated practice databases within the per-question timer.',
            totalQuestions: guidelinesSet.question_count,
            maxMarks: guidelinesSet.total_points,
            durationMinutes: approxMins,
            perQuestionTimed: true,
            negativeMarking: 0,
            questionTypeBreakdown: [
              {
                type: 'sql_query',
                count: guidelinesSet.question_count,
                marks: guidelinesSet.total_points,
              },
            ],
            tabSwitchPolicy:
              'Leaving the active examination tab or losing window focus automatically submits your SQL Practice attempt.',
          }}
          onStart={handleStartFromGuidelines}
          onBack={() => navigate('/student/sql-practice')}
          isStarting={isStartingExam}
          backLabel="Back to SQL Practice"
        />
      </div>
    );
  }

  // Results view matching StudentMarks.jsx layout
  if (resultsPayload || (attempt && attempt.status !== 'in_progress')) {
    const resAttempt = resultsPayload?.attempt || attempt;
    const resSet = resultsPayload?.set || practiceSet;
    const resItems = resultsPayload?.questions || [];
    const percentage = Number(resAttempt?.percentage ?? (resAttempt?.max_score > 0 ? Math.round((resAttempt.score / resAttempt.max_score) * 100) : 0));
    const grade = getGradeBadge(percentage);

    return (
      <div className="page-container space-y-6">
        <div className="flex items-center justify-between">
          <div>
            <h1 className="section-title">{resSet?.title} — Results</h1>
            <p className="section-subtitle mb-0">
              Semester {resSet?.semester} • Per-question marks and grading feedback
            </p>
          </div>
          <Button variant="outline" onClick={() => navigate('/student/sql-practice')}>
            <ArrowLeft className="w-4 h-4 mr-2" />
            Back to SQL Practice
          </Button>
        </div>

        {resAttempt?.status === 'tab_switch_submitted' && (
          <Alert variant="destructive">
            <AlertTriangle className="h-4 w-4" />
            <AlertTitle>Automatically Submitted on Tab Switch</AlertTitle>
            <AlertDescription>
              A visibility or window focus change was detected during your attempt, so it was automatically submitted per the exam policy.
            </AlertDescription>
          </Alert>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <StatCard
            title="Score"
            value={`${Number(resAttempt?.score || 0)} / ${Number(resAttempt?.max_score || 0)}`}
            icon={Award}
          />
          <StatCard title="Percentage" value={`${percentage}%`} icon={BookOpen} />
          <StatCard title="Grade" value={grade.grade} icon={CheckCircle} />
        </div>

        <div className="space-y-4">
          {resItems.map((q, idx) => {
            const isFull = Number(q.score) >= Number(q.max_score) && Number(q.max_score) > 0;
            const isPartial = Number(q.score) > 0 && Number(q.score) < Number(q.max_score);
            return (
              <div
                key={q.question_id}
                className={cn(
                  'card-elevated p-5 space-y-3',
                  isFull
                    ? 'border-success/30'
                    : isPartial
                    ? 'border-warning/30'
                    : 'border-destructive/30'
                )}
              >
                <div className="flex items-start justify-between gap-4">
                  <div className="flex items-start gap-3 flex-1 min-w-0">
                    {isFull ? (
                      <CheckCircle className="w-5 h-5 text-success flex-shrink-0 mt-0.5" />
                    ) : (
                      <XCircle className="w-5 h-5 text-destructive flex-shrink-0 mt-0.5" />
                    )}
                    <div className="space-y-1 flex-1 min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <span className="font-semibold">Q{idx + 1}</span>
                        <Badge variant="outline">{q.topic}</Badge>
                        {q.timed_out && (
                          <Badge variant="secondary" className="bg-warning/10 text-warning text-xs">
                            Timed out
                          </Badge>
                        )}
                      </div>
                      <p className="font-medium text-foreground">{q.prompt}</p>
                      <p className="text-xs text-muted-foreground">
                        {q.feedback?.summary || 'No feedback available.'}
                      </p>
                    </div>
                  </div>
                  <div className="text-right flex-shrink-0">
                    <span className={`text-xl font-bold ${getGradeColor(q.max_score > 0 ? (q.score / q.max_score) * 100 : 0)}`}>
                      {Number(q.score)}
                    </span>
                    <span className="text-muted-foreground text-sm"> / {Number(q.max_score)}</span>
                  </div>
                </div>

                {q.feedback?.test_results?.length > 0 && (
                  <div className="flex flex-wrap gap-1.5 pl-8">
                    {q.feedback.test_results.map((tr, tIdx) => (
                      <Badge
                        key={tIdx}
                        variant="secondary"
                        className={
                          tr.passed
                            ? 'bg-success/10 text-success text-xs'
                            : 'bg-destructive/10 text-destructive text-xs'
                        }
                      >
                        {tr.name}: {tr.passed ? 'Passed' : 'Failed'}
                      </Badge>
                    ))}
                  </div>
                )}

                {q.reference_sql && (
                  <div className={cn('grid gap-3 pl-8', q.student_answer?.trim() ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1')}>
                    {q.student_answer?.trim() && (
                      <div className="space-y-1">
                        <span className="text-xs font-semibold text-muted-foreground block">Your Query</span>
                        <pre className="bg-muted p-2.5 rounded-md text-xs font-mono overflow-x-auto whitespace-pre-wrap">
                          {q.student_answer}
                        </pre>
                      </div>
                    )}
                    <div className="space-y-1">
                      <span className="text-xs font-semibold text-success block">Correct Query</span>
                      <pre className="bg-success/5 border border-success/20 p-2.5 rounded-md text-xs font-mono overflow-x-auto whitespace-pre-wrap">
                        {q.reference_sql}
                      </pre>
                    </div>
                  </div>
                )}

                {q.visible_expected_outputs?.length > 0 && (
                  <div className="space-y-2 pl-8">
                    {q.visible_expected_outputs.map((exp, eIdx) => {
                      const matchingRes = (q.feedback?.test_results || []).find(
                        (tr) => !tr.is_hidden && tr.name === exp.name && tr.actual_preview
                      );
                      return (
                        <div key={eIdx} className={cn('grid gap-3', matchingRes ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1')}>
                          <div className="space-y-1">
                            <span className="text-xs font-semibold text-success block">
                              Correct Output
                            </span>
                            <ResultTable data={exp.expected_preview} />
                          </div>
                          {matchingRes && (
                            <div className="space-y-1">
                              <span className="text-xs font-semibold text-muted-foreground block">
                                Your Output
                              </span>
                              <ResultTable data={matchingRes.actual_preview} />
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            );
          })}
        </div>
        <p className="text-xs text-muted-foreground text-center">
          Hidden tests and source PDFs stay private. Equivalent SQL queries earn credit.
        </p>
      </div>
    );
  }

  const currentQuestion = questions[currentIndex];
  if (!currentQuestion) {
    return <div className="page-container">No questions found in this set.</div>;
  }

  const isLocked = ['submitted', 'timed_out', 'graded'].includes(currentQuestion.attempt_state?.status);
  const qRemaining = getQuestionRemaining(currentQuestion);
  const completedCount = questions.filter((q) =>
    ['submitted', 'timed_out', 'graded'].includes(q.attempt_state?.status)
  ).length;
  const progress = (completedCount / questions.length) * 100;
  const currentDraft = answers[currentQuestion.id] || { answer_text: '', selected_option: null };
  const sampleOut = sampleOutputByQid[currentQuestion.id] || null;

  return (
    <div className="container max-w-[1400px] mx-auto py-6 px-4 space-y-4">
      {/* Header bar */}
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <Button variant="ghost" size="sm" onClick={() => setShowConfirmSubmit(true)}>
            <ArrowLeft className="w-4 h-4 mr-1" />
            Finish
          </Button>
          <div>
            <h1 className="text-lg font-semibold flex items-center gap-2">
              <Database className="w-5 h-5 text-primary" />
              {practiceSet?.title}
            </h1>
            <p className="text-xs text-muted-foreground">
              Semester {practiceSet?.semester} • Isolated disposable SQLite dataset per attempt
            </p>
          </div>
        </div>

        <div className="flex items-center gap-3">
          <span className="text-xs text-muted-foreground flex items-center gap-1">
            <Save className="w-3.5 h-3.5" />
            {saveState === 'saving'
              ? 'Saving...'
              : saveState === 'saved'
              ? 'Saved'
              : saveState === 'error'
              ? 'Save error'
              : 'Auto-save on'}
          </span>

          <div
            className={cn(
              'flex items-center gap-2 font-mono text-lg font-bold px-3 py-1 rounded-md border',
              isLocked
                ? 'bg-muted text-muted-foreground'
                : qRemaining <= 60
                ? 'bg-destructive/10 border-destructive/30 text-destructive animate-pulse'
                : 'bg-primary/5 border-primary/20 text-primary'
            )}
          >
            <Clock className="w-4 h-4" />
            {isLocked ? 'LOCKED' : formatTime(qRemaining)}
          </div>
        </div>
      </div>

      {/* Honest tab-switch policy notice */}
      <Alert className="py-2.5">
        <AlertTriangle className="h-4 w-4" />
        <AlertDescription className="text-xs">
          Tab-switch policy: leaving or unfocusing this tab is detected via browser visibility/focus events and will automatically submit your attempt. Browsers cannot prevent tab switching. Each question has its own server-synced timer that does not reset on refresh or reconnect.
        </AlertDescription>
      </Alert>

      {/* Progress & Per-question selector strip */}
      <div className="space-y-2">
        <div className="flex items-center justify-between text-xs text-muted-foreground">
          <span>
            Question {currentIndex + 1} of {questions.length}
          </span>
          <span>
            {completedCount} of {questions.length} submitted • Score so far: {Number(attempt?.score || 0)}
          </span>
        </div>
        <Progress value={progress} className="h-2" />
        <div className="flex flex-wrap gap-2 pt-1">
          {questions.map((q, idx) => {
            const locked = ['submitted', 'timed_out', 'graded'].includes(q.attempt_state?.status);
            const active = idx === currentIndex;
            const rem = getQuestionRemaining(q);
            return (
              <Button
                key={q.id}
                variant={active ? 'default' : 'outline'}
                size="sm"
                className="h-8 gap-1.5 text-xs font-mono"
                onClick={() => navigateToQuestion(idx)}
              >
                <span>Q{idx + 1}</span>
                {locked ? (
                  <Lock className="w-3 h-3" />
                ) : q.attempt_state?.started_at ? (
                  <span className={cn('text-[10px]', rem <= 60 && !active ? 'text-destructive' : 'opacity-80')}>
                    {formatTime(rem)}
                  </span>
                ) : (
                  <span className="text-[10px] opacity-70">{formatTime(q.time_limit_seconds)}</span>
                )}
              </Button>
            );
          })}
        </div>
      </div>

      {/* Main workspace */}
      <Card className="overflow-hidden">
        <CardHeader className="pb-3 border-b bg-muted/20">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2 flex-wrap">
              <Badge variant="outline">{currentQuestion.topic}</Badge>
              <Badge
                variant={
                  currentQuestion.difficulty === 'Easy'
                    ? 'default'
                    : currentQuestion.difficulty === 'Medium'
                    ? 'secondary'
                    : 'destructive'
                }
              >
                {currentQuestion.difficulty}
              </Badge>
              <Badge variant="secondary" className="uppercase text-[10px]">
                {currentQuestion.question_type}
              </Badge>
              {isLocked && (
                <Badge
                  variant="secondary"
                  className={
                    currentQuestion.attempt_state?.status === 'timed_out'
                      ? 'bg-warning/10 text-warning'
                      : 'bg-success/10 text-success'
                  }
                >
                  {currentQuestion.attempt_state?.status === 'timed_out' ? 'Timed Out' : 'Submitted'} •{' '}
                  {Number(currentQuestion.attempt_state?.score || 0)}/{Number(currentQuestion.points)} pts
                </Badge>
              )}
            </div>
            <span className="text-sm font-medium text-muted-foreground">
              {Number(currentQuestion.points)} Points
            </span>
          </div>
        </CardHeader>

        <CardContent className="p-0">
          {['query', 'dml', 'ddl'].includes(currentQuestion.question_type) ? (
            <div className="grid grid-cols-1 lg:grid-cols-12 min-h-[520px]">
              {/* Left panel: Problem + Schema + Output */}
              <div className="lg:col-span-5 border-b lg:border-b-0 lg:border-r flex flex-col bg-muted/10">
                <Tabs value={leftTab} onValueChange={setLeftTab} className="flex flex-col h-full">
                  <div className="p-3 border-b bg-background">
                    <TabsList className="grid w-full grid-cols-2">
                      <TabsTrigger value="prompt" className="text-xs gap-1.5">
                        <FileText className="w-3.5 h-3.5" /> Problem & Schema
                      </TabsTrigger>
                      <TabsTrigger value="output" className="text-xs gap-1.5">
                        <Terminal className="w-3.5 h-3.5" /> Output & Feedback
                      </TabsTrigger>
                    </TabsList>
                  </div>

                  <TabsContent value="prompt" className="p-4 space-y-4 overflow-y-auto max-h-[460px] m-0 text-sm">
                    <div>
                      <h2 className="font-semibold text-base text-foreground">{currentQuestion.prompt}</h2>
                    </div>

                    {currentQuestion.grading_criteria && (
                      <div className="bg-muted/50 rounded-md p-3 text-xs space-y-1">
                        <span className="font-semibold uppercase text-muted-foreground">Grading Criteria</span>
                        <p>{currentQuestion.grading_criteria}</p>
                        <p className="text-muted-foreground">
                          Graded on expected query results (equivalent SQL passes).{' '}
                          {currentQuestion.order_sensitive ? 'Row order is checked.' : 'Row order is flexible.'}
                        </p>
                      </div>
                    )}

                    {currentQuestion.schema_sql && (
                      <div className="space-y-1.5">
                        <span className="text-xs font-semibold uppercase text-muted-foreground">Schema (SQLite)</span>
                        <pre className="bg-zinc-950 text-zinc-100 p-3 rounded-md text-xs font-mono overflow-x-auto whitespace-pre-wrap">
                          {currentQuestion.schema_sql}
                        </pre>
                      </div>
                    )}

                    {currentQuestion.sample_test_cases?.length > 0 && (
                      <div className="space-y-2">
                        <span className="text-xs font-semibold uppercase text-muted-foreground">
                          Visible Sample Test Case(s)
                        </span>
                        {currentQuestion.sample_test_cases.map((tc) => (
                          <div key={tc.id} className="border rounded-md p-2.5 bg-background space-y-2 text-xs">
                            <div className="font-semibold">{tc.name}</div>
                            <pre className="bg-muted p-2 rounded font-mono overflow-x-auto whitespace-pre-wrap">
                              {tc.fixture_sql}
                            </pre>
                            {tc.expected_preview && (
                              <div>
                                <span className="text-muted-foreground block mb-1">Expected Output:</span>
                                <ResultTable data={tc.expected_preview} />
                              </div>
                            )}
                          </div>
                        ))}
                      </div>
                    )}
                  </TabsContent>

                  <TabsContent value="output" className="p-4 space-y-4 overflow-y-auto max-h-[460px] m-0 text-sm">
                    {runningSample ? (
                      <div className="flex flex-col items-center justify-center py-12 gap-2 text-muted-foreground">
                        <Loader2 className="w-6 h-6 animate-spin text-primary" />
                        <p className="text-xs">Running SQL in isolated disposable database...</p>
                      </div>
                    ) : (
                      <>
                        {currentQuestion.attempt_state?.feedback && (
                          <div className="border rounded-md p-3 space-y-2 bg-background">
                            <div className="flex items-center justify-between">
                              <span className="font-semibold text-xs uppercase">Graded Result</span>
                              <Badge variant="outline">
                                {Number(currentQuestion.attempt_state.score || 0)} / {Number(currentQuestion.points)} pts
                              </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                              {currentQuestion.attempt_state.feedback.summary}
                            </p>
                            {currentQuestion.attempt_state.feedback.test_results?.map((tr, idx) => (
                              <div
                                key={idx}
                                className={cn(
                                  'p-2 rounded text-xs border',
                                  tr.passed
                                    ? 'bg-success/10 border-success/20'
                                    : 'bg-destructive/10 border-destructive/20'
                                )}
                              >
                                <div className="flex justify-between font-medium">
                                  <span>{tr.name}</span>
                                  <span>{tr.passed ? 'PASSED' : 'FAILED'}</span>
                                </div>
                                <p className="text-[11px] opacity-80 mt-0.5">{tr.message}</p>
                              </div>
                            ))}
                          </div>
                        )}

                        {sampleOut?.error && (
                          <Alert variant="destructive">
                            <AlertTriangle className="h-4 w-4" />
                            <AlertTitle>SQL Error</AlertTitle>
                            <AlertDescription className="font-mono text-xs">{sampleOut.error}</AlertDescription>
                          </Alert>
                        )}

                        {sampleOut?.results?.map((res, idx) => (
                          <div
                            key={idx}
                            className={cn(
                              'border rounded-md p-3 space-y-2 text-xs',
                              res.passed ? 'bg-success/5 border-success/20' : 'bg-destructive/5 border-destructive/20'
                            )}
                          >
                            <div className="flex items-center justify-between">
                              <span className="font-semibold flex items-center gap-1">
                                {res.passed ? (
                                  <CheckCircle className="w-3.5 h-3.5 text-success" />
                                ) : (
                                  <XCircle className="w-3.5 h-3.5 text-destructive" />
                                )}
                                {res.name}
                              </span>
                              <span className="text-muted-foreground font-mono">{res.elapsed_ms} ms</span>
                            </div>
                            <p className="text-muted-foreground">{res.message}</p>
                            {res.actual_preview && (
                              <div>
                                <span className="text-muted-foreground block mb-1">Your Output:</span>
                                <ResultTable data={res.actual_preview} />
                              </div>
                            )}
                            {!res.passed && res.expected_preview && (
                              <div>
                                <span className="text-muted-foreground block mb-1">Expected Output:</span>
                                <ResultTable data={res.expected_preview} />
                              </div>
                            )}
                          </div>
                        ))}

                        {!sampleOut && !currentQuestion.attempt_state?.feedback && (
                          <div className="text-center py-12 text-muted-foreground text-xs">
                            Click "Run Sample" to execute your SQL against the isolated sample dataset. Hidden grading tests run only when you submit.
                          </div>
                        )}
                      </>
                    )}
                  </TabsContent>
                </Tabs>
              </div>

              {/* Right panel: Monaco SQL editor */}
              <div className="lg:col-span-7 flex flex-col">
                <div className="flex items-center justify-between px-3 py-2 border-b bg-background">
                  <span className="text-xs font-mono text-muted-foreground">
                    {['dml', 'ddl'].includes(currentQuestion.question_type)
                      ? 'SQL Editor (Isolated SQLite 3 sandbox)'
                      : 'SQL Editor (SQLite 3 read-only sandbox)'}
                  </span>
                  <div className="flex gap-2">
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={handleRunSample}
                      disabled={isLocked || runningSample || submittingQuestion}
                    >
                      {runningSample ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : <Play className="w-3.5 h-3.5 mr-1" />}
                      Run Sample
                    </Button>
                    <Button
                      size="sm"
                      onClick={() => handleSubmitQuestion(currentQuestion, { timedOut: false })}
                      disabled={isLocked || submittingQuestion || runningSample}
                    >
                      {submittingQuestion ? <Loader2 className="w-3.5 h-3.5 mr-1 animate-spin" /> : <CheckCircle className="w-3.5 h-3.5 mr-1" />}
                      {isLocked ? 'Submitted' : 'Submit Question'}
                    </Button>
                  </div>
                </div>
                <div className="flex-1 min-h-[450px]">
                  <Editor
                    height="100%"
                    language="sql"
                    theme={theme === 'dark' ? 'vs-dark' : 'light'}
                    value={currentDraft.answer_text}
                    onChange={(val) => handleAnswerChange(currentQuestion.id, { answer_text: val ?? '' })}
                    options={{
                      readOnly: isLocked,
                      minimap: { enabled: false },
                      fontSize: 14,
                      wordWrap: 'on',
                      scrollBeyondLastLine: false,
                      automaticLayout: true,
                    }}
                  />
                </div>
              </div>
            </div>
          ) : currentQuestion.question_type === 'mcq' ? (
            <div className="p-6 space-y-6">
              <h2 className="text-xl font-semibold">{currentQuestion.prompt}</h2>
              <RadioGroup
                value={
                  currentDraft.selected_option !== null && currentDraft.selected_option !== undefined
                    ? String(currentDraft.selected_option)
                    : ''
                }
                disabled={isLocked}
                onValueChange={(val) => handleAnswerChange(currentQuestion.id, { selected_option: parseInt(val, 10) })}
                className="space-y-3"
              >
                {(currentQuestion.options || []).map((opt, idx) => (
                  <div
                    key={idx}
                    className={cn(
                      'flex items-center space-x-2 border rounded-lg p-4 transition-colors',
                      currentDraft.selected_option === idx ? 'bg-primary/5 border-primary' : 'hover:bg-muted'
                    )}
                  >
                    <RadioGroupItem value={String(idx)} id={`sql-opt-${idx}`} />
                    <Label htmlFor={`sql-opt-${idx}`} className="flex-1 cursor-pointer font-normal">
                      {opt}
                    </Label>
                  </div>
                ))}
              </RadioGroup>
              <Button
                onClick={() => handleSubmitQuestion(currentQuestion, { timedOut: false })}
                disabled={isLocked || submittingQuestion}
              >
                {submittingQuestion ? <Loader2 className="w-4 h-4 mr-2 animate-spin" /> : null}
                {isLocked ? 'Submitted' : 'Lock & Submit Question'}
              </Button>
            </div>
          ) : (
            <div className="p-6 space-y-4">
              <h2 className="text-xl font-semibold">{currentQuestion.prompt}</h2>
              {currentQuestion.grading_criteria && (
                <p className="text-xs text-muted-foreground bg-muted/40 p-3 rounded">
                  Grading criteria: {currentQuestion.grading_criteria}
                </p>
              )}
              <Textarea
                rows={7}
                disabled={isLocked}
                value={currentDraft.answer_text}
                onChange={(e) => handleAnswerChange(currentQuestion.id, { answer_text: e.target.value })}
                placeholder="Write your answer addressing the grading criteria..."
              />
              {currentQuestion.attempt_state?.feedback && (
                <p className="text-sm text-muted-foreground">
                  Feedback: {currentQuestion.attempt_state.feedback.summary}
                </p>
              )}
              <Button
                onClick={() => handleSubmitQuestion(currentQuestion, { timedOut: false })}
                disabled={isLocked || submittingQuestion}
              >
                {submittingQuestion ? <Loader2 className="w-4 h-4 mr-2 animate-spin" /> : null}
                {isLocked ? 'Submitted' : 'Lock & Submit Question'}
              </Button>
            </div>
          )}
        </CardContent>

        <CardFooter className="border-t bg-muted/10 p-4 flex justify-between">
          <Button
            variant="outline"
            onClick={() => navigateToQuestion(currentIndex - 1)}
            disabled={currentIndex === 0 || isSubmittingAttempt}
          >
            Previous
          </Button>
          {currentIndex < questions.length - 1 ? (
            <Button onClick={() => navigateToQuestion(currentIndex + 1)} disabled={isSubmittingAttempt}>
              Next Question
            </Button>
          ) : (
            <Button onClick={() => setShowConfirmSubmit(true)} disabled={isSubmittingAttempt}>
              Submit Practice
            </Button>
          )}
        </CardFooter>
      </Card>

      <AlertDialog open={showConfirmSubmit} onOpenChange={setShowConfirmSubmit}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Submit SQL Practice?</AlertDialogTitle>
            <AlertDialogDescription>
              Submitting will lock and grade all remaining questions against the configured criteria and hidden test cases. ({completedCount} of {questions.length} already locked.)
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction onClick={() => handleFinalizeAttempt()}>Submit</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}
