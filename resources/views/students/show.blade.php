@extends('layouts.app')
@section('title', $student->name)

@section('content')
@php
    $isAr       = app()->getLocale() === 'ar';
    $lastSeen   = $student->user?->last_seen_at;
    $lastAction = $student->activities->first();
    $fmt        = fn ($date) => $date ? \Carbon\Carbon::parse($date)->format('d M Y، h:i A') : '—';
@endphp
<div class="page-head">
    <div>
        <h2 style="margin-bottom:4px">{{ $student->name }}</h2>
        <div style="font-size:0.82rem;color:var(--muted)">
            {{ $isAr ? 'آخر نشاط:' : 'Last active:' }}
            <strong style="color:var(--text)">{{ $lastSeen ? $fmt($lastSeen) : ($isAr ? 'لم يسجل الدخول بعد' : 'Never signed in') }}</strong>
        </div>
    </div>
    <div style="display:flex;gap:8px">
        <a href="{{ route('students.edit', $student) }}" class="btn btn-ghost">{{ __('app.edit') }}</a>
        <a href="{{ route('students.index') }}" class="btn btn-ghost">← {{ __('app.back') }}</a>
    </div>
</div>

{{-- Stats --}}
<div class="grid-4" style="gap:14px;margin-bottom:20px">
    <div class="card" style="padding:16px">
        <div style="font-size:1.6rem;font-weight:900;color:var(--gold)">{{ $attemptsCount }}</div>
        <div style="font-size:0.8rem;color:var(--muted)">{{ $isAr ? 'محاولات الاختبارات' : 'Quiz attempts' }}</div>
    </div>
    <div class="card" style="padding:16px">
        <div style="font-size:1.6rem;font-weight:900;color:var(--green)">{{ $passedCount }}</div>
        <div style="font-size:0.8rem;color:var(--muted)">{{ $isAr ? 'اختبارات ناجحة' : 'Quizzes passed' }}</div>
    </div>
    <div class="card" style="padding:16px">
        <div style="font-size:1.6rem;font-weight:900">{{ round($averageScore) }}%</div>
        <div style="font-size:0.8rem;color:var(--muted)">{{ $isAr ? 'متوسط الدرجات' : 'Average score' }}</div>
    </div>
    <div class="card" style="padding:16px">
        <div style="font-size:1.6rem;font-weight:900;color:var(--blue)">{{ $student->lectures->count() }}</div>
        <div style="font-size:0.8rem;color:var(--muted)">{{ $isAr ? 'المحاضرات' : 'Lectures' }}</div>
    </div>
</div>

<div class="grid-2" style="gap:20px;margin-bottom:20px">
    {{-- Info --}}
    <div class="card">
        <div style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap">
            <span class="badge {{ $student->status === 'active' ? 'badge-green' : 'badge-red' }}">{{ __('app.' . $student->status) }}</span>
            <span class="badge badge-gold">{{ $student->level_label }}</span>
            <span class="badge badge-blue">{{ $isAr ? 'طالب' : 'Student' }}</span>
        </div>
        <table style="font-size:0.88rem;width:100%">
            <tr><td style="color:var(--muted);padding:6px 0;width:130px">{{ __('app.email') }}</td><td>{{ $student->email }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ __('app.phone') }}</td><td>{{ $student->phone ?? '—' }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ $isAr ? 'هاتف ولي الأمر' : 'Parent phone' }}</td><td>{{ $student->parent_phone ?? '—' }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ $isAr ? 'العنوان' : 'Address' }}</td><td>{{ $student->address ?? '—' }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ __('app.level') }}</td><td>{{ $student->level_label }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ __('app.enrolled_at') }}</td><td>{{ $student->enrolled_at ? \Carbon\Carbon::parse($student->enrolled_at)->format('d M Y') : '—' }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ $isAr ? 'آخر نشاط' : 'Last activity' }}</td><td>{{ $lastAction ? $fmt($lastAction->created_at) : '—' }}</td></tr>
            <tr><td style="color:var(--muted);padding:6px 0">{{ $isAr ? 'آخر ظهور' : 'Last seen' }}</td><td>{{ $lastSeen ? $fmt($lastSeen) : '—' }}</td></tr>
        </table>
    </div>

    {{-- Latest activity --}}
    <div class="card">
        <div class="card-title" style="margin-bottom:16px"><x-icon name="bolt" /> {{ $isAr ? 'آخر النشاطات' : 'Latest activity' }}</div>
        @forelse($student->activities->take(8) as $activity)
        <div style="display:flex;gap:10px;padding:8px 0;border-bottom:1px solid var(--border);align-items:flex-start">
            <span style="color:var(--gold);flex-shrink:0;margin-top:2px"><x-icon :name="$activity->icon()" /></span>
            <div style="flex:1">
                <div style="font-size:0.85rem">{{ $activity->description ?? $activity->type }}</div>
                <div style="font-size:0.74rem;color:var(--muted)">{{ $fmt($activity->created_at) }}</div>
            </div>
        </div>
        @empty
        <div class="text-muted" style="font-size:0.85rem">{{ __('app.no_data') }}</div>
        @endforelse
    </div>
