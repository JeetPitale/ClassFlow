import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '@/contexts/AuthContext';
import { quizAPI } from '@/services/api';
import { PageHeader } from '@/components/ui/page-header';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
  ArrowRight,
  Award,
  BookOpen,
  Calendar,
  CheckCircle2,
  ClipboardCheck,
  Clock,
  FileBarChart,
  HelpCircle,
  Loader2,
  ShieldCheck,
} from 'lucide-react';

export default function StudentQuizzes() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [quizzes, setQuizzes] = useState([]);
  const [attempts, setAttempts] = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const fetchData = async () => {
      try {
        const [qRes, aRes] = await Promise.all([
          quizAPI.getAll(),
          quizAPI.getMyAttempts(),
        ]);
        setQuizzes(qRes.data?.data || []);
        setAttempts(aRes.data?.data || []);
      } catch (error) {
        console.error('Failed to fetch quizzes:', error);
      } finally {
        setLoading(false);
      }
    };

    if (user) {
      fetchData();
    }
  }, [user]);

  const completedQuizIds = new Set(attempts.map((a) => a.quiz_id));
  const pendingQuizzes = quizzes.filter((q) => !completedQuizIds.has(q.id));

  if (loading) {
    return (
      <div className="flex justify-center py-12">
        <Loader2 className="w-8 h-8 animate-spin text-primary" />
      </div>
    );
  }

  return (
    <div className="space-y-6 animate-fade-in">
      <PageHeader
        title="Quizzes & Examinations"
        description={`Timed assessments and practice examinations for Semester ${user?.semester || ''}`}
      />

      <Tabs defaultValue="available" className="w-full">
        <TabsList>
          <TabsTrigger value="available">Available ({pendingQuizzes.length})</TabsTrigger>
          <TabsTrigger value="completed">Completed ({attempts.length})</TabsTrigger>
        </TabsList>

        <TabsContent value="available" className="mt-6">
          {pendingQuizzes.length === 0 ? (
            <EmptyState
              icon={ClipboardCheck}
              title="No pending quizzes"
              description="You have completed all available examinations for your semester."
            />
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              {pendingQuizzes.map((quiz) => {
                const negMarking = Number(quiz.negative_marking || 0);
                return (
                  <Card key={quiz.id} className="flex flex-col hover:shadow-md transition-shadow">
                    <CardHeader className="pb-3">
                      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <Badge variant="outline" className="text-xs">
                          <BookOpen className="w-3 h-3 mr-1" />
                          {quiz.subject || 'General'}
                        </Badge>
                        {quiz.difficulty && (
                          <Badge variant="secondary" className="text-xs">
                            {quiz.difficulty}
                          </Badge>
                        )}
                      </div>
                      <CardTitle className="text-xl">{quiz.title}</CardTitle>
                      <CardDescription className="line-clamp-2">
                        {quiz.description || 'Review examination guidelines before beginning.'}
                      </CardDescription>
                    </CardHeader>
                    <CardContent className="flex-1 flex flex-col justify-between space-y-4">
                      <div className="space-y-2.5 text-sm text-muted-foreground">
                        <div className="flex flex-wrap items-center gap-4">
                          <span className="flex items-center gap-1.5">
                            <Clock className="w-4 h-4 text-primary" />
                            {quiz.duration_minutes} mins
                          </span>
                          <span className="flex items-center gap-1.5">
                            <Award className="w-4 h-4 text-primary" />
                            {quiz.total_marks} marks
                          </span>
                          {Number(quiz.question_count) > 0 && (
                            <span className="flex items-center gap-1.5">
                              <HelpCircle className="w-4 h-4 text-primary" />
                              {quiz.question_count} Qs
                            </span>
                          )}
                        </div>
                        <div className="flex items-center gap-1.5 text-xs">
                          <ShieldCheck className="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                          <span>
                            Negative marking: {negMarking > 0 ? `-${negMarking} per wrong answer` : 'None'}
                          </span>
                        </div>
                        {quiz.scheduled_at && (
                          <div className="flex items-center gap-1.5 text-primary text-xs">
                            <Calendar className="w-4 h-4" />
                            Scheduled: {new Date(quiz.scheduled_at).toLocaleString()}
                          </div>
                        )}
                      </div>
                      <Button
                        className="w-full"
                        size="lg"
                        onClick={() => navigate(`/student/quiz/${quiz.id}/guidelines`)}
                      >
                        View Guidelines &amp; Start
                        <ArrowRight className="w-4 h-4 ml-2" />
                      </Button>
                    </CardContent>
                  </Card>
                );
              })}
            </div>
          )}
        </TabsContent>

        <TabsContent value="completed" className="mt-6">
          {attempts.length === 0 ? (
            <EmptyState
              icon={CheckCircle2}
              title="No completed examinations"
              description="Examinations you complete will appear here with your marks and review breakdown."
            />
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              {attempts.map((attempt) => {
                const maxMarks = Number(attempt.max_marks || attempt.total_marks || 0);
                const pct = maxMarks > 0
                  ? Math.round((Number(attempt.score) / maxMarks) * 100)
                  : 0;
                return (
                  <Card key={attempt.id} className="bg-muted/20 flex flex-col justify-between">
                    <CardHeader className="pb-3">
                      <div className="flex justify-between items-start gap-2">
                        <div>
                          {attempt.subject && (
                            <Badge variant="outline" className="mb-2 text-xs">
                              {attempt.subject}
                            </Badge>
                          )}
                          <CardTitle className="text-lg">{attempt.quiz_title}</CardTitle>
                        </div>
                        <Badge variant="secondary" className="bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 shrink-0">
                          Completed
                        </Badge>
                      </div>
                      <CardDescription>
                        Submitted: {new Date(attempt.submitted_at).toLocaleDateString()}
                      </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                      <div className="flex items-center justify-between p-3.5 rounded-lg bg-background border border-border">
                        <div>
                          <span className="text-xs font-medium text-muted-foreground block">
                            Score Obtained
                          </span>
                          <span className="text-xl font-bold text-primary">
                            {attempt.score} / {maxMarks}
                          </span>
                        </div>
                        <div className="text-right">
                          <span className="text-xs font-medium text-muted-foreground block">
                            Percentage
                          </span>
                          <span className="text-lg font-bold">{pct}%</span>
                        </div>
                      </div>

                      <Button
                        variant="outline"
                        className="w-full gap-2"
                        onClick={() => navigate(`/student/quiz/${attempt.quiz_id}`)}
                      >
                        <FileBarChart className="w-4 h-4" />
                        View Detailed Results
                      </Button>
                    </CardContent>
                  </Card>
                );
              })}
            </div>
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}
