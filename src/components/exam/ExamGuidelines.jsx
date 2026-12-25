import React, { useState } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Separator } from '@/components/ui/separator';
import {
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  Award,
  BookOpen,
  CheckCircle2,
  Clock,
  Compass,
  FileText,
  HelpCircle,
  Loader2,
  RefreshCw,
  ShieldAlert,
  Timer,
} from 'lucide-react';

const QUESTION_TYPE_LABELS = {
  multiple_choice: 'Multiple Choice Questions (MCQ)',
  true_false: 'True or False',
  fill_in_blank: 'Fill in the Blanks',
  assertion_reasoning: 'Assertion & Reasoning',
  competency_based: 'Competency-Based Questions',
  short_answer: 'Short Answer Questions',
  sql_query: 'SQL Query Execution',
  theory: 'Conceptual / Theory',
};

/**
 * Dedicated Pre-Examination Instructions & Guidelines page rendered before a quiz or timed assessment begins.
 * Keeps the timer paused until the student checks the mandatory declaration and clicks "Start Examination".
 */
export default function ExamGuidelines({
  exam,
  onStart,
  onBack,
  isStarting = false,
  backLabel = 'Back',
}) {
  const [accepted, setAccepted] = useState(false);

  if (!exam) return null;

  const {
    title,
    subject = 'General',
    description = '',
    totalQuestions = 0,
    maxMarks = 0,
    durationMinutes = null,
    perQuestionTimed = false,
    difficulty = null,
    negativeMarking = 0,
    easyPercentage = null,
    moderatePercentage = null,
    questionTypeBreakdown = [],
    randomizeQuestions = false,
    randomizeOptions = false,
    customInstructions = [],
    tabSwitchPolicy = 'Leaving or switching away from the examination tab may automatically submit your attempt under ClassFlow exam integrity rules.',
  } = exam;

  const hasNegativeMarking = Number(negativeMarking) > 0;
  const durationLabel = perQuestionTimed
    ? durationMinutes && Number(durationMinutes) > 0
      ? `${durationMinutes} mins (per-question)`
      : 'Per-question timer'
    : durationMinutes && Number(durationMinutes) > 0
      ? `${durationMinutes} minutes`
      : 'Untimed';

  return (
    <div className="max-w-4xl mx-auto space-y-6 animate-fade-in pb-10">
      {/* Top Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button variant="ghost" onClick={onBack} disabled={isStarting} className="gap-2">
          <ArrowLeft className="w-4 h-4" />
          {backLabel}
        </Button>
        <Badge variant="outline" className="px-3 py-1 text-xs font-medium">
          Pre-Examination Guidelines
        </Badge>
      </div>

      {/* Exam Header Summary Card */}
      <Card className="border-border shadow-card overflow-hidden">
        <CardHeader className="bg-muted/30 border-b border-border/60 pb-5">
          <div className="flex flex-wrap items-center gap-2 mb-2">
            <Badge className="bg-primary/10 text-primary hover:bg-primary/15 border border-primary/20">
              <BookOpen className="w-3.5 h-3.5 mr-1.5" />
              {subject}
            </Badge>
            {difficulty && (
              <Badge variant="secondary">
                Difficulty: {difficulty}
              </Badge>
            )}
            <Badge
              variant="outline"
              className={
                hasNegativeMarking
                  ? 'border-destructive/40 text-destructive bg-destructive/5'
                  : 'border-emerald-500/40 text-emerald-700 dark:text-emerald-400 bg-emerald-500/5'
              }
            >
              Negative Marking: {hasNegativeMarking ? `-${negativeMarking} per wrong answer` : 'None'}
            </Badge>
          </div>

          <CardTitle className="text-2xl sm:text-3xl font-bold tracking-tight">
            {title}
          </CardTitle>
          {description && (
            <CardDescription className="text-sm sm:text-base mt-1.5">
              {description}
            </CardDescription>
          )}
        </CardHeader>

        <CardContent className="p-6 space-y-6">
          {/* Core Examination Parameters Grid */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div className="rounded-lg border border-border bg-card p-3.5">
              <div className="flex items-center gap-2 text-xs text-muted-foreground mb-1">
                <HelpCircle className="w-4 h-4 text-primary" />
                Total Questions
              </div>
              <p className="text-xl font-bold">{totalQuestions}</p>
            </div>
            <div className="rounded-lg border border-border bg-card p-3.5">
              <div className="flex items-center gap-2 text-xs text-muted-foreground mb-1">
                <Award className="w-4 h-4 text-primary" />
                Maximum Marks
              </div>
              <p className="text-xl font-bold">{maxMarks}</p>
            </div>
            <div className="rounded-lg border border-border bg-card p-3.5">
              <div className="flex items-center gap-2 text-xs text-muted-foreground mb-1">
                <Clock className="w-4 h-4 text-primary" />
                Duration
              </div>
              <p className="text-xl font-bold">{durationLabel}</p>
            </div>
            <div className="rounded-lg border border-border bg-card p-3.5">
              <div className="flex items-center gap-2 text-xs text-muted-foreground mb-1">
                <ShieldAlert className="w-4 h-4 text-primary" />
                Negative Marking
              </div>
              <p className="text-xl font-bold">
                {hasNegativeMarking ? `-${negativeMarking}` : 'None (0)'}
              </p>
            </div>
          </div>

          {/* Question Types & Marking Scheme */}
          <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h3 className="text-base font-semibold flex items-center gap-2">
                <FileText className="w-4 h-4 text-primary" />
                Question Types &amp; Marking Scheme
              </h3>
              {(easyPercentage !== null || moderatePercentage !== null) && (
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                  {Number(easyPercentage) > 0 && (
                    <Badge variant="outline">Easy: {easyPercentage}%</Badge>
                  )}
                  {Number(moderatePercentage) > 0 && (
                    <Badge variant="outline">Moderate: {moderatePercentage}%</Badge>
                  )}
                </div>
              )}
            </div>

            {questionTypeBreakdown.length > 0 ? (
              <div className="rounded-lg border border-border overflow-hidden">
                <div className="grid grid-cols-12 bg-muted/50 px-4 py-2.5 text-xs font-semibold text-muted-foreground">
                  <div className="col-span-6 sm:col-span-7">Question Type</div>
                  <div className="col-span-3 sm:col-span-2 text-right">Questions</div>
                  <div className="col-span-3 text-right">Marks</div>
                </div>
                <div className="divide-y divide-border">
                  {questionTypeBreakdown.map((item) => (
                    <div
                      key={item.type}
                      className="grid grid-cols-12 px-4 py-2.5 text-sm items-center bg-card"
                    >
                      <div className="col-span-6 sm:col-span-7 font-medium">
                        {QUESTION_TYPE_LABELS[item.type] || item.type}
                      </div>
                      <div className="col-span-3 sm:col-span-2 text-right text-muted-foreground">
                        {item.count}
                      </div>
                      <div className="col-span-3 text-right font-medium">
                        {item.marks}
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            ) : (
              <p className="text-sm text-muted-foreground">
                Each question carries the marks indicated on the question card.
              </p>
            )}

            <p className="text-xs text-muted-foreground">
              {hasNegativeMarking
                ? `Incorrect answers deduct ${negativeMarking} marks per question. Unanswered questions earn 0 marks.`
                : 'There is no negative marking for incorrect or unanswered questions.'}
              {(randomizeQuestions || randomizeOptions) &&
                ' Questions and/or answer choices may be randomized per examination session.'}
            </p>
          </div>

          <Separator />

          {/* Guidelines Grid */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {/* General Examination Rules */}
            <div className="rounded-lg border border-border bg-muted/20 p-4 space-y-2.5">
              <h3 className="text-sm font-semibold flex items-center gap-2">
                <CheckCircle2 className="w-4 h-4 text-primary" />
                General Examination Rules &amp; Instructions
              </h3>
              <ul className="text-sm text-muted-foreground space-y-1.5 list-disc pl-5">
                <li>
                  Read each question carefully before selecting or entering your response.
                </li>
                <li>
                  Attempt the examination independently using only permitted materials.
                </li>
                <li>
                  {tabSwitchPolicy}
                </li>
                {customInstructions.map((line, idx) => (
                  <li key={idx}>{line}</li>
                ))}
              </ul>
            </div>

            {/* Navigation & Submission Guidelines */}
            <div className="rounded-lg border border-border bg-muted/20 p-4 space-y-2.5">
              <h3 className="text-sm font-semibold flex items-center gap-2">
                <Compass className="w-4 h-4 text-primary" />
                Navigation &amp; Answer Submission
              </h3>
              <ul className="text-sm text-muted-foreground space-y-1.5 list-disc pl-5">
                <li>
                  Use the <strong>Question Navigation Palette</strong> or{' '}
                  <strong>Previous / Next</strong> buttons to move between questions.
                </li>
                <li>
                  Your selected or typed responses are saved automatically as you work.
                </li>
                <li>
                  Click <strong>Submit Examination</strong> when ready; a confirmation dialog will summarize answered and unanswered questions before final submission.
                </li>
                <li>
                  Once submitted, detailed scores, topic performance, and answer explanations will be shown.
                </li>
              </ul>
            </div>

            {/* Timer & Auto-Submit Guidelines */}
            <div className="rounded-lg border border-border bg-muted/20 p-4 space-y-2.5">
              <h3 className="text-sm font-semibold flex items-center gap-2">
                <Timer className="w-4 h-4 text-primary" />
                Timer &amp; Automatic Submission
              </h3>
              <ul className="text-sm text-muted-foreground space-y-1.5 list-disc pl-5">
                <li>
                  The countdown timer starts <strong>only after</strong> you click{' '}
                  <strong>Start Examination</strong> below.
                </li>
                <li>
                  For timed examinations, your answers will be{' '}
                  <strong>submitted automatically when the timer expires</strong>.
                </li>
                <li>
                  Keep an eye on the live timer displayed in the examination header.
                </li>
              </ul>
            </div>

            {/* Refresh / Leaving Page Guidelines */}
            <div className="rounded-lg border border-border bg-muted/20 p-4 space-y-2.5">
              <h3 className="text-sm font-semibold flex items-center gap-2">
                <RefreshCw className="w-4 h-4 text-primary" />
                Refreshing or Leaving the Examination Page
              </h3>
              <ul className="text-sm text-muted-foreground space-y-1.5 list-disc pl-5">
                <li>
                  Avoid refreshing, closing the browser tab, or navigating away during an active examination.
                </li>
                <li>
                  Refreshing the page <strong>does not reset or pause</strong> the remaining examination timer; saved responses are preserved on the server.
                </li>
                <li>
                  Ensure a stable internet connection before beginning.
                </li>
              </ul>
            </div>
          </div>

          {/* Mandatory Alert Reminder */}
          <Alert className="border-amber-500/40 bg-amber-500/10 text-foreground">
            <AlertTriangle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
            <AlertTitle className="text-sm font-semibold">Important Notice</AlertTitle>
            <AlertDescription className="text-xs sm:text-sm text-muted-foreground">
              The examination timer is currently paused and will begin immediately once you confirm the declaration and click <strong>Start Examination</strong>.
            </AlertDescription>
          </Alert>

          {/* Mandatory Acceptance & Start Button */}
          <div className="rounded-xl border border-border bg-card p-4 sm:p-5 space-y-4">
            <label
              htmlFor="exam-guidelines-accept"
              className="flex items-start gap-3 cursor-pointer select-none"
            >
              <Checkbox
                id="exam-guidelines-accept"
                checked={accepted}
                onCheckedChange={(checked) => setAccepted(Boolean(checked))}
                disabled={isStarting}
                className="mt-0.5"
              />
              <span className="text-sm sm:text-base font-medium leading-snug">
                I have read and understood all the examination instructions and guidelines.
              </span>
            </label>

            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-end gap-3 pt-1">
              <Button
                variant="outline"
                onClick={onBack}
                disabled={isStarting}
                className="sm:w-auto w-full"
              >
                Cancel
              </Button>
              <Button
                size="lg"
                disabled={!accepted || isStarting}
                onClick={onStart}
                className="sm:w-auto w-full gap-2"
              >
                {isStarting ? (
                  <>
                    <Loader2 className="w-4 h-4 animate-spin" />
                    Starting Examination...
                  </>
                ) : (
                  <>
                    Start Examination
                    <ArrowRight className="w-4 h-4" />
                  </>
                )}
              </Button>
            </div>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
