<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'description', 'lecture_id', 'pass_score', 'duration_minutes', 'status'];

    protected $casts = [
        'duration_minutes' => 'integer',
    ];

    public function lecture()
    {
        return $this->belongsTo(Lecture::class);
    }

    public function questions()
    {
        return $this->hasMany(Question::class)->orderBy('position')->orderBy('id');
    }

    public function hasEssayQuestions(): bool
    {
        return $this->questions()
            ->whereIn('type', Question::MANUAL_TYPES)
            ->exists();
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function completedAttempts()
    {
        return $this->hasMany(QuizAttempt::class)->whereNotNull('completed_at');
    }

    public function extraAttempts()
    {
        return $this->hasMany(QuizExtraAttempt::class);
    }

    public function totalPoints(): int
    {
        return (int) $this->questions->sum('points');
    }

    public function isTimed(): bool
    {
        return (int) ($this->duration_minutes ?? 0) > 0;
    }

    /** Number of extra chances the teacher granted to one student. */
    public function extraAttemptsFor(Student $student): int
    {
        return (int) $this->extraAttempts()
            ->where('student_id', $student->id)
            ->value('extra_attempts');
    }

    /** Total attempts a student may take: one base chance + granted extras. */
    public function allowedAttemptsFor(Student $student): int
    {
        return 1 + $this->extraAttemptsFor($student);
    }
}
