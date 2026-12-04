{{-- Answer input widgets for one question — expects $question, optional $given --}}
@php
    $labels     = \App\Models\Question::OPTION_LABELS;
    $name       = "answers[{$question->id}]";
    $given      = $given ?? null;
    $shuffle    = fn (array $items) => collect($items)->shuffle()->values()->all();
    $isChoice   = $question->isChoiceType();
    $choice     = $isChoice ? \App\Support\AnswerChecker::canonical($question->choiceFrom($given), $question) : null;
    $justify    = $question->justificationFrom($given);
    $savedPair  = is_array($given) ? array_values($given) : [];
    $isAr       = app()->getLocale() === 'ar';

    $storedOrder = is_array($given) ? array_values($given) : [];
    $allItems    = collect($question->items());
    $restored    = collect($storedOrder)->filter(fn ($item) => $allItems->contains($item))->values();
    $remaining   = $allItems->reject(fn ($item) => $restored->contains($item))->shuffle()->values();
    $ordered     = $restored->concat($remaining)->all();
@endphp

@if($question->requiresImage() && $question->image_url)
    <div style="margin-bottom:14px">
        <img src="{{ $question->image_url }}" alt="{{ $isAr ? 'صورة السؤال' : 'Question image' }}"
             style="max-width:100%;max-height:360px;border-radius:12px;border:1px solid var(--border);display:block">
    </div>
@endif

