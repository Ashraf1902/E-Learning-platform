@extends('portal.layout')
@section('title', __('app.take_quiz'))

@section('content')
@php $isAr = app()->getLocale() === 'ar'; @endphp
<div class="page-head">
    <h2><x-icon name="clipboard" /> {{ $quiz->title }}</h2>
    <a href="{{ route('portal.quizzes') }}" class="btn btn-ghost">← {{ __('app.back') }}</a>
</div>

<div style="max-width:760px">
    <div class="card" style="margin-bottom:20px">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
            <div style="flex:1;min-width:220px">
                <p style="color:var(--muted);margin:0">{{ $quiz->description ?? ($isAr ? 'أجب على جميع الأسئلة أدناه.' : 'Answer all questions below.') }}</p>
                <div style="margin-top:10px;font-size:0.85rem;color:var(--muted)">
                    {{ $isAr ? 'درجة النجاح:' : 'Pass score:' }}
                    <strong style="color:var(--gold)">{{ $quiz->pass_score }}%</strong> ·
                    {{ $isAr ? 'عدد الأسئلة:' : 'Questions:' }}
                    <strong style="color:var(--gold)">{{ $quiz->questions->count() }}</strong> ·
                    {{ $isAr ? 'المحاولة:' : 'Attempt:' }}
                    <strong style="color:var(--gold)">#{{ $attempt->attempt_number }}</strong>
                    @if($quiz->hasEssayQuestions())
                    <br><span style="color:var(--gold)"><x-icon name="clipboard" /> {{ $isAr ? 'يحتوي هذا الاختبار على أسئلة تُصحَّح يدوياً.' : 'This quiz contains manually graded questions.' }}</span>
                    @endif
                </div>
            </div>
            @if($quiz->isTimed())
            <div id="timer-box" style="text-align:center;min-width:130px;padding:12px 18px;border-radius:14px;border:1px solid var(--border);background:var(--surface2)">
                <div style="font-size:0.72rem;color:var(--muted);font-weight:700;letter-spacing:0.08em">{{ $isAr ? 'الوقت المتبقي' : 'TIME LEFT' }}</div>
                <div id="quiz-timer" style="font-size:1.8rem;font-weight:900;font-family:'JetBrains Mono',monospace;color:var(--gold)">--:--</div>
            </div>
            @endif
        </div>
        <div class="alert alert-info" style="margin:16px 0 0">
            <x-icon name="clock" />
            <div>{{ $isAr
                ? 'يتم حفظ إجاباتك تلقائياً. إذا خرجت من صفحة الاختبار أو انتهى الوقت، يتم تسليم الإجابات التي أكملتها تلقائياً.'
                : 'Your answers are saved automatically. If you leave the quiz page or time runs out, the answers you completed are submitted automatically.' }}</div>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.quizzes.submit', $quiz) }}" id="quiz-form">
        @csrf
        <input type="hidden" name="attempt_id" value="{{ $attempt->id }}">

        @foreach($quiz->questions as $i => $question)
        <div class="card" style="margin-bottom:16px">
            <div style="font-weight:700;margin-bottom:14px">
                <span style="color:var(--gold);font-family:monospace;font-size:0.8rem">{{ $i + 1 }}</span>
                &nbsp; {{ $question->question_text }}
                <span style="color:var(--muted);font-size:0.78rem;font-weight:400"> · {{ $question->points }} {{ __('app.pts') }}</span>
                <span class="badge badge-blue" style="font-size:0.68rem;vertical-align:middle">{{ \App\Models\Question::TYPES[$question->type] ?? $question->type }}</span>
            </div>
            @include('quizzes._answer-widgets', [
                'question' => $question,
                'given'    => $attempt->answers[$question->id] ?? null,
            ])
        </div>
        @endforeach

        <div class="card">
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:14px">
                {{ __('app.submit_quiz') }} →
            </button>
            <div class="form-hint" style="text-align:center;margin-top:10px">
                {{ $isAr ? 'بمجرد التسليم لا يمكن تعديل الإجابات.' : 'Once submitted, answers cannot be changed.' }}
            </div>
        </div>
    </form>
</div>
@include('quizzes._ordering-script')

@push('scripts')
<script>
(function () {
    const form        = document.getElementById('quiz-form');
    const submitUrl   = @json(route('portal.quizzes.submit', $quiz));
    const autosaveUrl = @json(route('portal.quizzes.autosave', $quiz));
    const resultUrl   = @json(route('portal.quizzes.results', ['quiz' => $quiz->id, 'attempt' => $attempt->id]));
    const timerEl     = document.getElementById('quiz-timer');
    let remaining     = @json($attempt->secondsRemaining());
    let submitted     = false;

    function submit(auto) {
        if (submitted) return;
        submitted = true;

        const data = new FormData(form);
        if (auto) data.append('auto', '1');

        fetch(submitUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            window.location.href = response.url || resultUrl;
        }).catch(function () {
            // Network failure: fall back to a normal form post.
            submitted = false;
            if (auto) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'auto';
                hidden.value = '1';
                form.appendChild(hidden);
            }
            form.submit();
        });
    }

    form.addEventListener('submit', function () {
        submitted = true;
    });

    // Leave the page (navigation, tab close, back button) → submit what is done.
    window.addEventListener('pagehide', function () {
        if (submitted) return;
        const data = new FormData(form);
        data.append('auto', '1');
        submitted = true;

        if (navigator.sendBeacon) {
            navigator.sendBeacon(submitUrl, data);
        }
    });

    // Periodically persist answers so a crash / timeout still has them.
    if (autosaveUrl) {
        setInterval(function () {
            if (submitted) return;
            fetch(autosaveUrl, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(function () {});
        }, 12000);
    }

    // Countdown + auto-submit on expiry.
    if (timerEl && remaining !== null) {
        function tick() {
            if (remaining <= 0) {
                timerEl.textContent = '00:00';
                clearInterval(interval);
                submit(true);
                return;
            }

            const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
            const seconds = String(remaining % 60).padStart(2, '0');
            timerEl.textContent = minutes + ':' + seconds;

            if (remaining <= 60) {
                timerEl.style.color = 'var(--red)';
            }

            remaining--;
        }

        const interval = setInterval(tick, 1000);
        tick();
    }
})();
</script>
@endpush
@endsection
