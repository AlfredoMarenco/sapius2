<?php

namespace Tests\Unit;

use App\Support\LessonTitleFormatter;
use PHPUnit\Framework\TestCase;

class LessonTitleFormatterTest extends TestCase
{
    public function test_formats_lowercase_and_uppercase_titles_to_sentence_case(): void
    {
        $this->assertSame('Atención nutricia', LessonTitleFormatter::format('atención nutricia'));
        $this->assertSame('Diagnostico situacional y vigilancia', LessonTitleFormatter::format('DIAGNOSTICO SITUACIONAL Y VIGILANCIA'));
        $this->assertSame('Adulto mayor', LessonTitleFormatter::format('ADULTO MAYOR'));
        $this->assertSame('Ética profesional', LessonTitleFormatter::format('ética profesional'));
        $this->assertSame('1. Manejo de servicios de alimentos', LessonTitleFormatter::format('1.   manejo de servicios de alimentos'));
    }

    public function test_preserves_official_acronyms_and_norm_codes(): void
    {
        $this->assertSame('NOM - 051', LessonTitleFormatter::format('nom - 051'));
        $this->assertSame('NMX - F - 605', LessonTitleFormatter::format('nmx - f - 605'));
        $this->assertSame('Orientación alimentaria, NOM 043 y NOM 038', LessonTitleFormatter::format('Orientación alimentaria, NOM 043 y NOM 038'));
        $this->assertSame('Onológico, VIH y quirúrgico', LessonTitleFormatter::format('onológico, vih y quirúrgico'));
        $this->assertSame('Proceso de atención nutricia y diagnóstico PES (NCPT)', LessonTitleFormatter::format('proceso de atención nutricia y diagnóstico PES (NCPT)'));
    }
}