@switch($question->type)
    @case('mcq')
    @case('image_mcq')
        <div style="display:flex;flex-direction:column;gap:8px">
            @foreach(($question->option_list ?? []) as $idx => $text)
            @php $letter = chr(97 + $idx); @endphp
            <label class="answer-choice" style="display:flex;align-items:center;gap:10px;cursor:pointer;padding:10px 14px;border-radius:10px;border:1px solid {{ $choice === $letter ? 'var(--gold)' : 'var(--border)' }};transition:border 0.2s">
                <input type="radio" name="{{ $name }}" value="{{ $letter }}" style="accent-color:var(--gold);width:auto" required @checked($choice === $letter)>
                <span style="font-size:0.88rem">
                    <strong style="color:var(--gold)">{{ $labels[$idx] ?? strtoupper($letter) }}</strong>
                    &nbsp; {{ $text }}
                </span>
            </label>
            @endforeach
        </div>
        @break

    @case('mcq_justify')
        <div style="display:flex;flex-direction:column;gap:8px">
            @foreach(($question->option_list ?? []) as $idx => $text)
            @php $letter = chr(97 + $idx); @endphp
            <label class="answer-choice" style="display:flex;align-items:center;gap:10px;cursor:pointer;padding:10px 14px;border-radius:10px;border:1px solid {{ $choice === $letter ? 'var(--gold)' : 'var(--border)' }};transition:border 0.2s">
                <input type="radio" name="{{ $name }}[choice]" value="{{ $letter }}" style="accent-color:var(--gold);width:auto" required @checked($choice === $letter)>
                <span style="font-size:0.88rem">
                    <strong style="color:var(--gold)">{{ $labels[$idx] ?? strtoupper($letter) }}</strong>
                    &nbsp; {{ $text }}
                </span>
            </label>
            @endforeach
        </div>
        <div class="form-group" style="margin-top:14px;margin-bottom:0">
            <label>{{ $isAr ? 'برر اختيارك' : 'Justify your choice' }}</label>
            <textarea name="{{ $name }}[justification]" rows="3"
                      placeholder="{{ $isAr ? 'اكتب سبب اختيارك لهذه الإجابة...' : 'Explain why you chose this answer...' }}"
                      style="width:100%;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface2);color:var(--text);resize:vertical">{{ $justify }}</textarea>
        </div>
        @break

    @case('image_written')
        <textarea name="{{ $name }}" rows="6"
                  placeholder="{{ $isAr ? 'اكتب إجابتك بالتفصيل...' : 'Write your answer in detail...' }}"
                  style="width:100%;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface2);color:var(--text);resize:vertical">{{ is_string($given) ? $given : '' }}</textarea>
        <div class="form-hint" style="margin-top:6px"><x-icon name="clipboard" /> {{ $isAr ? 'سيتم تصحيح هذا السؤال يدوياً وسيظهر نتيجته لاحقاً.' : 'This question is graded manually; the result appears later.' }}</div>
        @break

    @case('true_false')
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            @foreach(['true' => 'صح', 'false' => 'خطأ'] as $value => $label)
            <label class="answer-choice" style="flex:1;min-width:140px;display:flex;align-items:center;justify-content:center;gap:10px;cursor:pointer;padding:14px;border-radius:10px;border:1px solid {{ (string) $given === $value ? 'var(--gold)' : 'var(--border)' }};transition:border 0.2s;font-weight:700">
                <input type="radio" name="{{ $name }}" value="{{ $value }}" style="accent-color:var(--gold);width:auto" required @checked((string) $given === $value)>
                <span>
                    @if($value === 'true')<x-icon name="check" />@else<x-icon name="x" />@endif
                    {{ $label }}
                </span>
            </label>
            @endforeach
        </div>
        @break

    @case('fill_blank')
        <input type="text" name="{{ $name }}" required autocomplete="off"
               value="{{ is_string($given) ? $given : '' }}"
               placeholder="{{ $isAr ? 'اكتب إجابتك هنا...' : 'Type your answer...' }}"
               style="width:100%;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface2);color:var(--text)">
        @break

    @case('essay')
        <textarea name="{{ $name }}" rows="5"
                  placeholder="{{ $isAr ? 'اكتب إجابتك بالتفصيل...' : 'Write your answer in detail...' }}"
                  style="width:100%;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface2);color:var(--text);resize:vertical">{{ is_string($given) ? $given : '' }}</textarea>
        <div class="form-hint" style="margin-top:6px"><x-icon name="clipboard" /> {{ $isAr ? 'سيتم تصحيح هذا السؤال يدوياً وسيظهر نتيجته لاحقاً.' : 'This question is graded manually; the result appears later.' }}</div>
        @break

    @case('matching')
        @php $rights = $shuffle(collect($question->pairs())->pluck('right')->all()); @endphp
        <div style="display:flex;flex-direction:column;gap:10px">
            @foreach($question->pairs() as $idx => $pair)
            @php $saved = $savedPair[$idx] ?? null; @endphp
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <span style="flex:1;min-width:140px;font-weight:600;font-size:0.9rem">{{ $idx + 1 }}. {{ $pair['left'] }}</span>
                <span style="color:var(--muted)">↔</span>
                <select name="{{ $name }}[{{ $idx }}]" required style="flex:1;min-width:160px;padding:10px 12px;border-radius:10px;border:1px solid var(--border);background:var(--surface2);color:var(--text)">
                    <option value="">— {{ $isAr ? 'اختر المقابل' : 'Pick a match' }} —</option>
                    @foreach($rights as $right)
                    <option value="{{ $right }}" @selected($saved === $right)>{{ $right }}</option>
                    @endforeach
                </select>
            </div>
            @endforeach
        </div>
        @break

    @case('ordering')
        <ul class="ordering-list" style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
            @foreach($ordered as $item)
            <li style="display:flex;gap:10px;align-items:center;padding:10px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface2)">
                <input type="hidden" name="{{ $name }}[]" value="{{ $item }}">
                <span class="order-num" style="font-weight:800;font-family:monospace;color:var(--gold);font-size:0.85rem;min-width:22px"></span>
                <span style="flex:1;font-size:0.9rem">{{ $item }}</span>
                <button type="button" class="order-up" style="background:none;border:1px solid var(--border);border-radius:8px;color:var(--text);cursor:pointer;padding:4px 10px">↑</button>
                <button type="button" class="order-down" style="background:none;border:1px solid var(--border);border-radius:8px;color:var(--text);cursor:pointer;padding:4px 10px">↓</button>
            </li>
            @endforeach
        </ul>
        <div class="form-hint" style="margin-top:6px">{{ $isAr ? 'رتب العناصر باستخدام الأسهم ↑ ↓' : 'Arrange items using the ↑ ↓ arrows' }}</div>
        @break
@endswitch