</div>

{{-- Quizzes + extra attempts --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-title" style="margin-bottom:16px"><x-icon name="clipboard" /> {{ $isAr ? 'الاختبارات والفرص الإضافية' : 'Quizzes & extra attempts' }}</div>
    <div style="overflow-x:auto">
        <table style="width:100%;font-size:0.85rem;border-collapse:collapse;min-width:640px">
            <thead>
                <tr style="text-align:{{ $isAr ? 'right' : 'left' }};color:var(--muted);font-size:0.75rem">
                    <th style="padding:8px 6px">{{ $isAr ? 'الاختبار' : 'Quiz' }}</th>
                    <th style="padding:8px 6px">{{ $isAr ? 'المحاولات' : 'Attempts' }}</th>
                    <th style="padding:8px 6px">{{ $isAr ? 'أفضل نتيجة' : 'Best' }}</th>
                    <th style="padding:8px 6px">{{ $isAr ? 'الفرص الإضافية' : 'Extra chances' }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($quizzes as $quiz)
                @php
                    $quizAttempts = $attempts->where('quiz_id', $quiz->id);
                    $used         = $quizAttempts->count();
                    $grant        = $grants[$quiz->id] ?? null;
                    $allowed      = 1 + (int) ($grant->extra_attempts ?? 0);
                    $remaining    = max(0, $allowed - $used);
                    $best         = $quizAttempts->sortByDesc('percentage')->first();
                @endphp
                <tr style="border-top:1px solid var(--border)">
                    <td style="padding:10px 6px">
                        <div style="font-weight:600">{{ $quiz->title }}</div>
                        <div style="font-size:0.74rem;color:var(--muted)">
                            {{ $quiz->questions_count }} {{ __('app.questions') }}
                            @if($quiz->isTimed()) · {{ $quiz->duration_minutes }} {{ $isAr ? 'دقيقة' : 'min' }} @endif
                            @if($quiz->lecture) · {{ $quiz->lecture->title }} @endif
                        </div>
                    </td>
                    <td style="padding:10px 6px">
                        <span class="badge {{ $remaining > 0 ? 'badge-green' : 'badge-red' }}">{{ $used }}/{{ $allowed }}</span>
                        <div style="font-size:0.72rem;color:var(--muted);margin-top:3px">
                            {{ $isAr ? 'متبقي' : 'left' }}: {{ $remaining }}
                        </div>
                    </td>
                    <td style="padding:10px 6px">
                        @if($best)
                            <span class="badge {{ $best->passed ? 'badge-green' : 'badge-red' }}">{{ $best->percentage }}%</span>
                            <div style="font-size:0.72rem;color:var(--muted);margin-top:3px">{{ $best->completed_at?->format('d M Y') }}</div>
                        @else
                            <span style="color:var(--muted)">—</span>
                        @endif
                    </td>
                    <td style="padding:10px 6px">
                        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                            <form method="POST" action="{{ route('students.quizzes.grant', [$student, $quiz]) }}" style="display:flex;gap:6px;align-items:center">
                                @csrf
                                <input type="number" name="extra_attempts" value="1" min="1" max="10"
                                       style="width:64px;padding:6px 8px;border-radius:8px;border:1px solid var(--border);background:var(--surface2);color:var(--text);text-align:center">
                                <button type="submit" class="btn btn-primary btn-sm" title="{{ $isAr ? 'منح فرصة إضافية' : 'Grant extra attempt' }}">
                                    <x-icon name="plus" /> {{ $isAr ? 'منح' : 'Grant' }}
                                </button>
                            </form>
                            @if($grant)
                            <form method="POST" action="{{ route('students.quizzes.revoke', [$student, $quiz]) }}" onsubmit="return confirm('{{ $isAr ? 'إلغاء الفرص الإضافية لهذا الاختبار؟' : 'Revoke extra attempts for this quiz?' }}')">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">{{ $isAr ? 'إلغاء' : 'Revoke' }}</button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- All answers --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-title" style="margin-bottom:16px"><x-icon name="chart" /> {{ $isAr ? 'إجابات الطالب في الاختبارات' : 'Student quiz answers' }}</div>
    @forelse($attempts as $attempt)
    @php
        $snapshot      = $attempt->answer_snapshot ?? [];
        $liveQuestions = $attempt->quiz?->questions ?? collect();
        $liveIds       = $liveQuestions->pluck('id')->all();
        $pending       = $attempt->isPendingGrading();
    @endphp
    <details style="border:1px solid var(--border);border-radius:12px;padding:10px 14px;margin-bottom:10px">
        <summary style="cursor:pointer;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <strong style="font-size:0.88rem">{{ $attempt->quiz?->title ?? '—' }}</strong>
            <span class="badge badge-blue" style="font-size:0.68rem">{{ $isAr ? 'محاولة' : 'attempt' }} #{{ $attempt->attempt_number }}</span>
            <span class="badge {{ $pending ? 'badge-yellow' : ($attempt->passed ? 'badge-green' : 'badge-red') }}" style="font-size:0.68rem">
                {{ $pending ? ($isAr ? 'قيد التصحيح' : 'Pending') : ($attempt->passed ? __('app.passed') : __('app.failed')) }}
            </span>
            <span style="font-size:0.76rem;color:var(--muted)">{{ $attempt->score }}/{{ $attempt->total_points }} ({{ $attempt->percentage }}%) · {{ $fmt($attempt->completed_at) }}</span>
            <a href="{{ route('quizzes.results', [$attempt->quiz_id, 'attempt' => $attempt->id]) }}" onclick="event.stopPropagation()" style="font-size:0.76rem;color:var(--gold);margin-{{ $isAr ? 'right' : 'left' }}:auto">
                {{ $isAr ? 'فتح النتيجة' : 'Open result' }}
            </a>
        </summary>
        <div style="margin-top:12px;display:flex;flex-direction:column;gap:8px">
            @foreach($liveQuestions as $q)
            @php
                $given    = $attempt->answers[$q->id] ?? null;
                $manual   = $q->isManual();
                $isRight  = ! $manual && \App\Support\AnswerChecker::isCorrect($given, $q);
                $manualPts = $attempt->manual_scores[$q->id] ?? null;
            @endphp
            <div style="display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:8px;background:var(--surface2);border-radius:8px;padding:8px 10px;font-size:0.8rem">
                <div style="font-weight:600">{{ $q->question_text }}</div>
                <div>
                    <span style="color:var(--muted);font-size:0.72rem">{{ $isAr ? 'إجابته' : 'Given' }}:</span>
                    {{ $q->givenLabel($given) }}
                    @if($q->hasJustification())
                    <div style="color:var(--muted);font-size:0.74rem;margin-top:2px">{{ $isAr ? 'التبرير' : 'Reason' }}: {{ $q->justificationFrom($given) ?: '—' }}</div>
                    @endif
                </div>
                <div style="display:flex;gap:6px;align-items:center;justify-content:space-between">
                    <span style="font-size:0.74rem;color:{{ $manual ? 'var(--gold)' : ($isRight ? 'var(--green)' : 'var(--red)') }}">
                        @if($manual)
                            <x-icon name="clipboard" /> {{ $manualPts !== null ? $manualPts : '—' }}/{{ $q->points }}
                        @elseif($isRight)
                            <x-icon name="check-circle" /> {{ $isAr ? 'صحيح' : 'Correct' }}
                        @else
                            <x-icon name="x-circle" /> {{ $isAr ? 'خطأ' : 'Wrong' }}
                        @endif
                    </span>
                    @if(! $manual && ! $isRight)
                    <span style="font-size:0.72rem;color:var(--green)">{{ $q->correctLabel() }}</span>
                    @endif
                </div>
            </div>
            @endforeach

            {{-- Questions deleted from the quiz keep their stored snapshot. --}}
            @foreach($snapshot as $qid => $snap)
                @continue(in_array($qid, $liveIds, true) || in_array((string) $qid, array_map('strval', $liveIds), true))
                <div style="display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:8px;background:var(--surface2);border-radius:8px;padding:8px 10px;font-size:0.8rem;opacity:0.85">
                    <div style="font-weight:600">{{ $snap['text'] ?? '—' }}</div>
                    <div>{{ $snap['given_label'] ?? '—' }}</div>
                    <div style="font-size:0.74rem;color:{{ ($snap['is_correct'] ?? false) ? 'var(--green)' : 'var(--red)' }}">
                        {{ ($snap['is_correct'] ?? false) ? ($isAr ? 'صحيح' : 'Correct') : ($isAr ? 'خطأ' : 'Wrong') }}
                    </div>
                </div>
            @endforeach
        </div>
    </details>
    @empty
    <div class="text-muted" style="font-size:0.85rem">{{ $isAr ? 'لم يسلم الطالب أي اختبار بعد.' : 'This student has not submitted any quiz yet.' }}</div>
    @endforelse
</div>

<div class="grid-2" style="gap:20px">
    {{-- Lectures --}}
    <div class="card">
        <div class="card-title" style="margin-bottom:16px"><x-icon name="video" /> {{ __('app.lectures') }} ({{ $student->lectures->count() }})</div>
        @forelse($student->lectures as $lecture)
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
            <div>
                <div style="font-weight:600;font-size:0.88rem">{{ $lecture->title }}</div>
                <div style="color:var(--muted);font-size:0.78rem">{{ $lecture->category }}</div>
            </div>
            <span class="badge {{ $lecture->pivot->completed ? 'badge-green' : 'badge-yellow' }}">
                @if($lecture->pivot->completed)<x-icon name="check" />@else ... @endif
            </span>
        </div>
        @empty
        <div class="text-muted" style="padding:12px 0;font-size:0.85rem">{{ __('app.no_data') }}</div>
        @endforelse
    </div>

    {{-- Subscription + payments + codes --}}
    <div>
        <div class="card">
            <div class="card-title" style="margin-bottom:14px"><x-icon name="card" /> {{ $isAr ? 'الاشتراكات والمدفوعات' : 'Subscriptions & payments' }}</div>
            @forelse($student->subscriptions as $subscription)
            <div style="padding:8px 0;border-bottom:1px solid var(--border);font-size:0.82rem">
                <div style="display:flex;justify-content:space-between;gap:8px">
                    <strong>{{ $subscription->plan->name ?? '—' }}</strong>
                    <span class="badge {{ $subscription->status === 'active' ? 'badge-green' : 'badge-yellow' }}">{{ $subscription->status }}</span>
                </div>
                <div style="color:var(--muted);font-size:0.75rem">{{ $subscription->starts_at?->format('d M Y') }} → {{ $subscription->ends_at?->format('d M Y') }}</div>
            </div>
            @empty
            <div class="text-muted" style="font-size:0.85rem">{{ $isAr ? 'لا توجد اشتراكات.' : 'No subscriptions.' }}</div>
            @endforelse

            @if($student->payments->isNotEmpty())
            <div class="divider" style="margin:12px 0"></div>
            @foreach($student->payments as $payment)
            <div style="display:flex;justify-content:space-between;gap:8px;padding:6px 0;font-size:0.82rem">
                <div>
                    <strong>{{ number_format($payment->amount, 2) }}</strong>
                    <span style="color:var(--muted)">· {{ $payment->method_label }}</span>
                    <div style="color:var(--muted);font-size:0.74rem">{{ $payment->reference_number }}</div>
                </div>
                <span class="badge {{ $payment->status === 'approved' ? 'badge-green' : ($payment->status === 'rejected' ? 'badge-red' : 'badge-yellow') }}">{{ $payment->status }}</span>
            </div>
            @endforeach
            @endif
        </div>

        <div class="card mt-4">
            <div class="card-title" style="margin-bottom:14px"><x-icon name="ticket" /> {{ $isAr ? 'أكواد الفتح المستخدمة' : 'Access codes used' }}</div>
            @forelse($student->accessCodeUsages as $usage)
            <div style="padding:8px 0;border-bottom:1px solid var(--border);font-size:0.82rem">
                <div style="display:flex;justify-content:space-between;gap:8px">
                    <strong style="font-family:'JetBrains Mono',monospace">{{ $usage->code->code ?? '—' }}</strong>
                    <span style="color:var(--muted);font-size:0.74rem">{{ $fmt($usage->created_at) }}</span>
                </div>
                <div style="color:var(--muted);font-size:0.74rem">{{ $usage->code?->lectures->pluck('title')->implode('، ') }}</div>
            </div>
            @empty
            <div class="text-muted" style="font-size:0.85rem">{{ $isAr ? 'لم يستخدم أي كود.' : 'No codes used.' }}</div>
            @endforelse
        </div>
    </div>
</div>

{{-- Full activity timeline --}}
<div class="card mt-4">
    <div class="card-title" style="margin-bottom:16px"><x-icon name="clock" /> {{ $isAr ? 'سجل النشاط الكامل' : 'Full activity log' }}</div>
    @forelse($student->activities as $activity)
    <div style="display:flex;gap:12px;padding:9px 0;border-bottom:1px solid var(--border);align-items:flex-start">
        <span style="color:var(--gold);flex-shrink:0;margin-top:2px"><x-icon :name="$activity->icon()" /></span>
        <div style="flex:1">
            <div style="font-size:0.86rem">{{ $activity->description ?? $activity->type }}</div>
            <div style="font-size:0.74rem;color:var(--muted)">{{ $fmt($activity->created_at) }}</div>
        </div>
        <span class="badge" style="font-size:0.66rem">{{ $activity->type }}</span>
    </div>
    @empty
    <div class="text-muted" style="font-size:0.85rem">{{ $isAr ? 'لا يوجد نشاط مسجل بعد.' : 'No activity recorded yet.' }}</div>
    @endforelse
</div>
@endsection
