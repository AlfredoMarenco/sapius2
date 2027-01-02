<?php

namespace App\Concerns;

use App\Support\LessonTitleFormatter;

/**
 * Formatea automáticamente `titulo` (y su alias `title` vía MapsLegacyAttributes)
 * tanto al leer/serializar como al persistir en la tabla `lecciones`.
 */
trait FormatsLessonTitle
{
    public function getTituloAttribute(?string $value): ?string
    {
        return $value === null ? null : LessonTitleFormatter::format($value);
    }

    public function setTituloAttribute(?string $value): void
    {
        $this->attributes['titulo'] = $value === null ? null : LessonTitleFormatter::format($value);
    }
}
