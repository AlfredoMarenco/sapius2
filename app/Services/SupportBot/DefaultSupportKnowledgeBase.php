<?php

namespace App\Services\SupportBot;

class DefaultSupportKnowledgeBase
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function articles(): array
    {
        return [
            [
                'slug' => 'app-escritorio-electron-vs-celular',
                'category' => 'acceso_electron',
                'title' => 'Aplicación de Escritorio Sapius (Detector Electron) y acceso desde celular',
                'keywords' => 'electron, aplicacion escritorio, celular, tablet, movil, descargar app, windows, mac, computadora, restrict.mobile',
                'content' => "Puedes acceder a tus **cursos, lecciones, PDFs interactivos, simuladores/exámenes y clases en vivo** tanto desde un navegador de **escritorio** (Windows o Mac) como desde las aplicaciones oficiales de Sapius.\n\nEn cada plataforma se aplican las medidas de seguridad académica correspondientes para proteger los contenidos. Desde tu celular o tablet también puedes consultar tu panel general, **calendario**, **envíos** y mensajes de **soporte**.",
                'action_label' => 'Ir a Cursos Activos',
                'action_url' => '/alumno',
                'position' => 1,
            ],
            [
                'slug' => 'cambio-computadora-direccion-mac',
                'category' => 'acceso_electron',
                'title' => 'Cambio de computadora y autorización de dirección MAC',
                'keywords' => 'mac, direccion mac, cambiar computadora, nueva laptop, dispositivo vinculado, pendiente mac, autorizar equipo',
                'content' => "Tu cuenta se vincula automáticamente a la dirección física (MAC) de la computadora donde usas la aplicación de escritorio Sapius.\n\nSi cambiaste de equipo o formateaste tu computadora y la app detecta una MAC diferente, tu acceso quedará en espera de autorización. Para agilizarlo, crea un **ticket de soporte** indicando el motivo del cambio para que un administrador apruebe tu nuevo equipo.",
                'action_label' => 'Solicitar cambio de equipo',
                'action_url' => '/alumno/soporte',
                'position' => 2,
            ],
            [
                'slug' => 'strikes-antitrampa-cuenta-bloqueada',
                'category' => 'strikes_seguridad',
                'title' => 'Sistema Anti-Trampa, Strikes y Cuenta Bloqueada',
                'keywords' => 'strike, strikes, cuenta bloqueada, suspendida, bloqueo, desbloquear, f12, captura pantalla, clic derecho, cambio ventana',
                'content' => "Durante los simuladores y materiales protegidos, el sistema registra **strikes** si detecta acciones como:\n- Cambiar de pestaña o perder el foco de la ventana.\n- Usar clic derecho, copiar/pegar (`Ctrl+C` / `Ctrl+V`) o imprimir (`Ctrl+P`).\n- Abrir herramientas de desarrollador (`F12`) o intentar capturas de pantalla (`ImprPant`).\n\nSi acumulaste el límite de strikes y tu cuenta fue suspendida, puedes revisar el detalle en la pantalla de cuenta bloqueada y solicitar revisión creando un **ticket de soporte** o escribiendo al WhatsApp oficial de desbloqueo (`529993648594`) con fotografía de tu pantalla y tu INE.",
                'action_label' => 'Ver detalle de soporte',
                'action_url' => '/alumno/soporte',
                'position' => 3,
            ],
            [
                'slug' => 'completar-expediente-validacion',
                'category' => 'expediente',
                'title' => 'Completar Expediente de Alumno y Validación Académica',
                'keywords' => 'expediente, validar, validacion, ine, identificacion, pase de ingreso, folio ceneval, foto, fecha sustentacion, perfil incompleto',
                'content' => "Para completar tu expediente debes entrar a **Completar Expediente** y verificar que todos tus campos obligatorios estén cargados:\n- Teléfono de contacto y fotografía de perfil.\n- Folio CENEVAL, universidad de procedencia y especialidad.\n- Documento de identificación oficial (INE) y pase de ingreso.\n- Fecha de sustentación del examen.\n\nUna vez completos, el equipo administrativo validará tu expediente.",
                'action_label' => 'Completar mi expediente',
                'action_url' => '/alumno/users/alumno/complete',
                'position' => 4,
            ],
            [
                'slug' => 'cursos-lecciones-progreso',
                'category' => 'cursos_zoom',
                'title' => 'Cómo entrar a mis cursos, lecciones programadas y progreso',
                'keywords' => 'curso, cursos, modulo, leccion, bloqueada, fecha inicio, progreso, avanzar, desbloquear',
                'content' => "En **Cursos Activos** verás tus programas vigentes, tu porcentaje de avance y un botón para continuar en tu siguiente lección disponible.\n\nAlgunas lecciones o módulos tienen **fecha de apertura programada** según el calendario de tu cohorte. Si una lección aparece marcada como próxima, se habilitará automáticamente en la fecha indicada.",
                'action_label' => 'Ir a Mis Cursos',
                'action_url' => '/alumno',
                'position' => 5,
            ],
            [
                'slug' => 'clases-en-vivo-zoom',
                'category' => 'cursos_zoom',
                'title' => 'Clases en Vivo por Zoom dentro de Sapius',
                'keywords' => 'zoom, clase en vivo, sala, microfono, camara, no abre zoom, horario clase',
                'content' => "Las clases en vivo se acceden directamente desde tu curso o desde la sala embebida de Zoom en la plataforma.\n\nLa sala se habilita **15 minutos antes** de la hora programada. Recuerda entrar desde tu computadora (no desde celular) y verificar los permisos de audio/micrófono de tu navegador.",
                'action_label' => 'Ver Mi Calendario',
                'action_url' => '/alumno/calendario',
                'position' => 6,
            ],
            [
                'slug' => 'pdfs-interactivos-y-tareas',
                'category' => 'cursos_zoom',
                'title' => 'Materiales PDF Interactivos y Entrega de Tareas',
                'keywords' => 'pdf, interactivo, tarea, tareas, subir archivo, guardar respuestas, material',
                'content' => "Los **PDFs interactivos** guardan tus respuestas directamente en la plataforma desde tu computadora.\n\nPara las **tareas**, revisa la fecha límite en tu módulo y sube el archivo en el formato permitido antes del cierre.",
                'action_label' => 'Ir a Cursos Activos',
                'action_url' => '/alumno',
                'position' => 7,
            ],
            [
                'slug' => 'envios-material-didactico-rastreo',
                'category' => 'envios_material',
                'title' => 'Envíos de Material Didáctico Físico y Rastreo',
                'keywords' => 'envio, envios, paquete, guia, rastreo, paqueteria, direccion, salon, yucatan, reenvio, material fisico',
                'content' => "En la sección **Mis Envíos** puedes confirmar tu modalidad de entrega (entrega presencial en salón para Yucatán o envío a domicilio) y verificar tu dirección.\n\nCuando tu guía sea generada, ahí mismo aparecerán la paquetería, el número de rastreo y los eventos de seguimiento. Si un paquete fue devuelto o requiere envío especial, podrás cubrir el costo desde esa misma pantalla.",
                'action_label' => 'Ir a Mis Envíos',
                'action_url' => '/alumno/envios',
                'position' => 8,
            ],
            [
                'slug' => 'facturacion-sat-cfdi-40',
                'category' => 'facturacion_pagos',
                'title' => 'Facturación Electrónica SAT (CFDI 4.0)',
                'keywords' => 'factura, facturacion, cfdi, rfc, sat, xml, pdf, regimen fiscal, uso cfdi, codigo postal',
                'content' => "Puedes emitir tu factura directamente en **Facturación (SAT)** capturando tu RFC, razón social, régimen fiscal, código postal y uso de CFDI.\n\nUna vez timbrada, podrás descargar el **PDF y XML** o reenviarlos a tu correo. Toma en cuenta que las compras suelen facturarse dentro del mismo mes en que se realizó el pago.",
                'action_label' => 'Ir a Facturación SAT',
                'action_url' => '/alumno/facturacion',
                'position' => 9,
            ],
            [
                'slug' => 'pagos-cupones-openpay-msi',
                'category' => 'facturacion_pagos',
                'title' => 'Pagos, Inscripciones, Cupones y Meses Sin Intereses',
                'keywords' => 'pago, pagar, openpay, tarjeta, msi, meses sin intereses, cupon, descuento, inscripcion, checkout',
                'content' => "Las inscripciones desde la plataforma se procesan con **OpenPay** (tarjeta y opciones de Meses Sin Intereses cuando el curso tiene MSI activos).\n\nSi tienes un **cupón de descuento**, aplícalo en el checkout antes de confirmar el pago. Si tu pago quedó en validación o tuviste algún cargo con error, crea un ticket adjuntando tu comprobante.",
                'action_label' => 'Ver Cursos Disponibles',
                'action_url' => '/alumno/cursos',
                'position' => 10,
            ],
            [
                'slug' => 'certificados-constancias',
                'category' => 'general',
                'title' => 'Certificados y Constancias',
                'keywords' => 'certificado, certificados, constancia, diploma, descargar certificado',
                'content' => 'Cuando tu curso concluya y hayas cumplido con los requisitos académicos correspondientes, tu certificado aparecerá disponible para descarga en PDF dentro de **Mis Certificados**.',
                'action_label' => 'Ir a Mis Certificados',
                'action_url' => '/alumno/certificados',
                'position' => 11,
            ],
            [
                'slug' => 'sesion-unica-activa',
                'category' => 'strikes_seguridad',
                'title' => 'Sesión Única Activa (cierre automático de sesión)',
                'keywords' => 'sesion, cerro sesion, otro dispositivo, expulsado, login, iniciar sesion',
                'content' => "Por seguridad, Sapius permite únicamente **una sesión activa por alumno**.\n\nSi inicias sesión en otro navegador o computadora mientras tenías una sesión abierta, la sesión anterior se cerrará automáticamente.",
                'action_label' => null,
                'action_url' => null,
                'position' => 12,
            ],
        ];
    }
}
