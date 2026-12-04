<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizAttempt extends Model
{
    protected $fillable = [
        'quiz_id', 'student_id', 'attempt_number', 'answers', 'answer_snapshot',
        'score', 'total_points', 'passed', 'manual_scores', 'needs_grading',
        'graded_at', 'started_at', 'completed_at',
    ];

    protected $casts = [
        'answers'        => 'array',
        'answer_snapshot' => 'array',
        'manual_scores'  => 'array',
        'passed'         => 'boolean',
        'needs_grading'  => 'boolean',
        'graded_at'      => 'datetime',
        'started_at'     => 'datetime',
        'completed_at'   => 'datetime',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function scopeCompleted($query)
    {
        return $query->whereNotNull('completed_at');
    }

    public function isDraft(): bool
    {
        return $this->completed_at === null;
    }

    /** The moment a timed attempt must be submitted, or null when untimed. */
    public function deadline(): ?\Carbon\CarbonInterface
    {
        if (! $this->started_at || ! $this->quiz?->isTimed()) {
            return null;
        }

        return $this->started_at->copy()->addMinutes($this->quiz->duration_minutes);
    }

    public function secondsRemaining(): ?int
    {
        $deadline = $this->deadline();

        if (! $deadline) {
            return null;
        }

        return max(0, (int) now()->diffInSeconds($deadline, false));
    }

    public function hasExpired(): bool
    {
        $deadline = $this->deadline();

        return $deadline !== null && $deadline->isPast();
    }

    /** Stored answer snapshot for one question (protects old attempts from edits). */
    public function snapshotFor(int|Question $question): ?array
    {
        $id = $question instanceof Question ? $question->id : $question;

        return $this->answer_snapshot[$id] ?? null;
    }

    public function getPercentageAttribute(): int
    {
        if ($this->total_points === 0) return 0;
        return (int) round(($this->score / $this->total_points) * 100);
    }

    public function isPendingGrading(): bool
    {
        return $this->needs_grading && !$this->graded_at;
    }
}
