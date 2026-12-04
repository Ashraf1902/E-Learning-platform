<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizExtraAttempt extends Model
{
    protected $fillable = [
        'quiz_id', 'student_id', 'extra_attempts', 'granted_by', 'note',
    ];

    protected $casts = [
        'extra_attempts' => 'integer',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function grantedBy()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
