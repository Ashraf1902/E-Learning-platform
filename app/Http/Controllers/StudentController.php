<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Lecture;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizExtraAttempt;
use App\Models\StudentActivity;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::withCount('lectures')->latest();

        // Filter by level
        if ($request->filled('level')) {
            $query->where('level', $request->level);
        }

        $students = $query->paginate(10)->withQueryString();
        return view('students.index', compact('students'));
    }

    public function create()
    {
        $lectures = Lecture::where('status', 'published')->get();
        return view('students.create', compact('lectures'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:students,email',
            'phone'       => 'nullable|string|max:20',
            'enrolled_at' => 'nullable|date',
            'status'      => 'required|in:active,inactive',
            'level'       => 'required|in:first,second,third',
            'lectures'    => 'nullable|array',
            'lectures.*'  => 'exists:lectures,id',
        ]);

        $student = Student::create([
            'name'        => $request->name,
            'email'       => $request->email,
            'phone'       => $request->phone,
            'enrolled_at' => $request->enrolled_at,
            'status'      => $request->status,
            'level'       => $request->level,
        ]);

        if ($request->has('lectures') && !empty($request->lectures)) {
            $student->lectures()->attach($request->lectures);
        }

        // Create user account for student
        \App\Models\User::create([
            'name'       => $request->name,
            'email'      => $request->email,
            'password'   => bcrypt('password'),
            'role'       => 'student',
            'student_id' => $student->id,
        ]);

        return redirect()->route('students.index')
            ->with('success', 'تم إضافة الطالب بنجاح! كلمة المرور الافتراضية: password');
    }

    public function show(Student $student)
    {
        $student->load([
            'user',
            'lectures',
            'completedAttempts.quiz',
            'quizGrants.quiz',
            'subscriptions.plan',
            'payments.subscription.plan',
            'accessCodeUsages.code.lectures',
            'activities' => fn ($query) => $query->latest()->limit(25),
        ]);

        $quizzes = Quiz::where('status', 'published')
            ->withCount('questions')
            ->orderBy('title')
            ->get();

        $grants       = $student->quizGrants->keyBy('quiz_id');
        $attempts     = $student->completedAttempts->sortByDesc('completed_at');
        $attemptsCount = $attempts->count();
        $passedCount   = $attempts->where('passed', true)->count();
        $averageScore  = $attempts->filter(fn ($a) => $a->total_points > 0)->avg(fn ($a) => $a->percentage) ?? 0;
        $takenQuizIds  = $attempts->pluck('quiz_id')->unique();

        return view('students.show', compact(
            'student', 'quizzes', 'grants', 'attempts',
            'attemptsCount', 'passedCount', 'averageScore', 'takenQuizIds'
        ));
    }

    /**
     * Give one student an extra chance on one specific quiz.
     */
    public function grantExtraAttempt(Request $request, Student $student, Quiz $quiz)
    {
        $data = $request->validate([
            'extra_attempts' => 'nullable|integer|min:1|max:10',
            'note'           => 'nullable|string|max:255',
        ]);

        $grant = QuizExtraAttempt::firstOrNew([
            'quiz_id'    => $quiz->id,
            'student_id' => $student->id,
        ]);

        $grant->extra_attempts = min(10, (int) ($grant->extra_attempts ?? 0) + (int) ($data['extra_attempts'] ?? 1));
        $grant->granted_by     = auth()->id();
        $grant->note           = $data['note'] ?? $grant->note;
        $grant->save();

        StudentActivity::record(
            $student,
            'extra_attempt',
            'منح فرصة إضافية في اختبار: ' . $quiz->title,
            ['quiz_id' => $quiz->id, 'extra_attempts' => $grant->extra_attempts],
            auth()->user()
        );

        return back()->with('success', 'تم منح الطالب فرصة إضافية في هذا الاختبار.');
    }

    public function revokeExtraAttempt(Student $student, Quiz $quiz)
    {
        QuizExtraAttempt::where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->delete();

        StudentActivity::record(
            $student,
            'extra_attempt',
            'تم إلغاء الفرصة الإضافية في اختبار: ' . $quiz->title,
            ['quiz_id' => $quiz->id],
            auth()->user()
        );

        return back()->with('success', 'تم إلغاء الفرصة الإضافية.');
    }

    public function edit(Student $student)
    {
        $lectures    = Lecture::where('status', 'published')->get();
        $enrolledIds = $student->lectures->pluck('id')->toArray();
        return view('students.edit', compact('student', 'lectures', 'enrolledIds'));
    }

    public function update(Request $request, Student $student)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:students,email,' . $student->id,
            'phone'       => 'nullable|string|max:20',
            'enrolled_at' => 'nullable|date',
            'status'      => 'required|in:active,inactive',
            'level'       => 'required|in:first,second,third',
            'lectures'    => 'nullable|array',
        ]);

        $student->update([
            'name'        => $request->name,
            'email'       => $request->email,
            'phone'       => $request->phone,
            'enrolled_at' => $request->enrolled_at,
            'status'      => $request->status,
            'level'       => $request->level,
        ]);

        $student->lectures()->sync($request->lectures ?? []);

        // Update linked user account email/name too
        $user = \App\Models\User::where('student_id', $student->id)->first();
        if ($user) {
            $user->update(['name' => $request->name, 'email' => $request->email]);
        }

        return redirect()->route('students.index')
            ->with('success', 'تم تحديث بيانات الطالب بنجاح!');
    }

    public function destroy(Student $student)
    {
        // Delete linked user account too
        \App\Models\User::where('student_id', $student->id)->delete();
        $student->delete();
        return redirect()->route('students.index')
            ->with('success', 'تم حذف الطالب.');
    }

    // ── Reset student quiz attempt ──
    public function resetAttempt(Student $student, Quiz $quiz)
    {
        QuizAttempt::where('student_id', $student->id)
            ->where('quiz_id', $quiz->id)
            ->delete();

        StudentActivity::record(
            $student,
            'quiz_reset',
            'تم إعادة تعيين محاولة اختبار: ' . $quiz->title,
            ['quiz_id' => $quiz->id],
            auth()->user()
        );

        return redirect()->back()
            ->with('success', 'تم إعادة تعيين محاولة الطالب. يمكنه الآن إعادة الاختبار.');
    }
}
