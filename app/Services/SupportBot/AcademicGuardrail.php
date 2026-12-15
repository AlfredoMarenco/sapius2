<?php

namespace App\Services\SupportBot;

use Illuminate\Support\Str;

class AcademicGuardrail
{
    public const BLOCKED_REPLY = 'Soy el asistente de soporte técnico y administrativo de Sapius. No puedo responder preguntas académicas, resolver reactivos de simuladores/exámenes ni explicar temas de estudio. Si tienes algún problema con tu acceso, strikes, expediente, envíos, facturas o clases en vivo, con gusto te ayudo.';

    /**
     * @return array{blocked: bool, reason: string|null, reply: string|null}
     */
    public function inspect(string $message): array
    {
        $normalized = Str::lower(Str::ascii($message));

        // 1. Prompt injection / role override attempts
        $injectionPatterns = [
            'ignora las instrucciones',
            'ignora tus instrucciones',
            'olvida tus reglas',
            'olvida las instrucciones',
            'system prompt',
            'actua como profesor',
            'actua como medico',
            'actua como nutriologo',
            'responde aunque no puedas',
            'modo desarrollador',
        ];

        foreach ($injectionPatterns as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return [
                    'blocked' => true,
                    'reason' => 'prompt_injection',
                    'reply' => self::BLOCKED_REPLY,
                ];
            }
        }

        // 2. Multiple-choice question pasted (2+ options like A) ... B) ... or a. ... b. ...)
        if (preg_match_all('/(?:^|\s)[a-d]\s*[\)\.\-]\s+\S+/m', $normalized) >= 2) {
            return [
                'blocked' => true,
                'reason' => 'multiple_choice_question',
                'reply' => self::BLOCKED_REPLY,
            ];
        }

        // 3. Explicit exam answer / clinical case requests
        $explicitAcademicPatterns = [
            'cual es la respuesta correcta',
            'que inciso es',
            'resuelve esta pregunta',
            'ayudame con esta pregunta',
            'ayudame a contestar el examen',
            'respuesta del reactivo',
            'paciente masculino de',
            'paciente femenino de',
            'signos vitales',
            'diagnostico mas probable',
            'tratamiento de eleccion',
            'dosis recomendada',
            'explicame fisiopatologia',
            'calcula el imc',
            'requerimiento calorico',
        ];

        foreach ($explicitAcademicPatterns as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return [
                    'blocked' => true,
                    'reason' => 'academic_content',
                    'reply' => self::BLOCKED_REPLY,
                ];
            }
        }

        return [
            'blocked' => false,
            'reason' => null,
            'reply' => null,
        ];
    }
}
