<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Motor determinista de aleatorización de preguntas (respetando casos clínicos por slug)
 * y opciones de respuesta por alumno e intento ($userId + $quizId + $examId).
 */
class ExamRandomizerService
{
    public function shouldShuffleQuestions(mixed $quiz): bool
    {
        if ($quiz instanceof Model) {
            $attrs = $quiz->getAttributes();
            if (array_key_exists('shuffle_questions', $attrs) && $attrs['shuffle_questions'] !== null) {
                return (bool) $attrs['shuffle_questions'];
            }
        } elseif (is_object($quiz) && isset($quiz->shuffle_questions)) {
            return (bool) $quiz->shuffle_questions;
        }

        return true;
    }

    public function shouldShuffleAnswers(mixed $quiz): bool
    {
        if ($quiz instanceof Model) {
            $attrs = $quiz->getAttributes();
            if (array_key_exists('shuffle_answers', $attrs) && $attrs['shuffle_answers'] !== null) {
                return (bool) $attrs['shuffle_answers'];
            }
        } elseif (is_object($quiz) && isset($quiz->shuffle_answers)) {
            return (bool) $quiz->shuffle_answers;
        }

        return true;
    }

    /**
     * Agrupa reactivos por `slug` (casos clínicos permanecen juntos y ordenados internamente)
     * y baraja los bloques de forma determinista por alumno + examen + intento.
     *
     * @param  Collection<int, mixed>  $questions
     * @return Collection<int, Collection<int, mixed>>
     */
    public function orderQuestionGroups(
        Collection $questions,
        int $userId,
        int $quizId,
        int $examId,
        bool $shuffleQuestions = true
    ): Collection {
        $groups = $questions->groupBy(function ($q) {
            $slug = trim((string) ($q->slug ?? ''));

            return $slug !== '' ? $slug : '__single_'.$q->id;
        });

        if (! $shuffleQuestions || $groups->count() <= 1) {
            return $groups->values()->map(fn (Collection $grp) => $grp->values())->values();
        }

        $sortedKeys = $groups->keys()
            ->sortBy(fn (string $groupKey) => hash('sha256', "{$userId}|{$quizId}|{$examId}|qgroup|{$groupKey}"))
            ->values();

        return $sortedKeys
            ->map(fn (string $groupKey) => $groups->get($groupKey, collect())->values())
            ->values();
    }

    /**
     * Ordena las opciones de respuesta de un reactivo con salvaguardas pedagógicas:
     * 1. Si alguna opción referencia incisos cruzados ("Ambas A y B", "A y B son correctas"), preserva orden original.
     * 2. Si dice "Todas las anteriores" / "Ninguna de las anteriores", baraja las demás y fija esa opción al final.
     * 3. Limpia prefijos literales "a) " / "B) " al inicio para no mostrar "c) ..." en la primera posición.
     *
     * @param  Collection<int, mixed>  $answers
     * @return Collection<int, mixed>
     */
    public function orderAnswersForQuestion(
        Collection $answers,
        int $userId,
        int $quizId,
        int $examId,
        int $questionId,
        bool $shuffleAnswers = true,
        bool $cleanHardcodedLetterPrefix = true
    ): Collection {
        $baseline = $answers->values();

        if (! $shuffleAnswers || $baseline->count() <= 1) {
            return $baseline;
        }

        foreach ($baseline as $ans) {
            $plain = $this->extractPlainAnswerText($ans);
            if ($this->referencesCrossLetterOptions($plain)) {
                return $baseline;
            }
        }

        $regular = collect();
        $pinnedBottom = collect();

        foreach ($baseline as $ans) {
            $item = $cleanHardcodedLetterPrefix ? $this->cloneWithStrippedLetterPrefix($ans) : $ans;
            $plain = $this->extractPlainAnswerText($item);

            if ($this->isAllOrNoneOption($plain)) {
                $pinnedBottom->push($item);
            } else {
                $regular->push($item);
            }
        }

        $shuffledRegular = $regular
            ->sortBy(fn ($ans) => hash('sha256', "{$userId}|{$quizId}|{$examId}|q{$questionId}|ans|{$ans->id}"))
            ->values();

        return $shuffledRegular->concat($pinnedBottom)->values();
    }

    public static function stripLeadingOptionLetter(string $raw): string
    {
        return preg_replace('/^(\s*(?:<p[^>]*>\s*)?)[A-Ea-e]\)[\s\t]+/u', '$1', $raw) ?? $raw;
    }

    protected function cloneWithStrippedLetterPrefix(mixed $ans): mixed
    {
        if ($ans instanceof Model) {
            $copy = clone $ans;
            $attrs = $copy->getAttributes();
            if (array_key_exists('respuesta', $attrs) && is_string($attrs['respuesta'])) {
                $copy->setRawAttributes(array_merge($attrs, [
                    'respuesta' => self::stripLeadingOptionLetter($attrs['respuesta']),
                ]), true);
            }

            return $copy;
        }

        if (is_object($ans) && isset($ans->respuesta) && is_string($ans->respuesta)) {
            $copy = clone $ans;
            $copy->respuesta = self::stripLeadingOptionLetter($copy->respuesta);

            return $copy;
        }

        return $ans;
    }

    protected function extractPlainAnswerText(mixed $ans): string
    {
        $raw = '';
        if ($ans instanceof Model) {
            $attrs = $ans->getAttributes();
            $raw = (string) ($attrs['respuesta'] ?? $ans->respuesta ?? '');
        } elseif (is_object($ans)) {
            $raw = (string) ($ans->respuesta ?? $ans->text ?? '');
        }

        return mb_strtolower(trim(strip_tags(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    protected function referencesCrossLetterOptions(string $plainLower): bool
    {
        if ($plainLower === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(ambas\s+[a-e]\s+y\s+[a-e]|[a-e]\s+y\s+[a-e]\s+son(\s+correctas|\s+ciertas|\s+verdaderas)?|incisos?\s+[a-e]\s+y\s+[a-e]|opciones?\s+[a-e]\s+y\s+[a-e])\b/iu',
            $plainLower
        );
    }

    protected function isAllOrNoneOption(string $plainLower): bool
    {
        if ($plainLower === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(todas\s+las\s+anteriores|ninguna\s+de\s+las\s+anteriores|todas\s+son\s+correctas|ninguna\s+es\s+correcta)\b/iu',
            $plainLower
        );
    }
}
