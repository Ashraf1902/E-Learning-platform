@extends('layouts.app')
@section('title', ($quiz->title) . ' — ' . __('app.all_submissions'))

@section('content')
@php $isAr = app()->getLocale() === 'ar'; @endphp
<div class="page-head">
    <h2><x-icon name="users" /> {{ $isAr ? 'إجابات الطلاب' : 'Student Submissions' }} — {{ $quiz->title }}</h2>
    <div style="display:flex;gap:8px">
        <a href="{{ route('quizzes.show', $quiz) }}" class="btn btn-ghost">← {{ __('app.back') }}</a>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <span class="badge badge-blue">{{ $quiz->questions->count() }} {{ __('app.questions') }}</span>
        <span class="badge badge-gold">{{ __('app.pass_score') }}: {{ $quiz->pass_score }}%</span>
        <span class="badge">{{ $quiz->completedAttempts->count() }} {{ $isAr ? 'تسليم' : 'submissions' }}</span>
        @if($quiz->isTimed())
        <span class="badge badge-yellow"><x-icon name="clock" /> {{ $quiz->duration_minutes }} {{ $isAr ? 'دقيقة' : 'min' }}</span>
        @endif
    </div>
    <p style="color:var(--muted);font-size:0.85rem;margin:10px 0 0">
        {{ $isAr
            ? 'تظهر هنا كل إجابات الطلاب سؤالاً بسؤال، مع تحديد الإجابة الصحيحة والخاطئة والتبريرات.'
            : 'Every student answer is listed question by question, marking correct/incorrect answers and justifications.' }}
    </p>
</div>

@forelse($quiz->completedAttempts->sortBy([['student.name', 'asc'], ['completed_at', 'asc']]) as $attempt)
@php
    $pending = $attempt->isPendingGrading();
    $pct     = $attempt->percentage;
@endphp
<div class="card" style="margin-bottom:18px" id="attempt-{{ $attempt->id }}">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:14px">
        <div>
            <div style="font-weight:800;font-size:1rem">{{ $attempt->student->name }}</div>
            <div style="color:var(--muted);font-size:0.8rem;margin-top:3px">
                {{ $isAr ? 'محاولة' : 'Attempt' }} #{{ $attempt->attempt_number }}
                · {{ $attempt->completed_at?->format('d M Y، h:i A') }}
                · {{ $attempt->score }}/{{ $attempt->total_points }} ({{ $pct }}%)
            </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <span class="badge {{ $pending ? 'badge-yellow' : ($attempt->passed ? 'badge-green' : 'badge-red') }}">
                {{ $pending ? ($isAr ? 'قيد التصحيح' : 'Pending') : ($attempt->passed ? __('app.passed') : __('app.failed')) }}
            </span>
            <a href="{{ route('quizzes.results', [$quiz, 'attempt' => $attempt->id]) }}" class="btn btn-ghost btn-sm">
                <x-icon name="eye" /> {{ $isAr ? 'عرض / تصحيح' : 'View / grade' }}
            </a>
            <a href="{{ route('students.show', $attempt->student_id) }}" class="btn btn-ghost btn-sm">
                <x-icon name="user" /> {{ $isAr ? 'ملف الطالب' : 'Profile' }}
            </a>
        </div>
    </div>

    <div style="display:flex;flex-direction:column;gap:12px">
        @foreach($quiz->questions as $i => $question)
        @php
            $given     = $attempt->answers[$question->id] ?? null;
            $manual    = $question->isManual();
            $isCorrect = ! $manual && \App\Support\AnswerChecker::isCorrect($given, $question);
            $manualPts = $attempt->manual_scores[$question->id] ?? null;
            $answered  = ! ($given === null || $given === '' || $given === []);
        @endphp
        <div style="border:1px solid var(--border);border-radius:12px;padding:12px 14px;border-{{ $isAr ? 'right' : 'left' }}:4px solid {{ $manual ? 'var(--gold)' : ($isCorrect ? 'var(--green)' : ($answered ? 'var(--red)' : 'var(--border)')) }}">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
                <div style="font-weight:700;font-size:0.88rem;line-height:1.5">
                    {{ $i + 1 }}. {{ $question->question_text }}
                    <span class="badge badge-blue" style="font-size:0.65rem;vertical-align:middle">{{ \App\Models\Question::TYPES[$question->type] ?? $question->type }}</span>
                </div>
                <div style="font-size:0.8rem;flex-shrink:0;font-weight:700;color:{{ $manual ? 'var(--gold)' : ($isCorrect ? 'var(--green)' : 'var(--red)') }}">
                    @if($manual)
                        <x-icon name="clipboard" /> {{ $manualPts !== null ? $manualPts : '—' }}/{{ $question->points }}
                    @elseif($isCorrect)
                        <x-icon name="check-circle" /> {{ $question->points }}/{{ $question->points }}
                    @else
                        <x-icon name="x-circle" /> 0/{{ $question->points }}
                    @endif
                </div>
            </div>

            @if($question->image_url)
            <div style="margin-bottom:8px">
                <img src="{{ $question->image_url }}" alt="" style="max-width:100%;max-height:160px;border-radius:8px;border:1px solid var(--border)">
            </div>
            @endif

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:0.83rem">
                <div>
                    <div style="color:var(--muted);font-weight:700;font-size:0.74rem;margin-bottom:3px">{{ $isAr ? 'إجابة الطالب' : 'STUDENT ANSWER' }}</div>
                    <div style="background:var(--surface2);border-radius:8px;padding:8px 10px;white-space:pre-wrap">{{ $answered ? $question->givenLabel($given) : '—' }}</div>
                    @if($question->hasJustification())
                    <div style="color:var(--muted);font-weight:700;font-size:0.74rem;margin:8px 0 3px">{{ $isAr ? 'التبرير' : 'JUSTIFICATION' }}</div>
                    <div style="background:var(--surface2);border-radius:8px;padding:8px 10px;white-space:pre-wrap">{{ $question->justificationFrom($given) ?: '—' }}</div>
                    @endif
                </div>
                <div>
                    <div style="color:var(--muted);font-weight:700;font-size:0.74rem;margin-bottom:3px">{{ $isAr ? 'الإجابة الصحيحة' : 'CORRECT ANSWER' }}</div>
                    <div style="background:rgba(62,201,122,0.08);border:1px solid rgba(62,201,122,0.25);border-radius:8px;padding:8px 10px;color:var(--green);white-space:pre-wrap">{{ $question->correctLabel() }}</div>
                </div>
            </div>
        </div>
        @endforeach
    </div>
</div>
@empty
<div class="card">
    <div class="empty-state">
        <div class="icon"><x-icon name="clipboard" /></div>
        <div class="empty-title">{{ $isAr ? 'لا توجد تسليمات بعد' : 'No submissions yet' }}</div>
        <div class="empty-hint">{{ $isAr ? 'ستظهر إجابات الطلاب هنا بعد أول تسليم.' : 'Student answers will appear here after the first submission.' }}</div>
    </div>
</div>
@endforelse
@endsection
