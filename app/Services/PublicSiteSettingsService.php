<?php

namespace App\Services;

use App\Models\PublicSiteSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

class PublicSiteSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public static function getDefaults(): array
    {
        return [
            'contact' => [
                'whatsapp_phone' => '529992988744',
                'display_phone' => '+ 52 999 298 8744',
                'phone_caption' => 'Atención directa para dudas sobre cursos.',
                'email_sales' => 'contacto@sapius.com.mx',
                'email_support' => 'alumnos@sapius.com.mx',
                'schedule_weekdays_label' => 'Lunes a Viernes:',
                'schedule_weekdays_hours' => '8:00 a.m. - 6:00 p.m.',
                'schedule_weekends_label' => 'Sábado y Domingo:',
                'schedule_weekends_hours' => '8:00 a.m. - 2:00 p.m.',
                'facebook_url' => 'https://www.facebook.com/Sapius-latinoam%C3%A9rica-104931991400060',
                'instagram_url' => 'https://www.instagram.com/sapius_latinoamerica/',
                'twitter_url' => 'https://x.com/SapiusMx',
                'linkedin_url' => 'https://www.linkedin.com',
                'medicina_presale_title' => 'Cursos 2027',
                'medicina_presale_cta' => 'Comprar en preventa',
                'medicina_presale_whatsapp_text' => 'Hola equipo Sapius, me interesa inscribirme en preventa a los Cursos 2027 de EGEL Medicina. ¿Me comparten información?',
            ],
            'kpis' => [
                'home_experience' => [
                    ['value' => '+13', 'line1' => 'años de', 'line2' => 'experiencia'],
                    ['value' => '99.1 %', 'line1' => 'aprobación', 'line2' => 'y éxito'],
                    ['value' => '+5', 'line1' => 'Premios', 'line2' => 'Nacionales EGEL'],
                    ['value' => '+2,000', 'line1' => 'alumnos', 'line2' => 'inscritos'],
                    ['value' => '7', 'line1' => 'Profesores', 'line2' => 'certificados'],
                ],
                'pride_stats' => [
                    ['kpi' => '+5', 'label' => 'Premios Nacionales EGEL'],
                    ['kpi' => '99.1 %', 'label' => 'aprobación y éxito'],
                    ['kpi' => '+2000', 'label' => 'alumnos inscritos'],
                ],
            ],
            'legal' => [
                'privacidad' => [
                    'badge' => 'Protección de Datos',
                    'title' => 'Aviso de Privacidad',
                    'subtitle' => 'Cómo protegemos, tratamos y resguardamos tus datos personales conforme a la legislación vigente en México.',
                    'sections' => [
                        [
                            'heading' => '1. Responsable del tratamiento de tus datos',
                            'body' => 'Sapius es responsable del uso y protección de los datos personales recabados a través de nuestra plataforma educativa, formularios de inscripción y canales oficiales de orientación académica.',
                        ],
                        [
                            'heading' => '2. Finalidades académicas y administrativas',
                            'body' => 'Tus datos se utilizan exclusivamente para gestionar tu acceso al campus virtual, dar seguimiento académico personalizado, emitir comprobantes de inscripción o facturación y enviarte notificaciones relevantes sobre tus cursos, simuladores o asesorías en vivo.',
                        ],
                        [
                            'heading' => '3. Derechos ARCO y contacto',
                            'body' => 'En todo momento puedes ejercer tus derechos de Acceso, Rectificación, Cancelación u Oposición escribiendo directamente a contacto@sapius.com.mx indicando tu nombre completo y correo registrado.',
                        ],
                    ],
                ],
                'terms' => [
                    'badge' => 'Marco Institucional',
                    'title' => 'Términos y Condiciones de Uso',
                    'subtitle' => 'Condiciones generales de acceso, uso responsable de cuenta y prestación de servicios académicos en Sapius.',
                    'sections' => [
                        [
                            'heading' => '1. Propiedad intelectual del contenido Sapius',
                            'body' => 'Todos los reactivos, simuladores, videoclases, presentaciones y guías digitales o impresas son propiedad intelectual exclusiva de Sapius. Queda estrictamente prohibida su reproducción, captura, distribución o comercialización total o parcial.',
                        ],
                        [
                            'heading' => '2. Uso personal e intransferible de la cuenta',
                            'body' => 'Las credenciales de acceso a la plataforma son personales e intransferibles. Los sistemas de seguridad de Sapius detectan accesos simultáneos o uso no autorizado para proteger la integridad de nuestra comunidad estudiantil.',
                        ],
                        [
                            'heading' => '3. Modalidades, vigencias y garantía condicionada',
                            'body' => 'Cada paquete especifica claramente su vigencia, número de intentos en simuladores y alcance. En el Curso Completo Premium, la garantía condicionada aplica conforme al cumplimiento puntual de las actividades académicas establecidas al inicio de la cohorte.',
                        ],
                    ],
                ],
                'cookies' => [
                    'badge' => 'Experiencia Digital',
                    'title' => 'Política de Cookies',
                    'subtitle' => 'Información transparente sobre el uso de cookies técnicas y de sesión en la plataforma Sapius.',
                    'sections' => [
                        [
                            'heading' => '1. ¿Qué son las cookies y para qué las utilizamos?',
                            'body' => 'Utilizamos cookies esenciales para mantener activa tu sesión segura dentro del aula virtual, recordar tu avance en videoclases y resguardar el cronómetro e intentos de tus simuladores.',
                        ],
                        [
                            'heading' => '2. Seguridad y rendimiento',
                            'body' => 'Nuestras cookies técnicas previenen pérdida de respuestas ante microcortes de conexión y garantizan que los recursos multimedia se carguen de forma óptima en tu navegador.',
                        ],
                    ],
                ],
                'no-access' => [
                    'badge' => 'Seguridad de Plataforma',
                    'title' => 'Acceso Restringido',
                    'subtitle' => 'Esta evaluación o recurso requiere conexión desde un equipo o navegador autorizado conforme a las políticas de seguridad de Sapius.',
                    'sections' => [
                        [
                            'heading' => '1. Protección del entorno de evaluación',
                            'body' => 'Para brindarte una experiencia fiel a las condiciones oficiales de aplicación y proteger el banco de reactivos, ciertos instrumentos requieren ingresar desde un navegador actualizado y sin herramientas de captura activas.',
                        ],
                        [
                            'heading' => '2. ¿Necesitas soporte técnico?',
                            'body' => 'Si consideras que recibiste este aviso por error, escríbenos a alumnos@sapius.com.mx o contáctanos por WhatsApp para asistirte de inmediato.',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAll(): array
    {
        $defaults = self::getDefaults();

        try {
            if (Schema::hasTable('public_site_settings')) {
                $rows = PublicSiteSetting::all();
                foreach ($rows as $row) {
                    if (is_array($row->payload) && isset($defaults[$row->group_key])) {
                        $defaults[$row->group_key] = array_replace_recursive($defaults[$row->group_key], $row->payload);
                    }
                }
            }
        } catch (QueryException) {
            // Fallback gracefully to defaults
        }

        return $defaults;
    }

    /**
     * @return array<string, mixed>
     */
    public function getGroup(string $groupKey): array
    {
        $all = $this->getAll();

        return $all[$groupKey] ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function saveGroup(string $groupKey, array $payload, ?int $userId = null): void
    {
        if (! Schema::hasTable('public_site_settings')) {
            return;
        }

        PublicSiteSetting::updateOrCreate(
            ['group_key' => $groupKey],
            [
                'payload' => $payload,
                'updated_by' => $userId,
            ],
        );
    }
}
