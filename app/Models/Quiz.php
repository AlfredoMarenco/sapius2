<?php

namespace App\Models;

use App\Concerns\MapsLegacyAttributes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Evaluación, quiz o simulador de una lección/curso (tabla legacy `pruebas`, usa MapsLegacyAttributes).
 * Traduce course_id->curso_id, lesson_id->leccion_id, title->titulo, time_limit->tiempo, attempts_allowed->oportunidades, is_active->activo.
 * Relaciones: course(), lesson(), questions().
 */
#[Fillable(['course_id', 'lesson_id', 'title', 'description', 'type', 'time_limit', 'attempts_allowed', 'is_active', 'feedback_scope', 'prevent_backtrack', 'shuffle_questions', 'shuffle_answers', 'tiempo_caducidad', 'tiempo_vigencia', 'passing_score'])]
class Quiz extends Model
{
    use MapsLegacyAttributes;

    public const FEEDBACK_SCOPE_INCORRECT_ONLY = 'incorrect_only';

    public const FEEDBACK_SCOPE_ALL = 'all';

    public const FEEDBACK_SCOPE_CORRECT_ONLY = 'correct_only';

    public const FEEDBACK_SCOPE_NONE = 'none';

    protected $table = 'pruebas';

    protected $appends = ['is_scheduled', 'available_at', 'expires_at', 'passing_score'];

    protected $legacyMapping = [
        'course_id' => 'curso_id',
        'lesson_id' => 'leccion_id',
        'title' => 'titulo',
        'description' => 'descripcion',
        'type' => 'tipo',
        'time_limit' => 'tiempo',
        'attempts_allowed' => 'oportunidades',
        'is_active' => 'activo',
    ];

    public static function normalizeTimeDuration(mixed $raw, string $default = '00:10:00'): string
    {
        if ($raw === null || trim((string) $raw) === '') {
            return $default;
        }

        $str = trim((string) $raw);
        if (is_numeric($str)) {
            $mins = max(0, (int) $str);

            return sprintf('%02d:%02d:00', intdiv($mins, 60), $mins % 60);
        }

        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $str)) {
            $parts = explode(':', $str);

            return count($parts) === 2
                ? sprintf('%02d:%02d:00', (int) $parts[0], (int) $parts[1])
                : sprintf('%02d:%02d:%02d', (int) $parts[0], (int) $parts[1], (int) $parts[2]);
        }

        return $default;
    }

    protected static function booted()
    {
        static::creating(function ($quiz) {
            if (empty($quiz->curso_id) && ! empty($quiz->leccion_id)) {
                $lesson = Lesson::withoutGlobalScopes()->find($quiz->leccion_id);
                if ($lesson) {
                    $quiz->curso_id = $lesson->curso_id;
                }
            }
            if (empty($quiz->activo)) {
                $quiz->activo = 'si';
            }
            if (empty($quiz->tipo)) {
                $quiz->tipo = 'EXANI';
            }
            if (empty($quiz->feedback_scope)) {
                $quiz->feedback_scope = self::FEEDBACK_SCOPE_INCORRECT_ONLY;
            }
        });

        static::saving(function ($quiz) {
            if ($quiz->tiempo_caducidad === null || $quiz->tiempo_caducidad === '' || ! is_numeric($quiz->tiempo_caducidad)) {
                $quiz->tiempo_caducidad = 20;
            } else {
                $quiz->tiempo_caducidad = max(0, (int) $quiz->tiempo_caducidad);
            }

            if ($quiz->tiempo_vigencia === null || trim((string) $quiz->tiempo_vigencia) === '') {
                $quiz->tiempo_vigencia = '00:10:00';
            } elseif (is_numeric(trim((string) $quiz->tiempo_vigencia))) {
                $quiz->tiempo_vigencia = self::normalizeTimeDuration($quiz->tiempo_vigencia, '00:10:00');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'prevent_backtrack' => 'boolean',
            'shuffle_questions' => 'boolean',
            'shuffle_answers' => 'boolean',
        ];
    }

    public function resolvedFeedbackScope(): string
    {
        $scope = (string) ($this->feedback_scope ?? self::FEEDBACK_SCOPE_INCORRECT_ONLY);

        return in_array($scope, [
            self::FEEDBACK_SCOPE_INCORRECT_ONLY,
            self::FEEDBACK_SCOPE_ALL,
            self::FEEDBACK_SCOPE_CORRECT_ONLY,
            self::FEEDBACK_SCOPE_NONE,
        ], true) ? $scope : self::FEEDBACK_SCOPE_INCORRECT_ONLY;
    }

    public function getIsScheduledAttribute(): bool
    {
        return false;
    }

    public function getAvailableAtAttribute(): ?string
    {
        return null;
    }

    public function getExpiresAtAttribute(): ?string
    {
        return null;
    }

    public function getPassingScoreAttribute(): float
    {
        if (array_key_exists('passing_score', $this->attributes) && $this->attributes['passing_score'] !== null) {
            return (float) $this->attributes['passing_score'];
        }

        return str_contains(strtoupper((string) ($this->attributes['tipo'] ?? '')), 'ENARM') ? 60.0 : 50.0;
    }

    /**
     * Resolve [minScore, maxScore] on the quiz's official scale.
     * Preserves legacy 1000/60 thresholds when passing_score is NULL in DB.
     *
     * @return array{0: float, 1: float}
     */
    public function resolveScaleThresholds(): array
    {
        $quizType = strtoupper((string) ($this->attributes['tipo'] ?? $this->type ?? 'EXANI'));
        $rawPassing = array_key_exists('passing_score', $this->attributes) ? $this->attributes['passing_score'] : null;

        if (str_contains($quizType, 'ENARM')) {
            $maxScore = isset($this->score) && (float) $this->score > 0 ? (float) $this->score : 100.0;
            $minScore = $rawPassing !== null ? round(((float) $rawPassing / 100.0) * $maxScore, 2) : (float) ($this->min_score ?? 60.0);

            return [$minScore, $maxScore];
        }

        $maxScore = (isset($this->score) && (float) $this->score >= 700) ? (float) $this->score : 1300.0;
        if ($rawPassing !== null) {
            $minScore = round(700.0 + (((float) $rawPassing / 100.0) * 600.0), 2);
        } else {
            $minScore = (isset($this->min_score) && (float) $this->min_score >= 700) ? (float) $this->min_score : 1000.0;
        }

        return [$minScore, $maxScore];
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'curso_id');
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class, 'leccion_id');
    }

    public function questions()
    {
        return $this->hasMany(Question::class, 'prueba_id');
    }
}
