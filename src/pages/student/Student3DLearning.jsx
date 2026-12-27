import React, { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '@/contexts/AuthContext';
import { learning3dAPI } from '@/services/api';
import LessonViewer from '@/components/learning3d/LessonViewer';
import { PageHeader } from '@/components/ui/page-header';
import { StatCard } from '@/components/ui/stat-card';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import {
  ArrowLeft,
  ArrowRight,
  BookOpen,
  Box,
  CheckCircle2,
  Loader2,
  Lock,
  Play,
  Sparkles,
} from 'lucide-react';

export default function Student3DLearning() {
  const { lessonId } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();

  const [lessons, setLessons] = useState([]);
  const [selectedLesson, setSelectedLesson] = useState(null);
  const [loading, setLoading] = useState(true);
  const [accessError, setAccessError] = useState('');

  const loadList = useCallback(async () => {
    setLoading(true);
    setAccessError('');
    try {
      const res = await learning3dAPI.getLessons();
      setLessons(res.data?.data || []);
    } catch (error) {
      setAccessError(error?.response?.data?.message || 'Failed to load assigned 3D Learning lessons.');
    } finally {
      setLoading(false);
    }
  }, []);

  const loadLessonDetail = useCallback(async (id) => {
    setLoading(true);
    setAccessError('');
    try {
      const res = await learning3dAPI.getLesson(id);
      const data = res.data?.data;
      if (!data) throw new Error('3D Learning lesson not found');
      setSelectedLesson(data);
    } catch (error) {
      setSelectedLesson(null);
      setAccessError(error?.response?.data?.message || 'You are not authorized to access this 3D Learning lesson.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (lessonId) {
      loadLessonDetail(lessonId);
    } else {
      setSelectedLesson(null);
      loadList();
    }
  }, [lessonId, loadList, loadLessonDetail]);

  if (loading) {
    return (
      <div className="flex flex-col items-center justify-center min-h-[55vh] gap-3">
        <Loader2 className="w-8 h-8 animate-spin text-primary" />
        <p className="text-sm text-muted-foreground">Loading 3D Learning environment...</p>
      </div>
    );
  }

  if (accessError) {
    return (
      <div className="max-w-xl mx-auto py-12">
        <Card className="p-6 text-center space-y-4">
          <Lock className="w-10 h-10 text-destructive mx-auto" />
          <h2 className="text-xl font-semibold">Access Restricted</h2>
          <p className="text-sm text-muted-foreground">{accessError}</p>
          <Button onClick={() => navigate('/student/3d-learning')} className="gap-2">
            <ArrowLeft className="w-4 h-4" />
            Back to 3D Learning Dashboard
          </Button>
        </Card>
      </div>
    );
  }

  // Interactive 3D Lab View for assigned lesson
  if (selectedLesson) {
    return (
      <LessonViewer
        lesson={selectedLesson}
        isStudent
        onBack={() => navigate('/student/3d-learning')}
        backLabel="Back to 3D Learning"
      />
    );
  }

  // Assigned Lessons Dashboard
  const completedCount = lessons.filter((l) => l.progress_status === 'completed').length;
  const totalSimPlays = lessons.reduce((sum, l) => sum + Number(l.simulation_plays || 0), 0);

  return (
    <div className="space-y-6 animate-fade-in">
      <PageHeader
        title="3D Learning Lab"
        description={`Interactive 3D models and working-principle simulations assigned for Semester ${user?.semester || ''}`}
      />

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard title="Assigned 3D Lessons" value={lessons.length} icon={Box} variant="primary" />
        <StatCard title="Completed Labs" value={completedCount} icon={CheckCircle2} variant="success" />
        <StatCard title="Simulation Runs" value={totalSimPlays} icon={Play} variant="accent" />
      </div>

      {lessons.length === 0 ? (
        <EmptyState
          icon={Box}
          title="No 3D Learning lessons assigned yet"
          description="Published interactive 3D lessons assigned to your semester or account will appear here."
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          {lessons.map((lesson) => {
            const status = lesson.progress_status || 'not_started';
            let hotspotsCount = 0;
            let attr = null;
            try {
              hotspotsCount = JSON.parse(lesson.hotspots_viewed_json || '[]').length;
            } catch {
              hotspotsCount = 0;
            }
            try {
              attr = lesson.attribution_json ? JSON.parse(lesson.attribution_json) : null;
            } catch {
              attr = null;
            }
            return (
              <Card key={lesson.id} className="flex flex-col justify-between border-border hover:shadow-md transition-shadow">
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <Badge variant="outline" className="text-xs">
                      <BookOpen className="w-3 h-3 mr-1" />
                      {lesson.subject}
                    </Badge>
                    <Badge
                      variant={status === 'completed' ? 'default' : 'secondary'}
                      className={
                        status === 'completed'
                          ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-500/30'
                          : ''
                      }
                    >
                      {status === 'completed' ? 'Completed' : status === 'in_progress' ? 'In Progress' : 'New'}
                    </Badge>
                  </div>
                  <CardTitle className="text-lg">{lesson.title}</CardTitle>
                  <CardDescription className="line-clamp-2">
                    {lesson.summary_explanation || `Explore ${lesson.object_name} in interactive 3D.`}
                  </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                  <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                    <span className="px-2 py-1 rounded bg-muted/40 border border-border">
                      Object: {lesson.object_name}
                    </span>
                    {Number(lesson.is_approximation) === 1 && (
                      <span className="px-2 py-1 rounded bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-500/30">
                        3D Approximation
                      </span>
                    )}
                    {attr?.license_label && (
                      <span className="px-2 py-1 rounded bg-muted/40 border border-border truncate max-w-[210px]">
                        {attr.author_name ? `${attr.author_name} • ` : ''}{attr.license_label}
                      </span>
                    )}
                    {hotspotsCount > 0 && (
                      <span className="px-2 py-1 rounded bg-muted/40 border border-border">
                        {hotspotsCount} hotspots viewed
                      </span>
                    )}
                  </div>

                  <Button
                    className="w-full gap-2"
                    onClick={() => navigate(`/student/3d-learning/${lesson.id}`)}
                  >
                    <Sparkles className="w-4 h-4" />
                    Open Interactive 3D Lab
                    <ArrowRight className="w-4 h-4 ml-auto" />
                  </Button>
                </CardContent>
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
