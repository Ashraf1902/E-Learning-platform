<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentActivity extends Model
{
    protected $fillable = [
        'student_id', 'user_id', 'type', 'description', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Record one activity entry. Safe to call from anywhere: it simply does
     * nothing when there is no student (e.g. admin-only actions).
     */
    public static function record(
        Student|int|null $student,
        string $type,
        ?string $description = null,
        array $meta = [],
        User|int|null $user = null
    ): ?self {
        $studentId = $student instanceof Student ? $student->id : $student;

        if (! $studentId) {
            return null;
        }

        return static::create([
            'student_id'  => $studentId,
            'user_id'     => $user instanceof User ? $user->id : $user,
            'type'        => $type,
            'description' => $description,
            'meta'        => $meta ?: null,
        ]);
    }

    public function icon(): string
    {
        return match ($this->type) {
            'login'         => 'user',
            'logout'        => 'logout',
            'lecture_view'  => 'video',
            'quiz_start'    => 'clipboard',
            'quiz_submit'   => 'check-circle',
            'quiz_graded'   => 'star',
            'code_redeem'   => 'ticket',
            'payment'       => 'card',
            'subscription'  => 'sparkles',
            'extra_attempt' => 'refresh',
            'password'      => 'lock',
            default         => 'bolt',
        };
    }
}
