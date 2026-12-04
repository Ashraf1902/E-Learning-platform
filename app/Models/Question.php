<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    public const TYPES = [
        'mcq'           => 'اختيار من متعدد',
        'true_false'    => 'صح / خطأ',
        'fill_blank'    => 'أكمل الفراغ',
        'essay'         => 'سؤال مقالي',
        'matching'      => 'توصيل',
        'ordering'      => 'ترتيب',
        'mcq_justify'   => 'اختر وبرر',
        'image_mcq'     => 'صورة + اختيار من متعدد',
        'image_written' => 'صورة + إجابة مكتوبة',
    ];

    public const OPTION_LABELS = ['أ', 'ب', 'ج', 'د', 'هـ', 'و', 'ز', 'ح'];

    /** Types that store a correct option letter and render options. */
    public const CHOICE_TYPES = ['mcq', 'mcq_justify', 'image_mcq'];

    /** Types that must be graded manually by the teacher. */
    public const MANUAL_TYPES = ['essay', 'image_written'];

    protected $fillable = [
        'quiz_id', 'type', 'question_text',
        'option_a', 'option_b', 'option_c', 'option_d',
        'options', 'image_path', 'data', 'correct_answer', 'points', 'position',
    ];

    protected $casts = [
        'options'  => 'array',
        'data'     => 'array',
        'position' => 'integer',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * The effective choices for choice-based questions.
     * MCQ falls back to the legacy option_a..d columns, so old
     * production questions keep rendering without any data migration.
     */
    public function getOptionListAttribute(): ?array
    {
        if (in_array($this->type, self::CHOICE_TYPES, true)) {
            if (!empty($this->options) && is_array($this->options)) {
                return array_values($this->options);
            }

            return array_values(array_filter([
                $this->option_a, $this->option_b, $this->option_c, $this->option_d,
            ], fn ($o) => $o !== null && $o !== ''));
        }

        if ($this->type === 'true_false') {
            return ['true' => 'صح', 'false' => 'خطأ'];
        }

        return null;
    }

    public function isChoiceType(): bool
    {
        return in_array($this->type, self::CHOICE_TYPES, true);
    }

    public function isManual(): bool
    {
        return in_array($this->type, self::MANUAL_TYPES, true);
    }

    public function isAutoGraded(): bool
    {
        return ! $this->isManual();
    }

    public function requiresImage(): bool
    {
        return in_array($this->type, ['image_mcq', 'image_written'], true);
    }

    public function hasJustification(): bool
    {
        return $this->type === 'mcq_justify';
    }

    /** Public URL for the uploaded question photo (served through a safe route). */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        $relative = \Illuminate\Support\Str::after($this->image_path, 'quiz-images/');

        if ($relative === $this->image_path) {
            $relative = ltrim($this->image_path, '/');
        }

        return route('files.quiz-image', ['path' => $relative]);
    }

    public function pairs(): array
    {
        return $this->data['pairs'] ?? [];
    }

    public function items(): array
    {
        return array_values($this->options ?? []);
    }

    public function acceptedAnswers(): array
    {
        $answers = array_merge(
            array_values(array_filter([$this->correct_answer])),
            $this->data['accepted'] ?? []
        );

        return array_values(array_unique($answers));
    }

    /** Human-readable label of the correct answer (for reviews/results). */
    public function correctLabel(): string
    {
        return match ($this->type) {
            'mcq', 'mcq_justify', 'image_mcq' => $this->optionForLetter(
                    \App\Support\AnswerChecker::canonical($this->correct_answer, $this)
                ) ?? (string) $this->correct_answer,
            'true_false' => $this->correct_answer === 'true' ? 'صح' : 'خطأ',
            'fill_blank' => $this->acceptedAnswers() ? implode(' أو ', $this->acceptedAnswers()) : '—',
            'matching' => collect($this->pairs())
                ->map(fn ($p) => "{$p['left']} ↔ {$p['right']}")
                ->implode('  |  '),
            'ordering' => implode(' ← ', $this->items()),
            'essay', 'image_written' => 'تصحيح يدوي',
            default => (string) $this->correct_answer,
        };
    }

    /** Human-readable label of the student's given answer. */
    public function givenLabel(mixed $given): string
    {
        if ($given === null || $given === '' || $given === []) {
            return '—';
        }

        return match ($this->type) {
            'mcq', 'image_mcq' => $this->optionForLetter(
                    \App\Support\AnswerChecker::canonical($given, $this)
                ) ?? (string) $given,
            'mcq_justify' => $this->justificationLabel($given),
            'true_false' => in_array($given, ['true', '1', true], true) ? 'صح' : 'خطأ',
            'matching' => collect((array) $given)
                ->map(fn ($right, $leftIndex) => ($this->pairs()[$leftIndex]['left'] ?? "?") . ' ↔ ' . $right)
                ->implode('  |  '),
            'ordering' => implode(' ← ', array_values((array) $given)),
            default => is_array($given) ? implode(', ', $given) : (string) $given,
        };
    }

    /** Extract the chosen letter from a "choose and justify" answer. */
    public function choiceFrom(mixed $given): mixed
    {
        if (is_array($given)) {
            return $given['choice'] ?? null;
        }

        return $given;
    }

    /** Extract the written justification from a "choose and justify" answer. */
    public function justificationFrom(mixed $given): ?string
    {
        if (! is_array($given)) {
            return null;
        }

        $text = trim((string) ($given['justification'] ?? ''));

        return $text === '' ? null : $text;
    }

    private function justificationLabel(mixed $given): string
    {
        $choice = $this->optionForLetter(
            \App\Support\AnswerChecker::canonical($this->choiceFrom($given), $this)
        ) ?? (string) $this->choiceFrom($given);
        $reason = $this->justificationFrom($given);

        return $reason
            ? $choice . ' — ' . $reason
            : $choice;
    }

    private function optionForLetter(mixed $letter): ?string
    {
        $list = $this->option_list;
        if (!is_string($letter) || $list === null) {
            return null;
        }

        $index = strpos('abcdefgh', mb_strtolower($letter));
        if ($index === false || !isset($list[$index])) {
            return null;
        }

        return $list[$index];
    }
}
