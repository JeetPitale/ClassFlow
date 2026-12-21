import { useState, useEffect, useCallback } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  Database,
  Clock,
  Award,
  CheckCircle,
  XCircle,
  ArrowRight,
  Eye,
  BookOpen,
  AlertCircle,
  Loader2,
} from 'lucide-react';
import { PageHeader } from '@/components/ui/page-header';
import { StatCard } from '@/components/ui/stat-card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { ScrollArea } from '@/components/ui/scroll-area';
import { sqlPracticeAPI } from '@/services/api';
import { useToast } from '@/hooks/use-toast';
import { format } from 'date-fns';
import { cn } from '@/lib/utils';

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

function formatTotalMinutes(seconds) {
  const mins = Math.ceil((Number(seconds) || 0) / 60);
  return `${mins} min`;
}

function ResultTable({ data }) {
  if (!data || !Array.isArray(data.columns)) return null;
  return (
    <div className="overflow-x-auto border rounded-md bg-background">
      <table className="w-full text-xs font-mono">
        <thead className="bg-muted">
          <tr>
            {data.columns.map((col, idx) => (
              <th key={idx} className="px-2 py-1 text-left font-semibold border-b whitespace-nowrap">
                {col}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.rows.length === 0 ? (
            <tr>
              <td colSpan={Math.max(1, data.columns.length)} className="px-2 py-1.5 text-muted-foreground italic">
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

export default function StudentSqlPractice() {
  const navigate = useNavigate();
  const { toast } = useToast();

  const [sets, setSets] = useState([]);
  const [attempts, setAttempts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [reviewOpen, setReviewOpen] = useState(false);
  const [reviewData, setReviewData] = useState(null);
  const [loadingReview, setLoadingReview] = useState(false);

  const fetchData = useCallback(async () => {
    setLoading(true);
    try {
      const [setsRes, attemptsRes] = await Promise.all([
        sqlPracticeAPI.getSets(),
        sqlPracticeAPI.getMyAttempts(),
      ]);
      if (setsRes.data.success) setSets(setsRes.data.data || []);
      if (attemptsRes.data.success) setAttempts(attemptsRes.data.data || []);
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
    fetchData();
  }, [fetchData]);

  const completedAttempts = attempts.filter((a) => a.status !== 'in_progress');
  const completedSetIds = new Set(completedAttempts.map((a) => Number(a.set_id)));
  const availableSets = sets.filter((s) => !completedSetIds.has(Number(s.id)));

  const avgPercent =
    completedAttempts.length > 0
      ? Math.round(
          completedAttempts.reduce((sum, a) => sum + Number(a.percentage || 0), 0) /
            completedAttempts.length
        )
      : 0;

  const bestPercent =
    completedAttempts.length > 0
      ? Math.max(...completedAttempts.map((a) => Number(a.percentage || 0)))
      : 0;

  const openReview = async (attemptId) => {
    setReviewOpen(true);
    setLoadingReview(true);
    setReviewData(null);
    try {
      const res = await sqlPracticeAPI.getAttemptResults(attemptId);
      if (res.data.success) {
        setReviewData(res.data.data);
      }
    } catch (error) {
      toast({
        title: 'Error',
        description: error.response?.data?.message || 'Could not load results.',
        variant: 'destructive',
      });
      setReviewOpen(false);
    } finally {
      setLoadingReview(false);
    }
  };

  if (loading) {
    return (
      <div className="page-container flex justify-center py-12">
        <Loader2 className="w-8 h-8 animate-spin text-muted-foreground" />
      </div>
    );
  }

  return (
    <div className="page-container">
      <PageHeader
        title="SQL Practice"
        description="Complete timed SQL practice sets published for your semester."
      />

      <Tabs defaultValue="available" className="space-y-6">
        <TabsList>
          <TabsTrigger value="available" className="gap-2">
            <Database className="w-4 h-4" />
            Available Sets
          </TabsTrigger>
          <TabsTrigger value="completed" className="gap-2">
            <CheckCircle className="w-4 h-4" />
            Completed & Results
          </TabsTrigger>
        </TabsList>

        <TabsContent value="available" className="space-y-4">
          {availableSets.length === 0 ? (
            <div className="text-center py-12 text-muted-foreground bg-muted/30 rounded-lg">
              <Database className="w-12 h-12 mx-auto mb-4 opacity-50" />
              <p>No published SQL Practice sets available for your semester right now.</p>
            </div>
          ) : (
            availableSets.map((set, index) => {
              const isInProgress = set.attempt_status === 'in_progress';
              return (
                <div
                  key={set.id}
                  className="card-elevated animate-slide-up"
                  style={{ animationDelay: `${index * 40}ms` }}
                >
                  <div className="p-6 flex flex-col md:flex-row gap-6">
                    <div className="flex-1 space-y-4">
                      <div className="space-y-1">
                        <div className="flex items-center gap-3 flex-wrap">
                          <h3 className="text-xl font-semibold">{set.title}</h3>
                          <Badge
                            variant="secondary"
                            className={
                              isInProgress
                                ? 'bg-warning/10 text-warning'
                                : 'bg-info/10 text-info'
                            }
                          >
                            {isInProgress ? 'In Progress' : 'Available'}
                          </Badge>
                          <Badge variant="outline">Semester {set.semester}</Badge>
                        </div>
                        <p className="text-muted-foreground">
                          {set.description || 'Timed SQL practice set with isolated per-question grading.'}
                        </p>
                      </div>

                      <div className="flex flex-wrap gap-4 text-sm text-muted-foreground">
                        <div className="flex items-center gap-1.5">
                          <Clock className="w-4 h-4" />
                          {formatTotalMinutes(set.total_time_seconds)} total (per-question timers)
                        </div>
                        <div className="flex items-center gap-1.5">
                          <AlertCircle className="w-4 h-4 text-primary" />
                          {set.question_count || 0} Questions
                        </div>
                        <div className="flex items-center gap-1.5">
                          <Award className="w-4 h-4" />
                          {Number(set.total_points || 0)} Points
                        </div>
                      </div>
                    </div>

                    <div className="flex flex-col justify-center min-w-[200px] gap-3 pt-4 md:pt-0 md:border-l md:pl-6">
                      <Button
                        className="w-full"
                        size="lg"
                        onClick={() => navigate(`/student/sql-practice/${set.id}`)}
                      >
                        {isInProgress ? 'Resume Practice' : 'Start Practice'}
                        <ArrowRight className="w-4 h-4 ml-2" />
                      </Button>
                    </div>
                  </div>
                </div>
              );
            })
          )}
        </TabsContent>

        <TabsContent value="completed" className="space-y-6">
          {/* Overview Stats matching StudentMarks.jsx */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <StatCard title="SQL Practice Average" value={`${avgPercent}%`} icon={Award} />
            <StatCard title="Completed Sets" value={completedAttempts.length} icon={BookOpen} />
            <StatCard title="Best Score" value={`${bestPercent}%`} icon={CheckCircle} />
          </div>

          {completedAttempts.length === 0 ? (
            <div className="text-center py-12 text-muted-foreground bg-muted/30 rounded-lg">
              <CheckCircle className="w-12 h-12 mx-auto mb-4 opacity-50" />
              <p>You haven't completed any SQL Practice sets yet.</p>
            </div>
          ) : (
            <div className="space-y-4">
              {completedAttempts.map((attempt, index) => {
                const percentage = Number(attempt.percentage || 0);
                const grade = getGradeBadge(percentage);
                return (
                  <div
                    key={attempt.id}
                    className="card-elevated p-5 animate-slide-up"
                    style={{ animationDelay: `${index * 40}ms` }}
                  >
                    <div className="flex items-start justify-between gap-4">
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center gap-2 flex-wrap">
                          <h4 className="font-medium text-foreground">{attempt.set_title}</h4>
                          <Badge variant="outline" className="text-xs">
                            Sem {attempt.semester}
                          </Badge>
                          {attempt.status === 'tab_switch_submitted' && (
                            <Badge variant="secondary" className="bg-destructive/10 text-destructive text-xs">
                              Auto-submitted (tab switch)
                            </Badge>
                          )}
                          {attempt.status === 'timed_out' && (
                            <Badge variant="secondary" className="bg-warning/10 text-warning text-xs">
                              Timed out
                            </Badge>
                          )}
                        </div>
                        <span className="text-xs text-muted-foreground block mt-1">
                          Completed{' '}
                          {attempt.submitted_at
                            ? format(new Date(attempt.submitted_at * 1000), 'MMM d, yyyy HH:mm')
                            : '—'}
                        </span>
                      </div>
                      <div className="text-right flex-shrink-0 flex flex-col items-end gap-2">
                        <div className="flex items-center gap-2 justify-end">
                          <span className={`text-2xl font-bold ${getGradeColor(percentage)}`}>
                            {Number(attempt.score || 0)}
                          </span>
                          <span className="text-muted-foreground">/ {Number(attempt.max_score || 0)}</span>
                        </div>
                        <Badge variant="secondary" className={grade.color}>
                          {percentage}% • Grade {grade.grade}
                        </Badge>
                        <Button variant="outline" size="sm" onClick={() => openReview(attempt.id)}>
                          <Eye className="w-4 h-4 mr-1" />
                          Review
                        </Button>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </TabsContent>
      </Tabs>

      {/* Results Review Dialog matching StudentMarks.jsx */}
      <Dialog open={reviewOpen} onOpenChange={setReviewOpen}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>SQL Practice Review: {reviewData?.set?.title}</DialogTitle>
            <DialogDescription className="text-sm text-muted-foreground">
              Per-question marks, correct SQL query, sample output, and feedback. Hidden test cases and source PDFs remain private.
            </DialogDescription>
          </DialogHeader>
          {loadingReview || !reviewData ? (
            <div className="flex justify-center py-8">
              <Loader2 className="w-6 h-6 animate-spin text-muted-foreground" />
            </div>
          ) : (
            <>
              <ScrollArea className="max-h-[60vh]">
                <div className="space-y-4 pr-4">
                  {reviewData.questions.map((q, index) => {
                    const isFull = Number(q.score) >= Number(q.max_score) && Number(q.max_score) > 0;
                    const isPartial = Number(q.score) > 0 && Number(q.score) < Number(q.max_score);
                    return (
                      <div
                        key={q.question_id}
                        className={cn(
                          'p-4 rounded-lg border',
                          isFull
                            ? 'bg-success/5 border-success/20'
                            : isPartial
                            ? 'bg-warning/5 border-warning/20'
                            : 'bg-destructive/5 border-destructive/20'
                        )}
                      >
                        <div className="flex items-start gap-3">
                          {isFull ? (
                            <CheckCircle className="w-5 h-5 text-success flex-shrink-0 mt-0.5" />
                          ) : (
                            <XCircle className="w-5 h-5 text-destructive flex-shrink-0 mt-0.5" />
                          )}
                          <div className="flex-1 min-w-0 space-y-2">
                            <div className="flex items-start justify-between gap-2">
                              <p className="font-medium text-foreground">
                                Q{index + 1}. {q.prompt}
                              </p>
                              <Badge variant="outline" className="flex-shrink-0">
                                {Number(q.score)} / {Number(q.max_score)}
                              </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                              {q.feedback?.summary || 'No feedback available.'}
                            </p>
                            {q.grading_criteria && (
                              <p className="text-xs text-muted-foreground">
                                Criteria: {q.grading_criteria}
                              </p>
                            )}
                            {q.feedback?.test_results?.length > 0 && (
                              <div className="flex flex-wrap gap-1.5 pt-1">
                                {q.feedback.test_results.map((tr, tIdx) => (
                                  <Badge
                                    key={tIdx}
                                    variant="secondary"
                                    className={
                                      tr.passed
                                        ? 'bg-success/10 text-success text-[11px]'
                                        : 'bg-destructive/10 text-destructive text-[11px]'
                                    }
                                  >
                                    {tr.name}: {tr.passed ? 'Passed' : tr.reason?.replace(/_/g, ' ') || 'Failed'}
                                  </Badge>
                                ))}
                              </div>
                            )}
                            {q.reference_sql && (
                              <div className="space-y-1 pt-2">
                                <span className="text-[11px] font-semibold text-success block">
                                  Correct SQL Query
                                </span>
                                <pre className="bg-success/5 border border-success/20 p-2 rounded-md text-xs font-mono overflow-x-auto whitespace-pre-wrap">
                                  {q.reference_sql}
                                </pre>
                              </div>
                            )}
                            {q.visible_expected_outputs?.length > 0 && (
                              <div className="space-y-2 pt-2">
                                {q.visible_expected_outputs.map((exp, eIdx) => {
                                  const matchingRes = (q.feedback?.test_results || []).find(
                                    (tr) => !tr.is_hidden && tr.name === exp.name && tr.actual_preview
                                  );
                                  return (
                                    <div key={eIdx} className={cn('grid gap-2', matchingRes ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1')}>
                                      <div className="space-y-1">
                                        <span className="text-[11px] font-semibold text-success block">
                                          Correct Output ({exp.name})
                                        </span>
                                        <ResultTable data={exp.expected_preview} />
                                      </div>
                                      {matchingRes && (
                                        <div className="space-y-1">
                                          <span className="text-[11px] font-semibold text-muted-foreground block">
                                            Your Output ({matchingRes.name})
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
                        </div>
                      </div>
                    );
                  })}
                </div>
              </ScrollArea>
              <div className="flex justify-between items-center pt-4 border-t">
                <div className="text-sm text-muted-foreground">
                  Full credit:{' '}
                  {reviewData.questions.filter((q) => Number(q.score) >= Number(q.max_score) && Number(q.max_score) > 0).length}{' '}
                  / {reviewData.questions.length}
                </div>
                <Badge className={getGradeBadge(Number(reviewData.attempt?.percentage || 0)).color}>
                  Score: {Number(reviewData.attempt?.score || 0)}/{Number(reviewData.attempt?.max_score || 0)}
                </Badge>
              </div>
            </>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
