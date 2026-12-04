<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizExtraAttempt;
use App\Models\Student;
use App\Models\StudentActivity;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuizFeatureTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------
    // Taking quizzes
    // ------------------------------------------------------------------

    public function test_student_answers_are_graded_and_canonicalized(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);

        $quiz = $this->quiz(['pass_score' => 50]);

        $mcq = $this->question($quiz, [
            'type'           => 'mcq',
            'question_text'  => 'ما هي عاصمة فرنسا؟',
            'options'        => ['القاهرة', 'باريس', 'روما'],
            'correct_answer' => 'b',
            'points'         => 2,
        ]);

        $justify = $this->question($quiz, [
            'type'           => 'mcq_justify',
            'question_text'  => 'اختر الصحيح وبرر',
            'options'        => ['2 + 2 = 4', '2 + 2 = 5'],
            'correct_answer' => 'a',
            'points'         => 2,
        ]);

        $trueFalse = $this->question($quiz, [
            'type'           => 'true_false',
            'question_text'  => 'الشمس تشرق من الغرب.',
            'correct_answer' => 'false',
            'points'         => 1,
        ]);

        $response = $this->actingAs($user)->post(route('portal.quizzes.submit', $quiz), [
            'answers' => [
                $mcq->id      => 'باريس', // full text instead of a letter
                $justify->id  => ['choice' => 'a', 'justification' => 'لأنها حقيقة رياضية'],
                $trueFalse->id => 'false',
            ],
        ]);

        $attempt = QuizAttempt::where('student_id', $student->id)->firstOrFail();

        $response->assertRedirect(route('portal.quizzes.results', [
            'quiz' => $quiz->id, 'attempt' => $attempt->id,
        ]));

        $this->assertNotNull($attempt->completed_at);
        $this->assertSame(5, $attempt->score);
        $this->assertSame(5, $attempt->total_points);
        $this->assertTrue($attempt->passed);
        $this->assertNotNull($attempt->answer_snapshot);

        // Canonical storage: text answer -> letter, justify answer -> array.
        $this->assertSame('b', $attempt->answers[$mcq->id]);
        $this->assertSame('a', $attempt->answers[$justify->id]['choice']);
        $this->assertSame('لأنها حقيقة رياضية', $attempt->answers[$justify->id]['justification']);
        $this->assertSame('false', $attempt->answers[$trueFalse->id]);
    }

    public function test_submitting_twice_does_not_create_a_second_attempt(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);

        $quiz = $this->quiz();
        $q    = $this->question($quiz, ['correct_answer' => 'a']);

        // Opening the quiz creates a draft attempt.
        $this->actingAs($user)->get(route('portal.quizzes.take', $quiz))->assertOk();
        $draft = QuizAttempt::where('student_id', $student->id)->firstOrFail();
        $this->assertTrue($draft->isDraft());

        $this->actingAs($user)->post(route('portal.quizzes.submit', $quiz), [
            'attempt_id' => $draft->id,
            'answers'    => [$q->id => 'a'],
        ])->assertRedirect();

        $this->actingAs($user)->post(route('portal.quizzes.submit', $quiz), [
            'attempt_id' => $draft->id,
            'answers'    => [$q->id => 'b'],
        ])->assertRedirect(route('portal.quizzes.results', [
            'quiz' => $quiz->id, 'attempt' => $draft->id,
        ]));

        $this->assertSame(1, QuizAttempt::where('student_id', $student->id)->count());
        $this->assertSame(1, QuizAttempt::where('student_id', $student->id)->whereNotNull('completed_at')->count());
        // The second (duplicate) payload must not overwrite the graded answer.
        $this->assertSame('a', $draft->fresh()->answers[$q->id]);
    }

    public function test_expired_timed_attempt_is_auto_submitted_on_open(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);

        $quiz = $this->quiz(['duration_minutes' => 10]);
        $q    = $this->question($quiz, ['correct_answer' => 'b', 'points' => 3]);

        $draft = QuizAttempt::create([
            'quiz_id'        => $quiz->id,
            'student_id'     => $student->id,
            'attempt_number' => 1,
            'answers'        => [$q->id => 'b'],
            'score'          => 0,
            'total_points'   => 3,
            'passed'         => false,
            'started_at'     => now()->subMinutes(30),
        ]);

        $response = $this->actingAs($user)->get(route('portal.quizzes.take', $quiz));

        $response->assertRedirect(route('portal.quizzes.results', [
            'quiz' => $quiz->id, 'attempt' => $draft->id,
        ]));

        $draft->refresh();
        $this->assertFalse($draft->isDraft());
        $this->assertNotNull($draft->completed_at);
        $this->assertSame(3, $draft->score);
        $this->assertTrue($draft->passed);
    }

    public function test_autosave_persists_the_draft_answers(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);

        $quiz = $this->quiz();
        $q    = $this->question($quiz, ['correct_answer' => 'a']);

        $this->actingAs($user)->get(route('portal.quizzes.take', $quiz))->assertOk();

        $this->actingAs($user)->postJson(route('portal.quizzes.autosave', $quiz), [
            'answers' => [$q->id => 'a'],
        ])->assertOk()->assertJson(['ok' => true]);

        $draft = QuizAttempt::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('a', $draft->answers[$q->id]);
        $this->assertTrue($draft->isDraft());
    }

    // ------------------------------------------------------------------
    // Extra attempts
    // ------------------------------------------------------------------

    public function test_teacher_can_grant_one_extra_attempt_to_a_student(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);
        $admin = User::factory()->create(['role' => 'admin']);

        $quiz = $this->quiz();
        $q    = $this->question($quiz, ['correct_answer' => 'a']);

        QuizAttempt::create([
            'quiz_id'        => $quiz->id,
            'student_id'     => $student->id,
            'attempt_number' => 1,
            'answers'        => [$q->id => 'a'],
            'score'          => 1,
            'total_points'   => 1,
            'passed'         => true,
            'started_at'     => now()->subDay(),
            'completed_at'   => now()->subDay(),
        ]);

        // No chances left → redirected to the latest result.
        $this->actingAs($user)->get(route('portal.quizzes.take', $quiz))
            ->assertRedirect(route('portal.results.review', QuizAttempt::first()->id));

        $this->actingAs($admin)->post(route('students.quizzes.grant', [$student, $quiz]), [
            'extra_attempts' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('quiz_extra_attempts', [
            'quiz_id'    => $quiz->id,
            'student_id' => $student->id,
            'extra_attempts' => 1,
        ]);

        // Now the student may open a second attempt.
        $this->actingAs($user)->get(route('portal.quizzes.take', $quiz))->assertOk();

        $second = QuizAttempt::where('student_id', $student->id)
            ->where('attempt_number', 2)
            ->firstOrFail();
        $this->assertTrue($second->isDraft());
        $this->assertSame(2, $student->allowedAttemptsFor($quiz));
        $this->assertSame(1, $student->attemptsRemainingFor($quiz));

        // Revoking removes the grant.
        $this->actingAs($admin)->delete(route('students.quizzes.revoke', [$student, $quiz]))
            ->assertRedirect();
        $this->assertSame(0, QuizExtraAttempt::count());
    }

    // ------------------------------------------------------------------
    // Manual grading + photo questions
    // ------------------------------------------------------------------

    public function test_manual_and_image_questions_can_be_graded(): void
    {
        [$user, $student] = $this->studentUser();
        $this->activate($student);

        $quiz = $this->quiz(['pass_score' => 50]);

        $image = $this->question($quiz, [
            'type'           => 'image_mcq',
            'question_text'  => 'انظر للصورة واختر',
            'options'        => ['شمس', 'قمر'],
            'correct_answer' => 'a',
            'image_path'     => 'quiz-images/' . $quiz->id . '/photo.png',
            'points'         => 2,
        ]);

        $essay = $this->question($quiz, [
            'type'           => 'essay',
            'question_text'  => 'اشرح الدرس',
            'correct_answer' => null,
            'points'         => 4,
        ]);

        $this->actingAs($user)->post(route('portal.quizzes.submit', $quiz), [
            'answers' => [
                $image->id => 'a',
                $essay->id => 'إجابة الطالب المفصلة',
            ],
        ])->assertRedirect();

        $attempt = QuizAttempt::where('student_id', $student->id)->firstOrFail();

        $this->assertTrue($attempt->needs_grading);
        $this->assertTrue($attempt->isPendingGrading());
        $this->assertFalse($attempt->passed);
        $this->assertSame(2, $attempt->score);
        $this->assertSame('إجابة الطالب المفصلة', $attempt->answers[$essay->id]);
        $this->assertStringContainsString('/files/quiz-images/', $image->image_url);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->patch(route('quizzes.attempts.grade', [$quiz, $attempt]), [
            'scores' => [$essay->id => 4],
        ])->assertRedirect();

        $attempt->refresh();
        $this->assertFalse($attempt->needs_grading);
        $this->assertNotNull($attempt->graded_at);
        $this->assertSame(6, $attempt->score);
        $this->assertSame(4, $attempt->manual_scores[$essay->id]);
        $this->assertTrue($attempt->passed);
    }

    // ------------------------------------------------------------------
    // Admin views
    // ------------------------------------------------------------------

    public function test_teacher_can_create_a_quiz_with_new_question_types(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('quizzes.store'), [
            'title'      => 'اختبار الأنواع الجديدة',
            'pass_score' => 60,
            'status'     => 'published',
            'questions'  => [
                [
                    'type'    => 'true_false',
                    'text'    => 'الماء يغلي عند 100 درجة.',
                    'points'  => 1,
                    'correct' => 'true',
                ],
                [
                    'type'    => 'essay',
                    'text'    => 'اكتب مقالاً قصيراً.',
                    'points'  => 5,
                ],
                [
                    'type'    => 'mcq_justify',
                    'text'    => 'اختر وبرر.',
                    'points'  => 2,
                    'options' => ['أولاً', 'ثانياً'],
                    'correct' => 1,
                ],
                [
                    'type'    => 'image_mcq',
                    'text'    => 'اختر من الصورة.',
                    'points'  => 2,
                    'options' => ['نعم', 'لا'],
                    'correct' => 0,
                    'image'   => UploadedFile::fake()->image('question.png', 200, 200),
                ],
            ],
        ]);

        $response->assertRedirect(route('quizzes.index'));

        $quiz = Quiz::where('title', 'اختبار الأنواع الجديدة')->firstOrFail();
        $this->assertSame(4, $quiz->questions()->count());

        $this->assertDatabaseHas('questions', [
            'quiz_id'        => $quiz->id,
            'type'           => 'true_false',
            'correct_answer' => 'true',
            'option_a'       => '',
            'option_b'       => '',
        ]);

        $imageQuestion = $quiz->questions()->where('type', 'image_mcq')->firstOrFail();
        $this->assertNotNull($imageQuestion->image_path);
        Storage::disk('public')->assertExists($imageQuestion->image_path);
    }

    public function test_submissions_page_lists_every_student_answer(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $student] = $this->studentUser();

        $quiz = $this->quiz();
        $mcq  = $this->question($quiz, [
            'question_text'  => 'سؤال الاختيار',
            'options'        => ['صحيح', 'خطأ'],
            'correct_answer' => 'a',
        ]);
        $written = $this->question($quiz, [
            'type'           => 'mcq_justify',
            'question_text'  => 'سؤال التبرير',
            'options'        => ['نعم', 'لا'],
            'correct_answer' => 'b',
        ]);

        QuizAttempt::create([
            'quiz_id'        => $quiz->id,
            'student_id'     => $student->id,
            'attempt_number' => 1,
            'answers'        => [
                $mcq->id     => 'b',
                $written->id => ['choice' => 'b', 'justification' => 'تبرير الطالب'],
            ],
            'score'          => 1,
            'total_points'   => 2,
            'passed'         => false,
            'started_at'     => now()->subHour(),
            'completed_at'   => now()->subHour(),
        ]);

        $response = $this->actingAs($admin)->get(route('quizzes.submissions', $quiz));

        $response->assertOk();
        $response->assertSee($student->name);
        $response->assertSee('سؤال الاختيار');
        $response->assertSee('سؤال التبرير');
        $response->assertSee('تبرير الطالب');
        $response->assertSee('خطأ'); // the chosen wrong option
    }

    public function test_student_profile_shows_activity_answers_and_extra_attempt_controls(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [, $student] = $this->studentUser();

        $student->user->update(['last_seen_at' => now()->subMinutes(5)]);

        StudentActivity::record($student, 'login', 'تسجيل دخول الطالب', [], $student->user);

        $quiz = $this->quiz();
        $q    = $this->question($quiz, [
            'question_text'  => 'ما هو 2 + 2؟',
            'options'        => ['3', '4'],
            'correct_answer' => 'b',
        ]);

        QuizAttempt::create([
            'quiz_id'        => $quiz->id,
            'student_id'     => $student->id,
            'attempt_number' => 1,
            'answers'        => [$q->id => 'b'],
            'score'          => 1,
            'total_points'   => 1,
            'passed'         => true,
            'started_at'     => now()->subDay(),
            'completed_at'   => now()->subDay(),
        ]);

        QuizExtraAttempt::create([
            'quiz_id'        => $quiz->id,
            'student_id'     => $student->id,
            'extra_attempts' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('students.show', $student));

        $response->assertOk();
        $response->assertSee('تسجيل دخول الطالب');
        $response->assertSee('ما هو 2 + 2؟');
        $response->assertSee('4');
        $response->assertSee(route('students.quizzes.grant', [$student, $quiz]), false);
        $response->assertSee(route('students.quizzes.revoke', [$student, $quiz]), false);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function studentUser(): array
    {
        $student = Student::create([
            'name'       => 'طالب الاختبار',
            'email'      => fake()->unique()->safeEmail(),
            'phone'      => '01000000000',
            'level'      => 'first',
            'status'     => 'active',
            'enrolled_at' => now()->toDateString(),
        ]);

        $user = User::factory()->create([
            'role'       => 'student',
            'student_id' => $student->id,
        ]);

        return [$user, $student];
    }

    private function activate(Student $student): void
    {
        $plan = SubscriptionPlan::create([
            'name'          => 'الخطة الشهرية',
            'price'         => 150,
            'duration'      => 'month',
            'duration_days' => 30,
            'is_active'     => true,
        ]);

        Subscription::create([
            'student_id'           => $student->id,
            'subscription_plan_id' => $plan->id,
            'status'               => 'active',
            'starts_at'            => now()->subDay()->toDateString(),
            'ends_at'              => now()->addMonth()->toDateString(),
        ]);
    }

    private function quiz(array $overrides = []): Quiz
    {
        return Quiz::create(array_merge([
            'title'      => 'اختبار تجريبي',
            'pass_score' => 60,
            'status'     => 'published',
        ], $overrides));
    }

    private function question(Quiz $quiz, array $attributes = []): Question
    {
        return $quiz->questions()->create(array_merge([
            'type'           => 'mcq',
            'question_text'  => 'سؤال تجريبي',
            'option_a'       => 'اختيار أ',
            'option_b'       => 'اختيار ب',
            'options'        => ['اختيار أ', 'اختيار ب'],
            'correct_answer' => 'a',
            'points'         => 1,
        ], $attributes));
    }
}
