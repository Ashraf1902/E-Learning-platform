<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\Lecture;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\StudentActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentPortalController extends Controller
{
    private function getStudent()
    {
        return auth()->user()->student;
    }

    private function draftFor(Student $student, Quiz $quiz): ?QuizAttempt
    {
        return QuizAttempt::where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->whereNull('completed_at')
            ->latest('id')
            ->first();
    }

    private function nextAttemptNumber(Student $student, Quiz $quiz): int
    {
        $max = (int) QuizAttempt::where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->max('attempt_number');

        return $max + 1;
    }

    public function index()
    {
        $student        = $this->getStudent();
        $lectures       = $student->lectures()->count();
        $attempts       = $student->completedAttempts()->count();
        $passed         = $student->completedAttempts()->where('passed', true)->count();
        $recentLectures = $student->lectures()->latest()->take(4)->get();
        $recentAttempts = $student->completedAttempts()->with('quiz')->latest('completed_at')->take(4)->get();

        return view('portal.dashboard', compact(
            'student', 'lectures', 'attempts', 'passed', 'recentLectures', 'recentAttempts'
        ));
    }

    public function lectures()
    {
        $student = $this->getStudent();

        // Subscribers see everything they're enrolled in; code-only students
        // see exactly the lectures their codes unlocked.
        if ($student->hasActiveSubscription()) {
            $lectures = $student->lectures()->paginate(10);
        } else {
            $lectures = Lecture::whereIn('id', $student->unlockedLectureIds())
                ->latest()
                ->paginate(10);
        }

        return view('portal.lectures', compact('lectures'));
    }

    public function showLecture(Lecture $lecture)
    {
        $student = $this->getStudent();

        if ($student->hasActiveSubscription()) {
            if (!$student->lectures->contains($lecture->id)) {
                abort(403, 'غير مسجل في هذه المحاضرة.');
            }
        } elseif (!$student->hasUnlockedLecture($lecture)) {
            abort(403, 'هذه المحاضرة غير مفتوحة لك. استخدم كود الفتح أو فعّل الاشتراك.');
        }

        $lecture->load('quizzes');
        $student->load(['completedAttempts.quiz']);

        StudentActivity::record(
            $student,
            'lecture_view',
            'شاهد محاضرة: ' . $lecture->title,
            ['lecture_id' => $lecture->id],
            auth()->user()
        );

        return view('portal.lecture-show', compact('lecture', 'student'));
    }

    public function quizzes()
    {
        $student = $this->getStudent();

        if ($student->hasActiveSubscription()) {
            $lectureIds = $student->lectures->pluck('id');

            $quizzes = Quiz::where('status', 'published')
                ->where(function ($q) use ($lectureIds) {
                    $q->whereIn('lecture_id', $lectureIds)->orWhereNull('lecture_id');
                })
                ->withCount('questions')
                ->with('lecture')
                ->paginate(10);
        } else {
            // No subscription: only quizzes of code-unlocked lectures.
            $quizzes = Quiz::where('status', 'published')
                ->whereIn('lecture_id', $student->unlockedLectureIds())
                ->withCount('questions')
                ->with('lecture')
                ->paginate(10);
        }

        $student->load(['completedAttempts.quiz', 'quizGrants']);
        $drafts = QuizAttempt::where('student_id', $student->id)
            ->whereNull('completed_at')
            ->get()
            ->keyBy('quiz_id');

        return view('portal.quizzes', compact('quizzes', 'student', 'drafts'));
    }

    public function takeQuiz(Quiz $quiz)
    {
        $student = $this->getStudent();
        $this->authorizeQuizAccess($student, $quiz);

        $quiz->load(['questions', 'lecture']);
        $draft = $this->draftFor($student, $quiz);

        if ($draft) {
            if ($draft->hasExpired()) {
                $this->finalizeAttempt($draft, $quiz, $draft->answers ?? [], true);

                return redirect()
                    ->route('portal.quizzes.results', ['quiz' => $quiz->id, 'attempt' => $draft->id])
                    ->with('info', 'انتهى وقت الاختبار وتم تسليم إجاباتك المحفوظة تلقائياً.');
            }

            return view('portal.quiz-take', compact('quiz', 'student', 'draft'))
                ->with('attempt', $draft);
        }

        $used    = $student->attemptsUsedFor($quiz);
        $allowed = $student->allowedAttemptsFor($quiz);

        if ($used >= $allowed) {
            $latest = $student->latestAttemptFor($quiz);

            return $latest
                ? redirect()->route('portal.results.review', $latest->id)
                    ->with('info', 'لقد استخدمت كل المحاولات المتاحة لهذا الاختبار.')
                : redirect()->route('portal.quizzes')
                    ->with('info', 'لا توجد محاولات متاحة لهذا الاختبار حالياً.');
        }

        $attempt = DB::transaction(function () use ($student, $quiz) {
            Student::whereKey($student->getKey())->lockForUpdate()->first();

            // Another tab may have created the draft a moment ago.
            if ($existing = $this->draftFor($student, $quiz)) {
                return $existing;
            }

            return QuizAttempt::create([
                'quiz_id'        => $quiz->id,
                'student_id'     => $student->id,
                'attempt_number' => $this->nextAttemptNumber($student, $quiz),
                'answers'        => [],
                'score'          => 0,
                'total_points'   => $quiz->totalPoints(),
                'passed'         => false,
                'needs_grading'  => $quiz->hasEssayQuestions(),
                'started_at'     => now(),
            ]);
        });

        StudentActivity::record(
            $student,
            'quiz_start',
            'بدأ اختبار: ' . $quiz->title,
            ['quiz_id' => $quiz->id, 'attempt_id' => $attempt->id],
            auth()->user()
        );

        return view('portal.quiz-take', compact('quiz', 'student'))
            ->with('attempt', $attempt);
    }

    private function authorizeQuizAccess($student, Quiz $quiz): void
    {
        if ($student->hasActiveSubscription()) {
            return;
        }

        if ($quiz->lecture_id && $student->hasUnlockedLecture($quiz->lecture)) {
            return;
        }

        abort(403, 'هذا الاختبار غير متاح لك حاليًا.');
    }

    /**
     * Persist the in-progress answers so a timeout or a crashed tab can still
     * grade exactly what the student had selected.
     */
    public function autosave(Request $request, Quiz $quiz)
    {
        $student = $this->getStudent();
        $this->authorizeQuizAccess($student, $quiz);

        $request->validate(['answers' => 'nullable|array']);

        $draft = $this->draftFor($student, $quiz);

        if (! $draft) {
            return response()->json(['ok' => false, 'message' => 'No active attempt.'], 404);
        }

        $draft->update(['answers' => $this->sanitizeAnswers($request->input('answers', []), $quiz)]);

        return response()->json([
            'ok'        => true,
            'saved_at'  => now()->toIso8601String(),
            'remaining' => $draft->secondsRemaining(),
        ]);
    }

    public function submitQuiz(Request $request, Quiz $quiz)
    {
        $request->validate([
            'answers'    => 'nullable|array',
            'attempt_id' => 'nullable|integer',
            'auto'       => 'nullable|boolean',
        ]);

        $student = $this->getStudent();
        $this->authorizeQuizAccess($student, $quiz);
        $quiz->load('questions');

        $answers = $this->sanitizeAnswers($request->input('answers', []), $quiz);

        $attempt = null;

        if ($request->filled('attempt_id')) {
            $attempt = QuizAttempt::where('id', $request->integer('attempt_id'))
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->first();
        }

        $attempt ??= $this->draftFor($student, $quiz);

        if (! $attempt) {
            $used    = $student->attemptsUsedFor($quiz);
            $allowed = $student->allowedAttemptsFor($quiz);

            if ($used >= $allowed) {
                $latest = $student->latestAttemptFor($quiz);

                return $latest
                    ? redirect()->route('portal.results.review', $latest->id)
                        ->with('info', 'لقد استخدمت كل المحاولات المتاحة لهذا الاختبار.')
                    : redirect()->route('portal.quizzes');
            }

            $attempt = new QuizAttempt([
                'quiz_id'        => $quiz->id,
                'student_id'     => $student->id,
                'attempt_number' => $this->nextAttemptNumber($student, $quiz),
                'started_at'     => now(),
            ]);
        }

        // Double clicks / duplicate beacons simply land on the same result.
        if (! $attempt->isDraft()) {
            return redirect()
                ->route('portal.quizzes.results', ['quiz' => $quiz->id, 'attempt' => $attempt->id])
                ->with('info', 'تم استلام إجاباتك بالفعل.');
        }

        $this->finalizeAttempt($attempt, $quiz, $answers, $request->boolean('auto'));

        return redirect()->route('portal.quizzes.results', [
            'quiz'    => $quiz->id,
            'attempt' => $attempt->id,
        ]);
    }

    private function sanitizeAnswers(array $answers, Quiz $quiz): array
    {
        $validIds = $quiz->questions->pluck('id')->all();
        $clean    = [];

        foreach ($answers as $questionId => $value) {
            if (in_array((int) $questionId, $validIds, true)) {
                $clean[(int) $questionId] = $value;
            }
        }

        return $clean;
    }

    private function finalizeAttempt(QuizAttempt $attempt, Quiz $quiz, array $answers, bool $auto = false): QuizAttempt
    {
        [$score, $total, $needsGrading, $snapshot] = QuizController::gradeAnswers($quiz, $answers);

        $percentage = $total > 0 ? round(($score / $total) * 100) : 0;

        $attempt->fill([
            'answers'        => $answers,
            'answer_snapshot' => $snapshot,
            'score'          => $score,
            'total_points'   => $total,
            'passed'         => ! $needsGrading && $percentage >= $quiz->pass_score,
            'needs_grading'  => $needsGrading,
            'started_at'     => $attempt->started_at ?? now(),
            'completed_at'   => now(),
        ])->save();

        StudentActivity::record(
            $attempt->student,
            'quiz_submit',
            ($auto ? 'تسليم تلقائي لاختبار: ' : 'سلّم اختبار: ') . $quiz->title,
            [
                'quiz_id'    => $quiz->id,
                'attempt_id' => $attempt->id,
                'score'      => $score,
                'total'      => $total,
                'auto'       => $auto,
            ],
            auth()->user()
        );

        return $attempt;
    }

    public function results(Quiz $quiz, QuizAttempt $attempt)
    {
        $this->authorizeQuizAccess($this->getStudent(), $quiz);

        if ($attempt->quiz_id !== $quiz->id || $attempt->student_id !== $this->getStudent()->id) {
            abort(403, 'ليس لديك صلاحية الوصول.');
        }

        if ($attempt->isDraft()) {
            return redirect()->route('portal.quizzes.take', $quiz);
        }

        $quiz->load('questions');
        $attempt->load('student');
        return view('portal.quiz-results', compact('quiz', 'attempt'));
    }

    public function myResults()
    {
        $student  = $this->getStudent();
        $attempts = $student->completedAttempts()->with('quiz')->latest('completed_at')->paginate(10);
        return view('portal.results', compact('attempts', 'student'));
    }

    public function reviewAttempt($attemptId)
    {
        $student = $this->getStudent();
        $attempt = QuizAttempt::with(['quiz.questions', 'quiz.lecture', 'student'])->findOrFail($attemptId);

        if ($attempt->student_id !== $student->id) {
            abort(403, 'ليس لديك صلاحية الوصول.');
        }

        if ($attempt->isDraft()) {
            return redirect()->route('portal.quizzes.take', $attempt->quiz);
        }

        $quiz = $attempt->quiz;
        return view('portal.attempt-review', compact('attempt', 'quiz', 'student'));
    }
}
