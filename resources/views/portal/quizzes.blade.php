@extends('portal.layout')
@section('title', __('app.my_quizzes'))

@section('content')
@php $isAr = app()->getLocale() === 'ar'; @endphp

@if($quizzes->count())
<div class="lecture-grid">
    @foreach($quizzes as $quiz)
    @php
        $quizAttempts = $student->completedAttempts->where('quiz_id', $quiz->id);
        $attempt      = $quizAttempts->sortByDesc('completed_at')->first();
        $best         = $quizAttempts->sortByDesc('percentage')->first();
        $used         = $quizAttempts->count();
        $grant        = $student->quizGrants->firstWhere('quiz_id', $quiz->id);
        $allowed      = 1 + (int) ($grant->extra_attempts ?? 0);
        $remaining    = max(0, $allowed - $used);
        $draft        = $drafts[$quiz->id] ?? null;
        $taken        = $attempt !== null;
        $pct          = $attempt?->percentage ?? 0;
        $state        = $pct >= 70 ? 'is-pass' : ($pct >= 50 ? '' : 'is-fail');
    @endphp
    <div class="lecture-card">
        <div class="lecture-card-top">
            <div class="lecture-card-icon"><x-icon name="clipboard" /></div>
            @if($draft)
                <span class="badge badge-blue"><x-icon name="clock" /> {{ $isAr ? 'قيد الحل' : 'In progress' }}</span>
            @elseif($taken)
                <span class="badge {{ $attempt->passed ? 'badge-green' : 'badge-red' }}">
                    {{ $attempt->passed ? __('app.passed') : __('app.failed') }}
                </span>
            @else
                <span class="badge badge-yellow">{{ __('app.not_taken') }}</span>
            @endif
        </div>
        <div class="lecture-card-title">{{ $quiz->title }}</div>
        <div class="lecture-card-meta" style="flex-wrap:wrap;gap:6px">
            <span class="badge badge-blue">{{ $quiz->questions_count }} {{ __('app.questions') }}</span>
            <span>{{ __('app.pass_score') }} {{ $quiz->pass_score }}%</span>
            @if($quiz->isTimed())
            <span class="badge badge-yellow"><x-icon name="clock" /> {{ $quiz->duration_minutes }} {{ $isAr ? 'د' : 'min' }}</span>
            @endif
            <span class="badge {{ $remaining > 0 ? 'badge-green' : 'badge-red' }}">
                {{ $isAr ? 'المحاولات' : 'Attempts' }}: {{ $used }}/{{ $allowed }}
            </span>
            @if($grant)
            <span class="badge badge-gold">{{ $isAr ? 'فرصة إضافية' : 'Extra chance' }}</span>
            @endif
        </div>
        <div class="cell-sub" style="margin:0">{{ $quiz->lecture->title ?? '—' }}</div>

        @if($taken)
        <div style="display:flex;align-items:center;gap:8px">
            <div class="progress" style="flex:1">
                <div class="progress-fill {{ $state === 'is-pass' ? 'is-pass' : ($state === 'is-fail' ? 'is-fail' : '') }}" style="width:{{ $pct }}%"></div>
            </div>
            <span class="score-text {{ $state === 'is-pass' ? 'is-pass' : ($state === 'is-fail' ? 'is-fail' : 'is-mid') }}">{{ $pct }}%</span>
        </div>
        <div class="cell-sub" style="margin:0;font-size:0.76rem">
            {{ $isAr ? 'أفضل نتيجة' : 'Best' }}: {{ $best?->score }}/{{ $best?->total_points }}
            · {{ $isAr ? 'آخر محاولة' : 'Latest' }}: {{ $attempt->completed_at?->format('d M Y') }}
        </div>
        @endif

        <div class="lecture-card-foot" style="flex-wrap:wrap;gap:8px">
            @if($draft)
                <a href="{{ route('portal.quizzes.take', $quiz) }}" class="btn btn-primary btn-sm"><x-icon name="play" /> {{ $isAr ? 'استكمال الاختبار' : 'Resume quiz' }}</a>
            @elseif($remaining > 0)
                <a href="{{ route('portal.quizzes.take', $quiz) }}" class="btn {{ $taken ? 'btn-ghost' : 'btn-primary' }} btn-sm">
                    <x-icon name="play" /> {{ $taken ? ($isAr ? 'محاولة أخرى' : 'Try again') : __('app.take_quiz') }}
                </a>
            @endif
            @if($taken)
                <a href="{{ route('portal.results.review', $attempt->id) }}" class="btn btn-ghost btn-sm"><x-icon name="search" /> {{ __('app.review') }}</a>
            @endif
            @if(!$draft && $remaining === 0)
                <span class="badge badge-red">{{ $isAr ? 'لا توجد محاولات متبقية' : 'No attempts left' }}</span>
            @endif
        </div>
    </div>
    @endforeach
</div>

<div class="pagination" style="margin-top:20px">{{ $quizzes->links() }}</div>
@else
<div class="card">
    <div class="empty-state">
        <div class="icon"><x-icon name="clipboard" /></div>
        <div class="empty-title">{{ $isAr ? 'لا توجد اختبارات متاحة' : 'No quizzes available' }}</div>
        <div class="empty-hint">{{ $isAr ? 'ستظهر الاختبارات المرتبطة بمحاضراتك هنا بعد تفعيل الوصول.' : 'Quizzes linked to your lectures will appear here once access is active.' }}</div>
        <a href="{{ route('portal.lectures') }}" class="btn btn-ghost btn-sm"><x-icon name="video" /> {{ __('app.my_lectures') }}</a>
    </div>
</div>
@endif
@endsection
