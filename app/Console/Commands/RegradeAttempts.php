<?php

namespace App\Console\Commands;

use App\Http\Controllers\QuizController;
use App\Models\QuizAttempt;
use Illuminate\Console\Command;

class RegradeAttempts extends Command
{
    protected $signature = 'quizzes:regrade';

    protected $description = 'Recompute completed quiz attempt scores with AnswerChecker and refresh their answer snapshots';

    public function handle(): int
    {
        // Drafts are deliberately skipped: an in-progress attempt must never be
        // graded (or marked passed) before the student submits it.
        $attempts = QuizAttempt::with('quiz.questions')
            ->whereNotNull('completed_at')
            ->get();

        $regraded = 0;

        foreach ($attempts as $attempt) {
            $quiz = $attempt->quiz;

            if (! $quiz || $quiz->questions->isEmpty()) {
                continue;
            }

            $answers = $attempt->answers ?? [];

            [$autoScore, $total, $needsGrading, $snapshot] = QuizController::gradeAnswers($quiz, $answers);

            // Keep whatever the teacher already awarded on manual questions.
            $manualScores = $attempt->manual_scores ?? [];
            $score        = $autoScore + array_sum($manualScores);

            foreach ($manualScores as $questionId => $points) {
                if (isset($snapshot[$questionId])) {
                    $snapshot[$questionId]['awarded']    = (int) $points;
                    $snapshot[$questionId]['is_correct'] = (int) $points >= ($snapshot[$questionId]['points'] ?? 0);
                }
            }

            $pending    = $needsGrading && ! $attempt->graded_at;
            $percentage = $total > 0 ? round(($score / $total) * 100) : 0;
            $passed     = ! $pending && $percentage >= $quiz->pass_score;

            if ($attempt->score !== $score
                || $attempt->total_points !== $total
                || $attempt->passed !== $passed
                || $attempt->needs_grading !== $pending
                || $answers !== $attempt->answers
                || $snapshot !== $attempt->answer_snapshot) {
                $attempt->update([
                    'answers'         => $answers,
                    'answer_snapshot' => $snapshot,
                    'score'           => $score,
                    'total_points'    => $total,
                    'passed'          => $passed,
                    'needs_grading'   => $pending,
                ]);
                $regraded++;
            }
        }

        $this->info("Regraded {$regraded} of {$attempts->count()} completed attempts.");

        return self::SUCCESS;
    }
}
