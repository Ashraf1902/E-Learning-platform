<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\Question;
use App\Models\Student;
use App\Models\Lecture;
use App\Models\QuizAttempt;
use App\Models\StudentActivity;
use App\Support\AnswerChecker;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function index()
    {
        $quizzes = Quiz::with('lecture')
            ->withCount('questions')
            ->latest()
            ->paginate(10);
        return view('quizzes.index', compact('quizzes'));
    }

    public function create()
    {
        $lectures = Lecture::where('status', 'published')->get();
        return view('quizzes.create', compact('lectures'));
    }

    public function store(Request $request)
    {
        $this->validateQuizForm($request);

        $quiz = Quiz::create($this->quizData($request));

        foreach (array_values($request->input('questions', [])) as $position => $q) {
            $this->persistQuestion($quiz, $q, $position, null, $request->file("questions.$position.image"));
        }

        return redirect()->route('quizzes.index')
            ->with('success', 'تم إنشاء الاختبار بنجاح!');
    }

    public function show(Quiz $quiz)
    {
        $quiz->load([
            'questions' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'lecture',
            'completedAttempts.student',
            'extraAttempts.student',
        ]);

        return view('quizzes.show', compact('quiz'));
    }

    /**
     * Full answer-by-answer view of every student's submission for one quiz.
     */
    public function submissions(Quiz $quiz)
    {
        $quiz->load([
            'questions' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'lecture',
            'completedAttempts.student',
        ]);

        return view('quizzes.submissions', compact('quiz'));
    }

    public function edit(Quiz $quiz)
    {
        $lectures = Lecture::where('status', 'published')->get();
        $quiz->load(['questions' => fn ($q) => $q->orderBy('position')->orderBy('id')]);
        return view('quizzes.edit', compact('quiz', 'lectures'));
    }

    public function update(Request $request, Quiz $quiz)
    {
        $this->validateQuizForm($request);

        $quiz->update($this->quizData($request));
        $this->syncQuestions($request, $quiz);

        return redirect()->route('quizzes.show', $quiz)
            ->with('success', 'تم حفظ الاختبار والأسئلة!');
    }

    public function destroy(Quiz $quiz)
    {
        foreach ($quiz->questions as $question) {
            if ($question->image_path) {
                Storage::disk('public')->delete($question->image_path);
            }
        }

        $quiz->delete();
        return redirect()->route('quizzes.index')
            ->with('success', 'Quiz deleted.');
    }

    // --- Admin grades manual questions on an attempt ---
    public function gradeAttempt(Request $request, Quiz $quiz, QuizAttempt $attempt)
    {
        abort_unless($attempt->quiz_id === $quiz->id, 404);

        $attempt->loadMissing('quiz.questions');

        $request->validate([
            'scores'         => 'nullable|array',
            'scores.*'       => 'required|integer|min:0',
        ], [
            'scores.*.required' => 'أدخل درجة صحيحة.',
            'scores.*.integer'  => 'الدرجة يجب أن تكون رقماً صحيحاً.',
            'scores.*.min'      => 'الدرجة لا يمكن أن تكون أقل من صفر.',
        ]);

        $manual = [];
        $auto   = 0;
        $total  = 0;

        foreach ($attempt->quiz->questions as $question) {
            $total += $question->points;

            if ($question->isManual()) {
                $given = (int) $request->input("scores.{$question->id}", 0);
                $manual[$question->id] = max(0, min($given, $question->points));
            } elseif (AnswerChecker::isCorrect($attempt->answers[$question->id] ?? null, $question)) {
                $auto += $question->points;
            }
        }

        $score      = $auto + array_sum($manual);
        $percentage = $total > 0 ? round(($score / $total) * 100) : 0;

        $snapshot = $attempt->answer_snapshot ?? [];
        foreach ($manual as $questionId => $points) {
            if (isset($snapshot[$questionId])) {
                $snapshot[$questionId]['awarded']  = $points;
                $snapshot[$questionId]['is_correct'] = $points >= ($snapshot[$questionId]['points'] ?? 0);
            }
        }

        $attempt->update([
            'manual_scores'   => $manual,
            'answer_snapshot' => $snapshot ?: null,
            'score'           => $score,
            'passed'          => $percentage >= $attempt->quiz->pass_score,
            'needs_grading'   => false,
            'graded_at'       => now(),
        ]);

        StudentActivity::record(
            $attempt->student,
            'quiz_graded',
            'تم تصحيح اختبار: ' . $attempt->quiz->title,
            [
                'quiz_id'    => $quiz->id,
                'attempt_id' => $attempt->id,
                'score'      => $score,
                'total'      => $total,
            ],
            auth()->user()
        );

        return back()->with('success', 'تم تصحيح الدرجة وحفظها.');
    }

    // --- Admin takes a quiz on behalf of a student ---
    public function take(Quiz $quiz)
    {
        $quiz->load(['questions' => fn ($q) => $q->orderBy('position')->orderBy('id')]);
        $students = Student::where('status', 'active')->get();
        return view('quizzes.take', compact('quiz', 'students'));
    }

    public function submit(Request $request, Quiz $quiz)
    {
        $request->validate([
            'student_id' => 'required|exists:students,id',
            'answers'    => 'required|array',
        ]);

        $quiz->load(['questions' => fn ($q) => $q->orderBy('position')->orderBy('id')]);
        $answers = $request->answers ?? [];

        [$score, $total, $needsGrading, $snapshot] = $this->gradeAnswers($quiz, $answers);

        $percentage = $total > 0 ? round(($score / $total) * 100) : 0;
        $passed     = !$needsGrading && $percentage >= $quiz->pass_score;

        $attemptNumber = (int) QuizAttempt::where('quiz_id', $quiz->id)
            ->where('student_id', $request->student_id)
            ->max('attempt_number') + 1;

        $attempt = QuizAttempt::create([
            'quiz_id'         => $quiz->id,
            'student_id'      => $request->student_id,
            'attempt_number'  => $attemptNumber,
            'answers'         => $answers,
            'answer_snapshot' => $snapshot,
            'score'           => $score,
            'total_points'    => $total,
            'passed'          => $passed,
            'needs_grading'   => $needsGrading,
            'started_at'      => now(),
            'completed_at'    => now(),
        ]);

        StudentActivity::record(
            $attempt->student,
            'quiz_submit',
            'سجّل اختباراً بواسطة الإدارة: ' . $quiz->title,
            [
                'quiz_id'    => $quiz->id,
                'attempt_id' => $attempt->id,
                'score'      => $score,
                'total'      => $total,
            ],
            auth()->user()
        );

        return redirect()->route('quizzes.results', ['quiz' => $quiz->id, 'attempt' => $attempt->id]);
    }

    public function results(Request $request, Quiz $quiz)
    {
        $attempt = QuizAttempt::with(['student', 'quiz.questions' => fn ($q) => $q->orderBy('position')->orderBy('id')])
            ->findOrFail($request->attempt);
        abort_unless($attempt->quiz_id === $quiz->id, 404);

        return view('quizzes.results', compact('quiz', 'attempt'));
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    /**
     * Grade an answers payload for any question type.
     * Returns [autoScore, totalPoints, needsGrading, snapshot].
     */
    public static function gradeAnswers(Quiz $quiz, array &$answers): array
    {
        $score        = 0;
        $total        = 0;
        $needsGrading = false;
        $snapshot     = [];

        foreach ($quiz->questions as $question) {
            $total += $question->points;
            $given  = $answers[$question->id] ?? null;

            $isCorrect = false;

            if ($question->isManual()) {
                $needsGrading = true;
            } else {
                $isCorrect = AnswerChecker::isCorrect($given, $question);

                if ($isCorrect) {
                    $score += $question->points;
                }
            }

            // Store a canonical form so review/leaderboard reads stay consistent.
            $answers[$question->id] = AnswerChecker::stored($given, $question);

            $snapshot[$question->id] = [
                'id'             => $question->id,
                'type'           => $question->type,
                'text'           => $question->question_text,
                'image'          => $question->image_path,
                'options'        => $question->option_list,
                'pairs'          => $question->pairs(),
                'items'          => $question->items(),
                'correct_answer' => $question->correct_answer,
                'correct_label'  => $question->correctLabel(),
                'given'          => $answers[$question->id],
                'given_label'    => $question->givenLabel($answers[$question->id]),
                'justification'  => $question->justificationFrom($given),
                'manual'         => $question->isManual(),
                'is_correct'     => $isCorrect,
                'points'         => $question->points,
                'awarded'        => $isCorrect ? $question->points : 0,
            ];
        }

        return [$score, $total, $needsGrading, $snapshot];
    }

    private function quizData(Request $request): array
    {
        return [
            'title'            => $request->input('title'),
            'description'      => $request->input('description'),
            'lecture_id'       => $request->input('lecture_id') ?: null,
            'pass_score'       => (int) $request->input('pass_score', 60),
            'duration_minutes' => $request->filled('duration_minutes')
                ? max(1, (int) $request->input('duration_minutes'))
                : null,
            'status'           => $request->input('status', 'draft'),
        ];
    }

    private function validateQuizForm(Request $request): void
    {
        $rules = [
            'title'            => 'required|string|max:255',
            'description'      => 'nullable|string',
            'lecture_id'       => 'nullable|exists:lectures,id',
            'pass_score'       => 'required|integer|min:0|max:100',
            'duration_minutes' => 'nullable|integer|min:1|max:600',
            'status'           => 'required|in:published,draft',
            'questions'              => 'required|array|min:1',
            'questions.*.id'         => 'nullable|integer|exists:questions,id',
            'questions.*.type'       => 'required|in:' . implode(',', array_keys(Question::TYPES)),
            'questions.*.text'       => 'required|string',
            'questions.*.points'     => 'required|integer|min:1|max:100',
            'questions.*.image'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ];

        foreach ((array) $request->input('questions', []) as $i => $q) {
            $type    = $q['type'] ?? 'mcq';
            $options = array_values(array_filter((array) ($q['options'] ?? []), fn ($o) => trim((string) $o) !== ''));

            switch ($type) {
                case 'mcq':
                case 'mcq_justify':
                case 'image_mcq':
                    $maxIndex = max(0, count($options) - 1);
                    $rules["questions.$i.options"]    = 'required|array|min:2|max:8';
                    $rules["questions.$i.options.*"]  = 'required|string|max:500';
                    $rules["questions.$i.correct"]    = "required|integer|min:0|max:$maxIndex";
                    break;

                case 'true_false':
                    $rules["questions.$i.correct"] = 'required|in:true,false';
                    break;

                case 'fill_blank':
                    $rules["questions.$i.correct"]   = 'required|string|max:500';
                    $rules["questions.$i.accepted"]  = 'nullable|array';
                    $rules["questions.$i.accepted.*"] = 'nullable|string|max:500';
                    break;

                case 'matching':
                    $rules["questions.$i.pairs"]       = 'required|array|min:2';
                    $rules["questions.$i.pairs.*.left"]  = 'required|string|max:500';
                    $rules["questions.$i.pairs.*.right"] = 'required|string|max:500';
                    break;

                case 'ordering':
                    $rules["questions.$i.items"]   = 'required|array|min:2';
                    $rules["questions.$i.items.*"] = 'required|string|max:500';
                    break;

                // essay / image_written — no extra fields
            }
        }

        $request->validate($rules, [
            'questions.required'          => 'أضف سؤالاً واحداً على الأقل.',
            'questions.min'               => 'أضف سؤالاً واحداً على الأقل.',
            'questions.*.type.required'   => 'اختر نوع السؤال.',
            'questions.*.type.in'         => 'نوع السؤال غير صحيح.',
            'questions.*.text.required'   => 'نص السؤال مطلوب.',
            'questions.*.points.required' => 'نقاط السؤال مطلوبة.',
            'questions.*.points.min'      => 'النقاط يجب أن تكون 1 على الأقل.',
            'questions.*.options.min'     => 'أضف خيارين على الأقل للسؤال.',
            'questions.*.options.max'     => 'الحد الأقصى 8 خيارات.',
            'questions.*.options.*.required' => 'لا يمكن ترك خيار فارغ.',
            'questions.*.correct.required' => 'حدد الإجابة الصحيحة.',
            'questions.*.correct.in'      => 'الإجابة الصحيحة غير صحيحة.',
            'questions.*.pairs.required'  => 'أضف زوجين على الأقل للتوصيل.',
            'questions.*.pairs.*.left.required'  => 'نص العنصر الأيمن مطلوب.',
            'questions.*.pairs.*.right.required' => 'نص العنصر الأيسر مطلوب.',
            'questions.*.items.min'       => 'أضف عنصرين على الأقل للترتيب.',
            'questions.*.image.image'     => 'الملف المرفوع يجب أن يكون صورة.',
            'questions.*.image.max'       => 'حجم الصورة أكبر من 4 ميجابايت.',
        ]);

        // Image question types must have a photo — either freshly uploaded or
        // already stored on the question being edited.
        foreach ((array) $request->input('questions', []) as $i => $q) {
            $type = $q['type'] ?? 'mcq';

            if (! in_array($type, ['image_mcq', 'image_written'], true)) {
                continue;
            }

            $existing = ! empty($q['id'])
                ? Question::whereKey($q['id'])->value('image_path')
                : null;

            if (! $request->hasFile("questions.$i.image") && ! $existing) {
                throw ValidationException::withMessages([
                    "questions.$i.image" => 'ارفع صورة لهذا السؤال.',
                ]);
            }
        }
    }

    private function persistQuestion(
        Quiz $quiz,
        array $q,
        int $position,
        ?Question $existing = null,
        ?UploadedFile $image = null
    ): Question {
        $type = $q['type'];

        $data = [
            'type'           => $type,
            'question_text'  => $q['text'],
            'points'         => (int) $q['points'],
            'position'       => $position,
            'options'        => null,
            'image_path'     => null,
            'data'           => null,
            'correct_answer' => null,
            // option_a / option_b are NOT NULL in the original schema, so use
            // empty strings (not null) for question types that have no options.
            'option_a'       => '',
            'option_b'       => '',
            'option_c'       => null,
            'option_d'       => null,
        ];

        // Keep or replace the uploaded photo.
        if ($image) {
            if ($existing?->image_path) {
                Storage::disk('public')->delete($existing->image_path);
            }
            $data['image_path'] = $image->store('quiz-images/' . $quiz->id, 'public');
        } elseif ($existing?->image_path && in_array($type, ['image_mcq', 'image_written'], true)) {
            $data['image_path'] = $existing->image_path;
        } elseif ($existing?->image_path) {
            Storage::disk('public')->delete($existing->image_path);
        }

        switch ($type) {
            case 'mcq':
            case 'mcq_justify':
            case 'image_mcq':
                $options = array_values(array_filter(array_map(
                    fn ($o) => trim((string) $o),
                    (array) ($q['options'] ?? [])
                ), fn ($o) => $o !== ''));

                $data['options']  = $options;
                $data['correct_answer'] = chr(97 + (int) $q['correct']);

                // Keep legacy columns mirrored for the first 4 options so any
                // older code reading option_a..d stays consistent.
                foreach (range(0, 3) as $i) {
                    $data['option_' . chr(97 + $i)] = $options[$i] ?? null;
                }
                break;

            case 'true_false':
                $data['correct_answer'] = $q['correct'];
                break;

            case 'fill_blank':
                $data['correct_answer'] = trim($q['correct']);
                $accepted = array_values(array_unique(array_filter(array_map(
                    fn ($a) => trim((string) $a),
                    (array) ($q['accepted'] ?? [])
                ), fn ($a) => $a !== '')));

                if ($accepted) {
                    $data['data'] = ['accepted' => $accepted];
                }
                break;

            case 'matching':
                $data['data'] = [
                    'pairs' => array_values(array_map(fn ($p) => [
                        'left'  => trim((string) ($p['left'] ?? '')),
                        'right' => trim((string) ($p['right'] ?? '')),
                    ], (array) ($q['pairs'] ?? []))),
                ];
                break;

            case 'ordering':
                $data['options'] = array_values(array_filter(array_map(
                    fn ($i) => trim((string) $i),
                    (array) ($q['items'] ?? [])
                ), fn ($i) => $i !== ''));
                break;
        }

        if ($existing) {
            $existing->update($data);
            return $existing;
        }

        return $quiz->questions()->create($data);
    }

    private function syncQuestions(Request $request, Quiz $quiz): void
    {
        $keepIds = [];

        foreach (array_values($request->input('questions', [])) as $position => $q) {
            $existing = null;

            if (!empty($q['id'])) {
                $existing = $quiz->questions()->whereKey($q['id'])->first();
            }

            $question = $this->persistQuestion(
                $quiz,
                $q,
                $position,
                $existing,
                $request->file("questions.$position.image")
            );
            $keepIds[] = $question->id;
        }

        // Remove questions that were deleted from the form. Historical
        // attempts keep their stored score; deleted questions simply stop
        // appearing in their review.
        $removed = $quiz->questions()->whereNotIn('id', $keepIds)->get();

        foreach ($removed as $question) {
            if ($question->image_path) {
                Storage::disk('public')->delete($question->image_path);
            }
        }

        $quiz->questions()->whereNotIn('id', $keepIds)->delete();
    }
}
