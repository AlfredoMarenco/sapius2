<?php

namespace App\Services;

use App\Mail\AccountBlockedEmail;
use App\Mail\AccountUnlockedEmail;
use App\Mail\AutoAceptacionEmail;
use App\Mail\ExamenFinalizadoEmail;
use App\Mail\OverdueLessonsReminderEmail;
use App\Mail\OxxoEmail;
use App\Mail\RecordatorioDatosEmail;
use App\Mail\RegistroEmail;
use App\Mail\TarjetaEmail;
use App\Models\Category;
use App\Models\Communications\CommunicationCategory;
use App\Models\Communications\CommunicationTemplate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\PublicSiteSetting;
use App\Models\ScheduledCourse;
use App\Models\User;
use App\Services\Communications\CommunicationsStorageService;
use App\Services\Communications\EmailHtmlRendererService;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

class EmailTemplateService
{
    public const GROUP_KEY = 'email_templates';

    /** @var array<string, array<string, string>> */
    protected static array $draftOverrides = [];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'auto_aceptacion_guia' => [
                'key' => 'auto_aceptacion_guia',
                'category' => 'Accesos e Inscripciones',
                'name' => 'Confirmación de Acceso — Guía Digital',
                'description' => 'Se envía al alumno cuando se valida su inscripción a una Guía Digital.',
                'placeholders' => ['{curso}', '{alumno}', '{usuario}', '{whatsapp_soporte}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'banner_quote' => ['label' => 'Frase destacada superior', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje de confirmación', 'type' => 'textarea'],
                    'body_text' => ['label' => 'Instrucciones de acceso (consulta en línea)', 'type' => 'textarea'],
                    'rules_text' => ['label' => 'Normas importantes (una por línea)', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                    'closing_text' => ['label' => 'Despedida', 'type' => 'textarea'],
                ],
                'defaults' => [
                    'subject' => 'Confirmación de Acceso: {curso}',
                    'banner_quote' => 'Nosotros sabemos el enorme esfuerzo y compromiso dedicado a tu preparación.',
                    'intro_text' => 'Confirmamos la recepción de tu pago o validación de inscripción, por el cual ya cuentas con acceso a tu material.',
                    'body_text' => "*Esta guía digital se encuentra disponible para su consulta inmediata en línea dentro del visor protegido de tu panel de alumno.*\nTe recomendamos leer cuidadosamente las instrucciones para ingresar a la plataforma y consultar tu guía en línea. En caso de que presentes alguna duda, comunícate a **Sapius Soporte vía WhatsApp al 999 364 8594**.",
                    'rules_text' => "Puedes acceder desde tu computadora o dispositivos compatibles usando únicamente tu sesión personal y las aplicaciones oficiales cuando correspondan.\nSolo se permite un acceso por usuario y dispositivo. Compartir contraseña o permitir acceso a terceros ocasionará la suspensión definitiva.\nDurante la presentación del simulador no se debe tener abierta ninguna otra página ni aplicación, incluyendo servicios de mensajería como WhatsApp.\nEstá prohibido realizar capturas de pantalla, grabaciones, fotografías, impresiones o copias del material. El incumplimiento implica la cancelación inmediata del acceso.",
                    'cta_label' => 'Acceder a SAPIUS',
                    'closing_text' => "🌟 ¡Te deseamos mucho éxito!\nRecuerda que en Sapius… “Tu formación, nuestra pasión”",
                ],
            ],
            'auto_aceptacion_curso' => [
                'key' => 'auto_aceptacion_curso',
                'category' => 'Accesos e Inscripciones',
                'name' => 'Confirmación de Acceso — Curso',
                'description' => 'Se envía al alumno cuando se valida su inscripción a un curso completo.',
                'placeholders' => ['{curso}', '{alumno}', '{usuario}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'banner_quote' => ['label' => 'Frase destacada superior', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje de confirmación', 'type' => 'textarea'],
                    'body_text' => ['label' => 'Instrucciones de acceso al curso', 'type' => 'textarea'],
                    'rules_text' => ['label' => 'Normas importantes (una por línea)', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                    'closing_text' => ['label' => 'Despedida', 'type' => 'textarea'],
                ],
                'defaults' => [
                    'subject' => 'Confirmación de Acceso: {curso}',
                    'banner_quote' => 'Nosotros sabemos el enorme esfuerzo y compromiso dedicado a tu preparación.',
                    'intro_text' => 'Confirmamos la recepción de tu pago o validación de inscripción, por el cual ya cuentas con acceso al curso.',
                    'body_text' => "*Ya puedes acceder a todas las lecciones, videos y material complementario de tu curso.*\nTe compartimos las instrucciones para ingresar a la plataforma y comenzar tus clases. En caso de que presentes alguna duda, comunícate a **Sapius Soporte vía WhatsApp al 999 364 8594**.",
                    'rules_text' => "Puedes acceder desde tu computadora o dispositivos compatibles usando únicamente tu sesión personal y las aplicaciones oficiales cuando correspondan.\nSolo se permite un acceso por usuario y dispositivo. Compartir contraseña o permitir acceso a terceros ocasionará la suspensión definitiva.\nDurante la presentación del simulador no se debe tener abierta ninguna otra página ni aplicación, incluyendo servicios de mensajería como WhatsApp.\nEstá prohibido realizar capturas de pantalla, grabaciones, fotografías, impresiones o copias del material. El incumplimiento implica la cancelación inmediata del acceso.",
                    'cta_label' => 'Acceder a SAPIUS',
                    'closing_text' => "🌟 ¡Te deseamos mucho éxito!\nRecuerda que en Sapius… “Tu formación, nuestra pasión”",
                ],
            ],
            'auto_aceptacion_simulador' => [
                'key' => 'auto_aceptacion_simulador',
                'category' => 'Accesos e Inscripciones',
                'name' => 'Confirmación de Acceso — Simuladores',
                'description' => 'Se envía al alumno cuando se valida su inscripción a simuladores.',
                'placeholders' => ['{curso}', '{alumno}', '{usuario}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'banner_quote' => ['label' => 'Frase destacada superior', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje de confirmación', 'type' => 'textarea'],
                    'body_text' => ['label' => 'Instrucciones de acceso a simuladores', 'type' => 'textarea'],
                    'rules_text' => ['label' => 'Normas importantes (una por línea)', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                    'closing_text' => ['label' => 'Despedida', 'type' => 'textarea'],
                ],
                'defaults' => [
                    'subject' => 'Confirmación de Acceso: {curso}',
                    'banner_quote' => 'Nosotros sabemos el enorme esfuerzo y compromiso dedicado a tu preparación.',
                    'intro_text' => 'Confirmamos la recepción de tu pago o validación de inscripción, por el cual ya cuentas con acceso a tus simuladores.',
                    'body_text' => "*Estos simuladores se encuentran divididos en áreas y cada examen incluye intentos con su respectiva retroalimentación.*\nTe compartimos las instrucciones para ingresar a la plataforma y al apartado de simuladores. En caso de que presentes alguna duda, comunícate a **Sapius Soporte vía WhatsApp al 999 364 8594**.",
                    'rules_text' => "Puedes acceder desde tu computadora o dispositivos compatibles usando únicamente tu sesión personal y las aplicaciones oficiales cuando correspondan.\nSolo se permite un acceso por usuario y dispositivo. Compartir contraseña o permitir acceso a terceros ocasionará la suspensión definitiva.\nDurante la presentación del simulador no se debe tener abierta ninguna otra página ni aplicación, incluyendo servicios de mensajería como WhatsApp.\nEstá prohibido realizar capturas de pantalla, grabaciones, fotografías, impresiones o copias del material. El incumplimiento implica la cancelación inmediata del acceso.",
                    'cta_label' => 'Acceder a SAPIUS',
                    'closing_text' => "🌟 ¡Te deseamos mucho éxito!\nRecuerda que en Sapius… “Tu formación, nuestra pasión”",
                ],
            ],
            'registro' => [
                'key' => 'registro',
                'category' => 'Cuenta y Seguridad',
                'name' => 'Bienvenida al Crear Cuenta',
                'description' => 'Se envía cuando un alumno se registra por primera vez en la plataforma.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'heading' => ['label' => 'Título principal', 'type' => 'text'],
                    'body_text' => ['label' => 'Mensaje de bienvenida', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => 'Bienvenido a SAPIUS',
                    'heading' => '¡Bienvenido a la familia SAPIUS!',
                    'body_text' => "Nos alegra mucho que te unas a nuestra plataforma. Aquí encontrarás las herramientas necesarias para tu preparación académica y profesional.\n\n**Importante — Marca nuestro correo como remitente seguro:** Todos nuestros avisos oficiales se envían desde **atencion@sapius.com.mx**, que es una cuenta verificada y segura de Sapius. Para asegurarte de recibir sin contratiempos tus confirmaciones de acceso, fechas de examen y notificaciones académicas, te recomendamos agregar este correo a tus contactos y marcarlo como **correo seguro (no es spam)** desde este primer mensaje.",
                    'cta_label' => 'Acceder a mi cuenta',
                ],
            ],
            'pago_tarjeta' => [
                'key' => 'pago_tarjeta',
                'category' => 'Pagos',
                'name' => 'Compra con Tarjeta (En Proceso / Confirmación)',
                'description' => 'Se envía al completar un pago con tarjeta bancaria.',
                'placeholders' => ['{alumno}', '{curso}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje principal', 'type' => 'textarea'],
                    'note_text' => ['label' => 'Nota informativa inferior', 'type' => 'textarea'],
                ],
                'defaults' => [
                    'subject' => 'Confirmación de Compra',
                    'intro_text' => "Has adquirido exitosamente el curso.\n¡Gracias por tu compra!",
                    'note_text' => 'Debes esperar la aprobación de tu pago para poder acceder al contenido del curso.',
                ],
            ],
            'pago_oxxo' => [
                'key' => 'pago_oxxo',
                'category' => 'Pagos',
                'name' => 'Ficha e Instrucciones de Pago OXXO',
                'description' => 'Se envía cuando el alumno genera una referencia OXXOPay.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'heading' => ['label' => 'Título principal', 'type' => 'text'],
                    'intro_text' => ['label' => 'Introducción', 'type' => 'textarea'],
                    'closing_text' => ['label' => 'Mensaje final', 'type' => 'textarea'],
                ],
                'defaults' => [
                    'subject' => 'Ficha de Pago OXXO',
                    'heading' => 'Bienvenido(a) al curso',
                    'intro_text' => 'Para finalizar tu proceso, debes realizar el pago en cualquier tienda OXXO. No es necesario imprimir esta ficha.',
                    'closing_text' => 'Al completar estos pasos, nuestro sistema registrará tu pago automáticamente y recibirás un correo confirmando tu acceso.',
                ],
            ],
            'examen_finalizado' => [
                'key' => 'examen_finalizado',
                'category' => 'Académico',
                'name' => 'Resultados de Examen Finalizado',
                'description' => 'Se envía al alumno con su resumen de aciertos y puntaje tras finalizar una evaluación.',
                'placeholders' => [],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'heading' => ['label' => 'Título principal', 'type' => 'text'],
                    'intro_text' => ['label' => 'Texto introductorio', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => 'Resultados de Examen',
                    'heading' => 'Resultados de Examen',
                    'intro_text' => 'Has finalizado la prueba con el siguiente puntaje:',
                    'cta_label' => 'Ver detalles en mi panel',
                ],
            ],
            'lecciones_atrasadas' => [
                'key' => 'lecciones_atrasadas',
                'category' => 'Académico',
                'name' => 'Recordatorio de Lecciones Atrasadas',
                'description' => 'Recordatorio automático cuando un alumno tiene temas pendientes por completar.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje introductorio', 'type' => 'textarea'],
                    'closing_text' => ['label' => 'Mensaje de cierre', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => 'Recordatorio de avance en tu curso — Sapius',
                    'intro_text' => 'Hemos notado que te has atrasado en el contenido de tu curso. Mantener un ritmo constante es clave para completar tu formación con éxito.',
                    'closing_text' => 'Te animamos a retomar tus clases lo antes posible para no perder el hilo del aprendizaje.',
                    'cta_label' => 'Ir a mis cursos',
                ],
            ],
            'recordatorio_datos' => [
                'key' => 'recordatorio_datos',
                'category' => 'Cuenta y Seguridad',
                'name' => 'Recordatorio de Documentos Pendientes',
                'description' => 'Se envía para recordar al alumno subir su identificación o pase de ingreso.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'intro_text' => ['label' => 'Mensaje introductorio', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => 'Recordatorio de Documentación Pendiente',
                    'intro_text' => 'Te recordamos que para completar y validar tu perfil necesitamos que subas los documentos solicitados.',
                    'cta_label' => 'Subir documentos ahora',
                ],
            ],
            'cuenta_bloqueada' => [
                'key' => 'cuenta_bloqueada',
                'category' => 'Cuenta y Seguridad',
                'name' => 'Aviso de Cuenta Bloqueada',
                'description' => 'Se envía automáticamente si la cuenta alcanza 100 puntos de alerta antiplagio.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'heading' => ['label' => 'Título principal', 'type' => 'text'],
                    'body_text' => ['label' => 'Explicación e instrucciones', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => 'Aviso de Seguridad: Cuenta Bloqueada',
                    'heading' => 'Aviso de Seguridad: Cuenta Bloqueada',
                    'body_text' => 'Para solicitar la revisión y desbloqueo de tu acceso, comunícate con nuestro equipo de soporte vía WhatsApp enviando una fotografía sosteniendo tu identificación oficial.',
                    'cta_label' => 'Contactar a Soporte por WhatsApp',
                ],
            ],
            'cuenta_reactivada' => [
                'key' => 'cuenta_reactivada',
                'category' => 'Cuenta y Seguridad',
                'name' => 'Cuenta Reactivada / Desbloqueada',
                'description' => 'Se envía cuando un administrador desbloquea la cuenta de un alumno.',
                'placeholders' => ['{alumno}'],
                'fields' => [
                    'subject' => ['label' => 'Asunto del correo', 'type' => 'text'],
                    'heading' => ['label' => 'Título principal', 'type' => 'text'],
                    'body_text' => ['label' => 'Mensaje de reactivación', 'type' => 'textarea'],
                    'cta_label' => ['label' => 'Texto del botón', 'type' => 'text'],
                ],
                'defaults' => [
                    'subject' => '¡Tu cuenta ha sido reactivada!',
                    'heading' => '¡Tu cuenta ha sido reactivada!',
                    'body_text' => "Nos complace informarte que tu cuenta en Sapius ha sido desbloqueada exitosamente.\n\nSe han restablecido tus permisos y ahora puedes acceder nuevamente a todo el contenido y funcionalidades de la plataforma.",
                    'cta_label' => 'Acceder a mi cuenta',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCatalog(): array
    {
        $saved = $this->getSavedOverrides();
        $catalog = [];

        foreach (self::definitions() as $key => $def) {
            $overrides = is_array($saved[$key] ?? null) ? $saved[$key] : [];
            $values = array_merge($def['defaults'], array_intersect_key($overrides, $def['defaults']));

            $catalog[] = [
                'key' => $key,
                'category' => $def['category'],
                'name' => $def['name'],
                'description' => $def['description'],
                'placeholders' => $def['placeholders'],
                'fields' => $def['fields'],
                'defaults' => $def['defaults'],
                'values' => $values,
                'is_customized' => ! empty($overrides),
            ];
        }

        return $catalog;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getExportableTemplatesForCommunications(EmailHtmlRendererService $renderer): array
    {
        $exportable = [];
        $appUrl = rtrim((string) config('app.url', 'https://sapius.com.mx'), '/');

        $optionalSystemVarDefs = [
            ['key' => 'fecha_inicio', 'label' => 'Fecha de inicio de acceso', 'required' => false],
            ['key' => 'fecha_fin', 'label' => 'Fecha de cierre de acceso', 'required' => false],
            ['key' => 'monto_pago', 'label' => 'Monto del pago (MXN)', 'required' => false],
            ['key' => 'plan_pago', 'label' => 'Plan de pago', 'required' => false],
            ['key' => 'id_transaccion', 'label' => 'ID de transacción', 'required' => false],
            ['key' => 'referencia_oxxo', 'label' => 'Referencia OXXOPay', 'required' => false],
            ['key' => 'total_preguntas', 'label' => 'Total de preguntas', 'required' => false],
            ['key' => 'respuestas_correctas', 'label' => 'Respuestas correctas', 'required' => false],
            ['key' => 'puntaje_final', 'label' => 'Puntaje final', 'required' => false],
            ['key' => 'lecciones_pendientes', 'label' => 'Lecciones pendientes', 'required' => false],
            ['key' => 'fecha_limite', 'label' => 'Fecha límite', 'required' => false],
            ['key' => 'puntos_alerta', 'label' => 'Puntos de alerta antiplagio', 'required' => false],
            ['key' => 'motivo_bloqueo', 'label' => 'Último motivo registrado', 'required' => false],
        ];

        $appendParagraphs = static function (array &$parts, string $text): void {
            $paragraphs = preg_split('/\R{2,}/', trim($text)) ?: [];
            foreach ($paragraphs as $paragraph) {
                $paragraph = trim($paragraph);
                if ($paragraph !== '') {
                    $parts[] = '<p>'.(string) self::formatInlineHtml($paragraph).'</p>';
                }
            }
        };

        foreach ($this->getCatalog() as $item) {
            $key = (string) $item['key'];
            $values = is_array($item['values'] ?? null) ? $item['values'] : [];
            $parts = [];

            if (in_array($key, ['auto_aceptacion_guia', 'auto_aceptacion_curso', 'auto_aceptacion_simulador'], true)) {
                $parts[] = '<h2>{{curso}}</h2>';
                if (! empty($values['banner_quote'])) {
                    $parts[] = '<p style="text-align: center"><strong style="color: #E8553E;">'.e((string) $values['banner_quote']).'</strong></p>';
                }
                $parts[] = '<p>¡Buenos días, <strong>{{nombre}}</strong>!</p>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<p><strong>Usuario:</strong> {{usuario}}</p>';
                if (! empty($values['body_text'])) {
                    $appendParagraphs($parts, (string) $values['body_text']);
                }
                $parts[] = '<blockquote><strong>Nota de vigencia:</strong> El acceso se abre el <strong>{{fecha_inicio}}</strong> y se cierra el <strong>{{fecha_fin}}</strong> a las 11:59 pm.</blockquote>';
                if (! empty($values['rules_text'])) {
                    $rules = array_values(array_filter(array_map('trim', explode("\n", (string) $values['rules_text']))));
                    if ($rules !== []) {
                        $lis = implode('', array_map(static fn (string $r): string => '<li>'.e($r).'</li>', $rules));
                        $parts[] = '<h3>🔒 Normas importantes de la plataforma:</h3><ul>'.$lis.'</ul>';
                    }
                }
                $parts[] = '<p><strong>Contacto:</strong><br>Correo: <a href="mailto:atencion@sapius.com.mx">atencion@sapius.com.mx</a><br>WhatsApp Soporte: 999 364 8594</p>';
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/login').'">'.e((string) $values['cta_label']).'</a></p>';
                }
                if (! empty($values['closing_text'])) {
                    $appendParagraphs($parts, (string) $values['closing_text']);
                }
            } elseif ($key === 'registro') {
                if (! empty($values['heading'])) {
                    $parts[] = '<h2>'.e((string) $values['heading']).'</h2>';
                }
                $parts[] = '<p>Hola <strong>{{nombre}}</strong>,</p>';
                if (! empty($values['body_text'])) {
                    $appendParagraphs($parts, (string) $values['body_text']);
                }
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/login').'">'.e((string) $values['cta_label']).'</a></p>';
                }
            } elseif ($key === 'pago_tarjeta') {
                $parts[] = '<h2>¡Hola {{nombre}}!</h2>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<blockquote><strong>Curso:</strong> {{curso}}<br><strong>Monto:</strong> ${{monto_pago}} MXN<br><strong>Plan de Pago:</strong> {{plan_pago}}<br><strong>Id Transacción:</strong> {{id_transaccion}}</blockquote>';
                $parts[] = '<p>Si tienes alguna duda, responde a este correo y te ayudaremos.</p>';
                if (! empty($values['note_text'])) {
                    $parts[] = '<blockquote><strong>Nota:</strong> '.(string) self::formatInlineHtml((string) $values['note_text']).'</blockquote>';
                }
            } elseif ($key === 'pago_oxxo') {
                if (! empty($values['heading'])) {
                    $parts[] = '<h2>'.e((string) $values['heading']).'</h2>';
                }
                $parts[] = '<p>Hola <strong>{{nombre}}</strong>, <strong>¡gracias por iniciar tu inscripción!</strong></p>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<blockquote><h3>Ficha de Pago OXXOPay</h3><p><strong>Monto a pagar:</strong> ${{monto_pago}} MXN<br><em>OXXO cobrará una comisión adicional al momento de realizar el pago.</em></p><p><strong>Referencia:</strong> <strong style="color: #FF6B52;">{{referencia_oxxo}}</strong></p></blockquote>';
                $parts[] = '<h3>Instrucciones</h3><ol><li>Acude a la tienda OXXO más cercana (<a href="https://www.google.com.mx/maps/search/oxxo/">Encuéntrala aquí</a>).</li><li>Indica en caja que quieres realizar un pago de <strong>OXXOPay</strong>.</li><li>Dicta al cajero el número de referencia en esta ficha para que tecleé directamente en la pantalla de venta.</li><li>Realiza el pago correspondiente con dinero en efectivo.</li><li>Al confirmar tu pago, el cajero te entregará un comprobante impreso. <strong>Conserva este comprobante de pago.</strong></li></ol>';
                if (! empty($values['closing_text'])) {
                    $appendParagraphs($parts, (string) $values['closing_text']);
                }
            } elseif ($key === 'examen_finalizado') {
                if (! empty($values['heading'])) {
                    $parts[] = '<h2>'.e((string) $values['heading']).'</h2>';
                }
                $parts[] = '<p>Hola <strong>{{nombre}}</strong>,</p>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<table><thead><tr><th>Total preguntas</th><th>Respuestas correctas</th><th>Puntaje final</th></tr></thead><tbody><tr><td>{{total_preguntas}}</td><td>{{respuestas_correctas}}</td><td><strong>{{puntaje_final}}</strong></td></tr></tbody></table>';
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/alumno').'">'.e((string) $values['cta_label']).'</a></p>';
                }
            } elseif ($key === 'lecciones_atrasadas') {
                $parts[] = '<h2>Hola {{nombre}},</h2>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<h3>Lecciones pendientes de completar:</h3><blockquote><strong>Curso / Módulo:</strong> {{curso}}<br><strong>Lección pendiente:</strong> {{lecciones_pendientes}}<br><strong>Fecha límite:</strong> {{fecha_limite}}</blockquote>';
                if (! empty($values['closing_text'])) {
                    $appendParagraphs($parts, (string) $values['closing_text']);
                }
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/alumno').'">'.e((string) $values['cta_label']).'</a></p>';
                }
                $parts[] = '<p>Si tienes alguna duda o necesitas apoyo técnico, no dudes en contactarnos.</p>';
            } elseif ($key === 'recordatorio_datos') {
                $parts[] = '<h2>¡Hola {{nombre}}!</h2>';
                if (! empty($values['intro_text'])) {
                    $appendParagraphs($parts, (string) $values['intro_text']);
                }
                $parts[] = '<blockquote><h3>⚠️ Acción requerida</h3><p>Para validar tu perfil necesitamos que completes la siguiente información:</p><ul><li>Documento de identidad</li><li>Pase de ingreso / ficha de pago</li></ul></blockquote>';
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/alumno').'">'.e((string) $values['cta_label']).'</a></p>';
                }
                $parts[] = '<p>Una vez subidos, revisaremos y te notificaremos cuando tu perfil esté validado. Si ya subiste alguno de estos archivos y consideras que hay un error, responde a este correo.</p>';
            } elseif ($key === 'cuenta_bloqueada') {
                if (! empty($values['heading'])) {
                    $parts[] = '<h2>'.e((string) $values['heading']).'</h2>';
                }
                $parts[] = '<p>Hola <strong>{{nombre}}</strong>,</p>';
                $parts[] = '<p>El sistema de monitoreo antiplagio de <strong>Sapius</strong> ha bloqueado temporalmente tu cuenta tras alcanzar <strong>{{puntos_alerta}} / 100 puntos</strong> de advertencia.</p>';
                $parts[] = '<blockquote><strong>Último motivo registrado:</strong> {{motivo_bloqueo}}</blockquote>';
                if (! empty($values['body_text'])) {
                    $appendParagraphs($parts, (string) $values['body_text']);
                }
                if (! empty($values['cta_label'])) {
                    $waPhone = (string) config('elearning.unlock_whatsapp', '529993648594');
                    $parts[] = '<p style="text-align: center"><a href="'.e('https://wa.me/'.$waPhone).'">'.e((string) $values['cta_label']).'</a></p>';
                }
            } elseif ($key === 'cuenta_reactivada') {
                if (! empty($values['heading'])) {
                    $parts[] = '<h2>'.e((string) $values['heading']).'</h2>';
                }
                $parts[] = '<p>Hola <strong>{{nombre}}</strong>,</p>';
                if (! empty($values['body_text'])) {
                    $appendParagraphs($parts, (string) $values['body_text']);
                }
                if (! empty($values['cta_label'])) {
                    $parts[] = '<p style="text-align: center"><a href="'.e($appUrl.'/login').'">'.e((string) $values['cta_label']).'</a></p>';
                }
                $parts[] = '<p>Si tienes alguna duda, por favor contacta a soporte técnico respondiendo a este correo.</p>';
            }

            $rawSubject = str_replace('{whatsapp_soporte}', '999 364 8594', (string) ($values['subject'] ?? $item['name']));
            $rawBody = str_replace('{whatsapp_soporte}', '999 364 8594', implode("\n", $parts));

            $subject = $renderer->normalizePlaceholders($rawSubject);
            $bodyHtml = $renderer->normalizePlaceholders($rawBody);
            $variables = $renderer->syncVariableDefinitions($subject, $bodyHtml, $optionalSystemVarDefs);

            $exportable[] = [
                'system_key' => $key,
                'source_tag' => 'sistema:'.$key,
                'category' => (string) $item['category'],
                'name' => (string) $item['name'],
                'description' => (string) $item['description'],
                'is_customized' => (bool) ($item['is_customized'] ?? false),
                'subject' => $subject,
                'body_html' => $bodyHtml,
                'variables' => $variables,
            ];
        }

        return $exportable;
    }

    /**
     * Sincroniza las plantillas de Correos y Plantillas hacia Correos Predefinidos.
     *
     * @param  array<int, string>|null  $onlyKeys
     */
    public function syncToPredefinedCommunications(?array $onlyKeys = null, ?int $userId = null): int
    {
        try {
            app(CommunicationsStorageService::class)->ensureStorageReady();
            $renderer = app(EmailHtmlRendererService::class);
            $allExportable = $this->getExportableTemplatesForCommunications($renderer);

            $items = ($onlyKeys !== null && $onlyKeys !== [])
                ? array_values(array_filter(
                    $allExportable,
                    static fn (array $item): bool => in_array($item['system_key'], $onlyKeys, true)
                ))
                : $allExportable;

            $categoryColors = [
                'Accesos e Inscripciones' => '#101E33',
                'Cuenta y Seguridad' => '#FF6B52',
                'Pagos' => '#06C156',
                'Académico' => '#0A4DA6',
            ];

            $synced = 0;

            foreach ($items as $item) {
                $catName = (string) $item['category'];
                $catSlug = Str::slug($catName);
                $category = CommunicationCategory::firstOrCreate(
                    ['slug' => $catSlug],
                    [
                        'name' => $catName,
                        'color' => $categoryColors[$catName] ?? '#101E33',
                        'sort_order' => (int) (CommunicationCategory::max('sort_order') ?? 0) + 1,
                        'is_active' => true,
                    ]
                );

                $existing = CommunicationTemplate::where('source_filename', $item['source_tag'])->first();
                if ($existing) {
                    $existing->update([
                        'category_id' => $category->id,
                        'name' => $item['name'],
                        'subject' => $item['subject'],
                        'body_html' => $item['body_html'],
                        'variables_json' => $item['variables'],
                        'notes' => $item['description'],
                        'updated_by' => $userId,
                    ]);
                } else {
                    CommunicationTemplate::create([
                        'category_id' => $category->id,
                        'name' => $item['name'],
                        'subject' => $item['subject'],
                        'body_html' => $item['body_html'],
                        'variables_json' => $item['variables'],
                        'notes' => $item['description'],
                        'is_active' => true,
                        'source_filename' => $item['source_tag'],
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);
                }

                $synced++;
            }

            return $synced;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return array<string, string>
     */
    public function getTemplate(string $key): array
    {
        $defs = self::definitions();
        if (! isset($defs[$key])) {
            return [];
        }

        $defaults = $defs[$key]['defaults'];
        $saved = $this->getSavedOverrides();
        $stored = is_array($saved[$key] ?? null) ? $saved[$key] : [];
        $draft = is_array(self::$draftOverrides[$key] ?? null) ? self::$draftOverrides[$key] : [];

        return array_merge(
            $defaults,
            array_intersect_key($stored, $defaults),
            array_intersect_key($draft, $defaults),
        );
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function saveTemplate(string $key, array $fields, ?int $userId = null): void
    {
        $defs = self::definitions();
        if (! isset($defs[$key]) || ! Schema::hasTable('public_site_settings')) {
            return;
        }

        $allowed = array_keys($defs[$key]['defaults']);
        $clean = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $fields)) {
                $clean[$field] = trim((string) $fields[$field]);
            }
        }

        $all = $this->getSavedOverrides();
        $all[$key] = $clean;

        PublicSiteSetting::updateOrCreate(
            ['group_key' => self::GROUP_KEY],
            [
                'payload' => $all,
                'updated_by' => $userId,
            ],
        );
    }

    public function resetTemplate(string $key, ?int $userId = null): void
    {
        if (! Schema::hasTable('public_site_settings')) {
            return;
        }

        $all = $this->getSavedOverrides();
        unset($all[$key]);

        PublicSiteSetting::updateOrCreate(
            ['group_key' => self::GROUP_KEY],
            [
                'payload' => $all,
                'updated_by' => $userId,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function withDraftOverrides(string $key, array $fields, callable $callback): mixed
    {
        $previous = self::$draftOverrides[$key] ?? null;
        $clean = [];
        foreach ($fields as $k => $v) {
            $clean[(string) $k] = (string) ($v ?? '');
        }
        self::$draftOverrides[$key] = $clean;

        try {
            return $callback();
        } finally {
            if ($previous === null) {
                unset(self::$draftOverrides[$key]);
            } else {
                self::$draftOverrides[$key] = $previous;
            }
        }
    }

    /**
     * @param  array<string, string>  $vars
     */
    public static function replacePlaceholders(string $text, array $vars): string
    {
        return strtr($text, $vars);
    }

    /**
     * Escapes HTML safely and converts **bold**, *italic* and newlines into HTML.
     *
     * @param  array<string, string>  $vars
     */
    public static function formatInlineHtml(string $text, array $vars = []): HtmlString
    {
        $resolved = $vars !== [] ? self::replacePlaceholders($text, $vars) : $text;
        $escaped = e($resolved);
        $escaped = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*(.+?)\*/s', '<em>$1</em>', $escaped) ?? $escaped;
        $escaped = nl2br($escaped, false);

        return new HtmlString($escaped);
    }

    public static function normalizeProductHeading(string $title, string $defaultPrefix = 'Curso'): string
    {
        $trimmed = trim($title);
        if ($trimmed === '') {
            return $defaultPrefix.' SAPIUS';
        }

        if (preg_match('/^(curso|gu[ií]a|simulador|paquete)\b/iu', $trimmed)) {
            return $trimmed;
        }

        return $defaultPrefix.' '.$trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $draftOverrides
     * @return array{subject: string, html: string}
     */
    public function renderPreview(string $key, ?int $cohortId = null, ?array $draftOverrides = null, ?User $viewer = null): array
    {
        $runner = function () use ($key, $cohortId, $viewer): array {
            $mailable = $this->buildMailable($key, $cohortId, $viewer);
            $subject = $mailable->envelope()->subject ?? 'Vista Previa Sapius';
            $html = $mailable->render();

            return [
                'subject' => (string) $subject,
                'html' => (string) $html,
            ];
        };

        if (is_array($draftOverrides) && $draftOverrides !== []) {
            return $this->withDraftOverrides($key, $draftOverrides, $runner);
        }

        return $runner();
    }

    public function buildMailable(string $key, ?int $cohortId = null, ?User $viewer = null): Mailable
    {
        $scheduled = $cohortId ? ScheduledCourse::with(['course', 'category'])->find($cohortId) : null;
        if (! $scheduled) {
            $scheduled = new ScheduledCourse([
                'identificador' => 'EDICIÓN 2027 (MARZO)',
                'fecha_inicio' => now()->addDays(2),
                'fecha_fin' => now()->addMonths(4),
                'precio' => 1490,
            ]);
            $sampleTitle = match ($key) {
                'auto_aceptacion_guia' => 'Guía digital EGEL Plus Nutrición 2027 (Marzo)',
                'auto_aceptacion_simulador' => 'Simulador EGEL Plus Nutrición 2027',
                default => 'EGEL Plus Nutrición 2027',
            };
            $scheduled->setRelation('course', new Course(['titulo' => $sampleTitle]));
            $catName = match ($key) {
                'auto_aceptacion_guia' => 'Guías',
                'auto_aceptacion_simulador' => 'Simuladores',
                default => 'Cursos',
            };
            $scheduled->setRelation('category', new Category(['name' => $catName]));
        } else {
            // If previewing a specific auto_aceptacion variant, ensure category matches the template key when needed
            $catSlug = strtolower((string) ($scheduled->category?->name ?? ''));
            if ($key === 'auto_aceptacion_guia' && ! str_contains($catSlug, 'guia') && ! str_contains($catSlug, 'guía')) {
                $scheduled->setRelation('category', new Category(['name' => 'Guías']));
            } elseif ($key === 'auto_aceptacion_simulador' && ! str_contains($catSlug, 'simulador')) {
                $scheduled->setRelation('category', new Category(['name' => 'Simuladores']));
            }
        }

        $sampleUser = $viewer ?? new User([
            'nombre' => 'Ana',
            'apellido' => 'García',
            'username' => 'ana.garcia',
            'email' => 'ana.garcia@ejemplo.com',
        ]);

        $courseTitle = $scheduled->course?->titulo ?? $scheduled->course?->title ?? $scheduled->identificador ?? 'SAPIUS';

        switch ($key) {
            case 'auto_aceptacion_guia':
            case 'auto_aceptacion_curso':
            case 'auto_aceptacion_simulador':
                $enrollment = new Enrollment([
                    'curso_programado_id' => $scheduled->id,
                    'user_id' => $sampleUser->id,
                ]);
                $enrollment->setRelation('scheduledCourse', $scheduled);
                $enrollment->setRelation('user', $sampleUser);

                return new AutoAceptacionEmail($enrollment);

            case 'registro':
                return new RegistroEmail($sampleUser);

            case 'pago_tarjeta':
                return new TarjetaEmail([
                    'name_alumno' => $sampleUser->nombre_completo ?: 'Ana García',
                    'identificador' => $courseTitle,
                    'precio' => (float) ($scheduled->precio ?? 1490),
                    'tipo_pago' => 'tarjeta',
                    'installments' => 3,
                    'monthly_amount' => round(((float) ($scheduled->precio ?? 1490)) / 3, 2),
                    'id_carge' => 'tr_demo_987654321',
                ]);

            case 'pago_oxxo':
                return new OxxoEmail([
                    'monto' => (int) round(((float) ($scheduled->precio ?? 1490)) * 100),
                    'referencia' => '93000012345678',
                ]);

            case 'examen_finalizado':
                $exam = new Exam([
                    'total_preguntas' => 20,
                    'total_correctas' => 16,
                    'score_total' => 1180,
                ]);

                return new ExamenFinalizadoEmail($exam);

            case 'lecciones_atrasadas':
                return new OverdueLessonsReminderEmail($sampleUser, [
                    [
                        'modulo' => 'Atención Nutricia',
                        'titulo' => 'Primer año',
                        'fecha_final' => now()->subDays(2)->format('d/m/Y'),
                        'is_expired' => false,
                    ],
                    [
                        'modulo' => 'Atención Nutricia',
                        'titulo' => 'Preescolar - Escolar',
                        'fecha_final' => now()->subDays(5)->format('d/m/Y'),
                        'is_expired' => true,
                    ],
                ]);

            case 'recordatorio_datos':
                return new RecordatorioDatosEmail($sampleUser);

            case 'cuenta_bloqueada':
                return new AccountBlockedEmail($sampleUser, 'Intento de captura de pantalla (Ejemplo)', 100);

            case 'cuenta_reactivada':
                return new AccountUnlockedEmail($sampleUser);

            default:
                abort(404, 'Plantilla de correo no encontrada.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getSavedOverrides(): array
    {
        try {
            if (Schema::hasTable('public_site_settings')) {
                $row = PublicSiteSetting::where('group_key', self::GROUP_KEY)->first();
                if ($row && is_array($row->payload)) {
                    return $row->payload;
                }
            }
        } catch (QueryException) {
            // Fallback gracefully
        }

        return [];
    }
}
