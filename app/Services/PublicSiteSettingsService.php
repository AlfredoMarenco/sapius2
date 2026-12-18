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
                    'title' => 'Política de Privacidad',
                    'subtitle' => 'Términos bajo los que Sapius protege la información proporcionada por sus usuarios conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares.',
                    'sections' => [
                        [
                            'heading' => 'Disposiciones Generales',
                            'body' => "En la presente Política de Privacidad se establecen los términos bajo los que Sapius protege la información que es proporcionada por sus usuarios al momento de utilizar su sitio web. Sapius está comprometida con la seguridad, confidencialidad y sensibilidad de los datos de sus usuarios. Siendo así, cuando se le solicita al usuario llenar los campos de información personal con la cual se pretende que usted pueda ser identificado en la plataforma, Sapius le asegura que sólo se empleará de acuerdo con los términos establecidos en este documento.\n\nSapius hace de su conocimiento que la presente Política de Privacidad puede cambiar con el tiempo o ser actualizada, por lo que le recomendamos y enfatizamos revisar continuamente esta página para asegurar que está de acuerdo con dichos cambios.",
                        ],
                        [
                            'heading' => 'Información que es recogida',
                            'body' => 'Nuestro sitio web podrá recoger y almacenar información personal, por ejemplo: Nombre, información de contacto como su dirección de correo electrónico e información demográfica. Así mismo que sea necesario solicitar información específica para procesar algún pedido o realizar una entrega o facturación.',
                        ],
                        [
                            'heading' => 'Uso de la información recogida',
                            'body' => "Nuestro sitio web emplea la información con el fin de proporcionar el mejor servicio posible, particularmente para mantener un registro de usuarios, de pedidos en caso de que aplique, y mejorar nuestros productos y servicios. Es posible que sean enviados correos electrónicos periódicamente a través de nuestro sitio con ofertas especiales, nuevos productos y otra información publicitaria que consideremos relevante para usted o que pueda brindarle algún beneficio, estos correos electrónicos serán enviados a la dirección que usted proporcione y podrán ser cancelados en cualquier momento.\n\nSapius está altamente comprometido para cumplir con el compromiso de mantener su información segura, por lo que usamos los sistemas más avanzados en seguridad de la información y tecnología, asegurando que sus datos se encuentran protegidos de cualquier siniestro o situación que pudiese vulnerar su información.\n\nSapius se obliga a no revelar a persona alguna o tercero la Información confidencial y sensible del usuario. Sapius también se obliga a no revelar, duplicar, reproducir, subir a redes sociales, medios de comunicación o difusión en línea entre otras o de cualquier forma realizar copias de la información del usuario, sin el consentimiento previo y por escrito del usuario.\n\nLa información personal del usuario obtenida por Sapius durante la vigencia de este acuerdo (es decir, mientras el usuario siga haciendo uso de la plataforma Sapius) y la ejecución de este será siempre y en todo momento considerada como información propiedad del usuario, pudiendo este último a su entera discreción solicitar su entrega, destrucción, modificación, etc. como así lo disponga. Por su parte, Sapius no podrá ostentarse como propietario de dicha información.\n\nEn este sentido, Sapius conviene que los datos personales que llegue a conocer serán tratados estrictamente para los fines relacionados con el cumplimiento del objeto del presente acuerdo y de los Términos y Condiciones de uso de la plataforma Sapius, por lo que se compromete a adoptar las medidas necesarias a fin de cumplir con la Ley Federal de Protección de Datos Personales en Posesión de los Particulares y de su Reglamento, así como los ordenamientos relativos de las entidades federativas de México, otorgando a dicho tratamiento de información una expectativa razonable de privacidad. A su vez, Sapius se compromete a no compartir Datos Personales con terceras partes que no tengan necesidad de conocerlos, salvo que sean necesarios para cumplir con las obligaciones que derivan del presente acuerdo, la ley y/u orden de autoridad competente.",
                        ],
                        [
                            'heading' => 'Control de su información personal',
                            'body' => "En cualquier momento usted puede restringir la recopilación o el uso de la información personal que se proporciona a nuestro sitio web. Cada vez que se le solicite rellenar un formulario, como el de alta de usuario, puede marcar o desmarcar la opción de recibir información por correo electrónico. En caso de que haya marcado la opción de recibir nuestro boletín o publicidad, usted puede cancelarla en cualquier momento.\n\nSapius no venderá, cederá ni distribuirá la información personal que es recopilada sin su consentimiento, salvo que sea requerido por un juez con una orden judicial. Sapius se reserva el derecho de cambiar los términos de la presente Política de Privacidad en cualquier momento.",
                        ],
                    ],
                ],
                'terms' => [
                    'badge' => 'Marco Institucional',
                    'title' => 'Términos y Condiciones de Uso de la Plataforma Educativa Sapius',
                    'subtitle' => 'Bases, condiciones generales y particulares sobre las cuales se otorga al usuario el ingreso y uso de la plataforma educativa Sapius.',
                    'sections' => [
                        [
                            'heading' => 'Aceptación de los Términos y Condiciones',
                            'body' => "Mediante el presente documento, Sapius y usted (en adelante el “usuario”) proceden a sentar las bases y condiciones sobre las cuales se otorgará al usuario el ingreso a la plataforma educativa Sapius (en adelante la “plataforma”), incluyendo, pero sin limitarse a las páginas web, documentos, videos, fotografías y/o cualquier otro contenido físico o digital que por medio de la plataforma se le permita el acceso al usuario.\n\nEl uso, acceso y goce de la plataforma Sapius implica la aceptación de los presentes términos y condiciones de uso. Al acceder a esta plataforma, usted (el usuario) está aceptando los términos y condiciones de uso del presente contrato, asimismo declara expresamente su entendimiento y aceptación, manifestando su voluntad en términos de lo establecido por los artículos 1803 y 1834 Bis del Código Civil Federal, Ley Federal de Derecho de Autor, Particulares y demás relativos y aplicables de la legislación vigente en los Estados Unidos Mexicanos.\n\nAl usar y ver contenido de la plataforma educativa Sapius muestra su conformidad con las declaraciones aquí contenidas, mismas que se actualizan periódicamente según se estipula en las condiciones de uso. Si el usuario no acepta en forma absoluta los términos y condiciones de uso, no podrá tener acceso a la plataforma y su acceso podrá verse negado o restringido sin que el usuario pueda hacer reclamación o queja alguna en contra de la plataforma, sus representantes, agentes, dueños y administradores.\n\nEl acceso y utilización de la plataforma otorga la condición de usuario e implica la aceptación, plena e incondicional, de todas y cada una de las condiciones generales y particulares incluidas en estos términos y condiciones de uso.\n\nSapius se reserva el derecho a modificar estos Términos y condiciones de uso siempre que así lo desee y dará aviso al usuario por medio de mensaje, notificación o aviso que se desplegará en la plataforma; cualquier cambio a los mismos será inmediatamente efectivo a la fecha de publicación. El uso continuado de la plataforma se considerará como absoluta aceptación de los términos y condiciones aquí establecidas, siendo en todo momento exclusiva responsabilidad del usuario asegurarse de tomar conocimiento de tales modificaciones.\n\nSapius podrá suspender o cancelar el servicio si se detecta incumplimiento a las Leyes de Derecho de Autor, Términos y Condiciones de uso y/o nuestro aviso de privacidad, y podrá ejercer cualquier acción legal pertinente en contra de quien resultara infractor de estas, incluyendo el reclamo del pago de los daños y perjuicios que llegare a ocasionarle a Sapius, sus agentes, representantes, administradores y/o dueños.",
                        ],
                        [
                            'heading' => 'Descripción de la Plataforma y Conceptos',
                            'body' => "Sapius es una plataforma educativa diseñada para la difusión de contenido educativo a través de contenido multimedia y materiales didácticos y/o cualquier otro medio presente o futuro, con el fin de complementar los conocimientos para sustentantes de egreso de licenciatura de diferentes especialidades de acuerdo al curso en cuestión, así como conocimiento para los aspirantes de ingreso al nivel medio superior, superior así como postgrado (incluyendo aspirantes a residencias médicas). La anteriormente enunciada descripción no limitará en forma alguna el alcance presente o futuro de los servicios a prestar por Sapius.\n\nPara comprender las relaciones que se generan a través de la plataforma y definir los alcances y obligaciones para cada usuario, se definen a continuación los conceptos centrales para comprender la operación de formatos electrónicos:\n\n• Datos personales: Información de una persona, mismos que pueden ser: correo electrónico, nombre completo, dirección, teléfono, entre otros y cualquier otro concepto que regule y defina como tal la Ley Federal de Protección de Datos Personales en Posesión de los Particulares.\n• Registro: Consiste en proporcionar datos personales necesarios y requeridos por Sapius a través de una serie de pasos ordenados y sistemáticos para generar un nombre de usuario y contraseña.\n• Usuario: Nombre proporcionado por la persona interesada en acceder a la plataforma.\n• Contraseña: Es una clave de autentificación confidencial, formada de caracteres que utiliza el usuario para acceder a la plataforma.\n• Curso: Múltiple contenido educativo interrelacionado en su materia, rama de estudio y naturaleza que se imparte en la plataforma.\n• Material: Documentos que se encuentran alojados en los cursos tales como: material multimedia, videos, evaluaciones, material electrónico, así como cualquier otro contenido presente o futuro que se aloje en la plataforma.\n• Hackeo: Irrumpir de manera forzada y sin el consentimiento de Sapius a un sistema de cómputo, servidor, red, nube de datos y/o cualquier otro dispositivo o base de datos en la que Sapius aloje su información, material y contenido.",
                        ],
                        [
                            'heading' => 'Aviso de Privacidad',
                            'body' => 'El usuario podrá ver en el momento y el número de ocasiones que desee el aviso de privacidad que Sapius pone a su disposición con base en la Ley Federal de Protección de Datos Personales en Posesión de los Particulares, en la sección de Política de Privacidad (/privacidad). Este documento tendrá en todo momento los requerimientos de la previamente enunciada ley, conforme a lo dispuesto en la fracción I del artículo 3 y del artículo 15 de la misma ley.',
                        ],
                        [
                            'heading' => 'Licencia, Condiciones de Uso y Daños a la Plataforma',
                            'body' => "Nuestra plataforma le concede al usuario la licencia de usar el material didáctico provisto así como apuntes de acuerdo a los siguientes criterios:\n\n1. Uso limitativo: El usuario sólo podrá tomar apuntes de información contenida o publicada en el sitio, exclusivamente para su uso personal, no comercial, quedando totalmente prohibido destinarle un uso comercial, obligándose en todo momento a utilizar sus apuntes, notas, resúmenes, etc. sin ningún fin de lucro y sin especulación económica o comercial, ajustándose a lo dispuesto por el artículo 148 fracción IV de la Ley Federal del Derecho de Autor. El usuario será responsable por el uso del sitio y las publicaciones que realice el mismo.\n\n2. Condiciones de uso: El uso de la plataforma no concede ninguno de los derechos de propiedad intelectual del contenido de la plataforma Sapius; Sapius será en todo momento el propietario y autor de sus contenidos, materiales y/o cualquier otro elemento sujeto a propiedad intelectual, mismos que se encuentran debidamente registrados y cualquier infracción a esto será sancionada y se perseguirá por medios legales en contra del infractor con base en las leyes aplicables vigentes en los Estados Unidos Mexicanos. El presente acuerdo no crea cesión total ni parcial de derechos en favor del usuario, ni constituye asociación, coinversión o cualquier otra relación contractual distinta a la aquí establecida.\n\n3. Daños a la plataforma: El usuario no deberá eliminar, ocultar y/o alterar en ningún sentido el contenido de la plataforma o realizar alguna actividad en contra de los presentes Términos y Condiciones de uso, así como la legislación aplicable vigente en los Estados Unidos Mexicanos.\n\nQueda estrictamente prohibido a los usuarios de los servicios que se ofrecen a través de la plataforma:\n• Dañar, deshabilitar, sobrecargar, borrar o impedir el uso u obtención de cualquier tipo de información que se encuentre en la plataforma.\n• Ingresar a la plataforma con acceso no autorizado, con otras cuentas a sistemas o cadenas de computadoras conectadas a cualquier servidor de Sapius a través de hackeo, suplantación de identidad, o cualquier otro medio.\n• Obtener cualquier tipo de información protegida en la plataforma, sus servidores o cualquier computadora o medio físico o electrónico asociado disponible a través de la misma.\n• Interferir los servicios provistos por Sapius o intentar acceder a ellos usando un método distinto a la interfaz y a las instrucciones proporcionadas por Sapius.\n• Realizar acción alguna que pudiera inhabilitar, interferir o afectar el funcionamiento correcto de Sapius o el uso de la plataforma.\n• Usurpar o intentar usurpar otras identidades mientras estés usando esta plataforma.\n\nLa reimpresión, distribución, asignación, sublicencia, venta, reproducción electrónica o por cualquier otro medio de cualquier información, documento o gráfico que aparezca en Sapius en todo o en partes, para cualquier uso distinto al personal no comercial le está expresamente prohibido al usuario, a menos que el titular de los derechos patrimoniales de la obra haya otorgado su autorización previamente y por escrito conforme a la Ley Federal del Derecho de Autor. Cuando la conducta del usuario sea contraria a los intereses de Sapius y a los términos y condiciones aquí expuestos, Sapius se reserva el derecho de negar el servicio y finiquitar cuentas de usuario a su consideración, así como de dar por terminado de forma inmediata el presente acuerdo sin que ello implique responsabilidad alguna para Sapius, y ejercerá acción legal en su contra solicitando por la vía judicial el pago de los daños y perjuicios generados.",
                        ],
                        [
                            'heading' => 'Registro y Condiciones de Pago',
                            'body' => "Para participar en las actividades de la plataforma debes realizar tu registro proporcionando tus datos personales, realizar el pago por el uso de la misma, si no lo habías realizado con anterioridad, y así crear una cuenta de usuario. El registro puede incluir información adicional tal como: domicilio, teléfono, fecha de nacimiento, género, último nivel académico, folio de Ceneval, folio de examen de ingreso, fecha de sustentación, escuela de procedencia u otros.\n\nTu contraseña protege la cuenta de usuario y eres el único responsable de mantener la contraseña confidencial y segura. Si tu contraseña es objeto de robo o si consideras que se ha producido un acceso no autorizado a tu cuenta por parte de terceros, da aviso de inmediato a la plataforma a través de un correo electrónico a Sapius (seguridad@sapius.com.mx / atencion@sapius.com.mx).\n\nLa plataforma Sapius no es una plataforma gratuita; por lo tanto, para poder acceder a ella se debe realizar el pago en concepto de inscripción y uso correspondiente actualizado al momento del registro, ya sea completo o que se realice por medio de alguna promoción.\n\nUna vez realizado el pago se quedará registrado, y en caso de cancelar la suscripción o de nunca acceder a la plataforma no se hará devolución alguna del pago, salvo excepciones que determinará el administrador de la plataforma, ya que al inscribirse en la plataforma esto genera gastos de uso de servidor, gastos administrativos y gravámenes de impuestos.",
                        ],
                        [
                            'heading' => 'Derechos de Propiedad Intelectual',
                            'body' => "Los derechos de autor y propiedad intelectual de todo el material contenido en el sitio, incluyendo los contenidos multimedia, son propiedad de Sapius y de su titular autorial e intelectual.\n\nEstás de acuerdo en respetar todos los derechos de autor de cualquier contenido que obtengas en Sapius. Todos los derechos de este sitio y su contenido, si no están expresamente concedidos, se encuentran reservados y protegidos de conformidad con la Ley Federal del Derecho de Autor y demás relativos y aplicables, y será perseguido jurídicamente cualquier infractor a estas condiciones.\n\nQueda estrictamente prohibido realizar cualquier tipo de alteración o modificación al contenido de la plataforma. De igual manera queda prohibido intentar vulnerar la seguridad o el contenido de la plataforma o cualquier contenido presente o futuro de Sapius. Se hace del conocimiento del usuario que en Sapius se cuenta con un sistema automatizado que permite identificar cualquier intento de vulnerabilidad de la misma y en esos casos o en cualquier otro intento de plagio la cuenta será cancelada en cualquiera de sus modalidades sin derecho a reembolso alguno y Sapius podrá reservarse el derecho de iniciar el proceso legal correspondiente en contra del infractor. Ningún usuario tiene autorización para tomar fotos de las clases y/o sesiones, ni de duplicar el contenido al que tenga acceso sin autorización previa de Sapius. Asimismo, se prohíbe la distribución de cualquier material, así como contenido multimedia, sea fotografía, imagen, video, audio u otro que se genere en las clases, sea cual sea el motivo.",
                        ],
                        [
                            'heading' => 'Marcas y Logotipos',
                            'body' => "Los signos distintivos que de manera enunciativa más no limitativa sean de Sapius o de sus colaboradores, son marcas, nombres de dominio y/o nombres comerciales propiedad de sus respectivos titulares protegidas por los tratados internacionales y leyes aplicables en materia de propiedad intelectual y derechos de autor.\n\nAsí mismo los derechos de autor sobre el contenido, organización, recopilación, compilación, información, transferencias magnéticas o electrónicas, conversión digital, logotipos, fotografías, imágenes, programas, aplicaciones, o en general cualquier información contenida o publicada en Sapius se encuentran debidamente protegidos a favor de Sapius y/o de sus respectivos propietarios, de conformidad con la legislación aplicable en materia de propiedad intelectual e industrial.\n\nQueda estrictamente prohibido realizar cualquier tipo de alteración o modificación al contenido de la plataforma. Sapius tendrá el derecho de exigir en cualquier momento que la información otorgada al usuario sea destruida o devuelta, independientemente de que la información se haya entregado o revelado antes o después de la celebración de este acuerdo.",
                        ],
                        [
                            'heading' => 'Renuncia de Responsabilidad',
                            'body' => "El usuario reconoce que los cursos o el contenido provistos cumplen con sus necesidades. El usuario acepta que el sitio puede no estar disponible debido a mantenimiento.\n\nSapius no garantiza al usuario que su plataforma pueda funcionar en dispositivos y sistemas operativos para los cuales no está diseñada; el usuario en la aceptación de este documento manifiesta su entera conformidad al respecto.\n\nEl usuario entiende y acepta que al tomar los cursos impartidos por Sapius no se otorga garantía de que pueda superar alguna prueba o examen, ya que depende de la propia habilidad y capacidad del usuario para la mejor aplicación y asimilación de los conocimientos impartidos por Sapius.\n\nEl usuario entiende y acepta que no se hará devolución alguna de su pago a la plataforma en caso de no aprobar el examen, ya que se le proporciona todo el material didáctico y contenido multimedia para que con su propia habilidad desarrolle su examen.\n\nEl usuario entiende y acepta que en ocasiones no se pueda acceder a Sapius debido a su mantenimiento.",
                        ],
                        [
                            'heading' => 'Modificaciones, Caso Fortuito, Cesión y Misceláneos',
                            'body' => "Sapius en cualquier momento puede modificar el contenido de la plataforma sin previo aviso al usuario y sin que necesite el consentimiento del usuario para ello, por lo que este supuesto no hará al usuario acreedor por parte de Sapius y su representante legal de ninguna indemnización o pago de daños y perjuicios, renunciando el usuario a interponer cualquier acción o recurso legal en contra de Sapius con motivo de modificaciones en los contenidos encontrados en la plataforma. Sapius podrá en cualquier momento modificar o hacer adiciones a los presentes términos y condiciones haciendo que sean efectivas inmediatamente de su modificación.\n\nCaso fortuito o fuerza mayor: En caso de suspensión del servicio o acceso a la plataforma por causas ajenas a las partes, provocadas por caso fortuito o fuerza mayor, las partes convienen la suspensión de los servicios por un plazo máximo de 15 (quince) días naturales. Si transcurrido dicho plazo no ha desaparecido el evento de caso fortuito o de fuerza mayor, Sapius deberá ponerse en contacto con el usuario para resolver dicha situación mediante las alternativas que Sapius sea capaz de ofrecerle.\n\nCesión: El presente acuerdo no podrá ser cedido por el usuario si no es con previa aprobación de Sapius. Por su parte, Sapius podrá ceder el presente acuerdo en todo momento y sin necesidad del consentimiento expreso del usuario cuando dicha cesión se efectúe en favor de cualquier filial, subsidiaria, entidad asociada, sucesor, cesionario de activos o persona física o jurídica constituida para desarrollar total o parcialmente la actividad del negocio de Sapius.\n\nMisceláneos: En el supuesto de que una o más de las estipulaciones contenidas en el presente acuerdo se llegara a declarar como inválida por ministerio de ley o por mandamiento de autoridad judicial, el resto de las cláusulas aquí contenidas continuarán con plena validez y efecto jurídico entre las partes. El presente Contrato constituye el acuerdo total entre las partes en relación al objeto del mismo.",
                        ],
                        [
                            'heading' => 'Legislación Aplicable',
                            'body' => "Estos términos y condiciones se regirán e interpretarán de conformidad con las leyes aplicables en la materia en los Estados Unidos Mexicanos. Cada parte acepta irrevocablemente en someterse a la jurisdicción de los tribunales federales de México y los tribunales locales de la Ciudad de Mérida, Yucatán sobre cualquier reclamación o cuestión que surja de o en conexión con estos términos de servicios.\n\nSiempre se ejercerá acción legal en contra del infractor de estos Términos y Condiciones, así como de cualquiera que cometa violación a los derechos de autor del contenido de la plataforma.\n\nLeído que fue el presente acuerdo y enterado el usuario del contenido de todas y cada una de sus cláusulas, así como de los derechos que adquiere y de las obligaciones que contrae, manifiesta por medio de la plataforma Sapius su entera conformidad.",
                        ],
                        [
                            'heading' => 'Aviso importante sobre pagos (Openpay)',
                            'body' => 'Todos los pagos realizados en esta plataforma se procesan de forma segura a través de la pasarela de pagos de Openpay. Al realizar una compra, el usuario acepta los términos y condiciones de Openpay y autoriza el uso de dicha pasarela para procesar su transacción.',
                        ],
                    ],
                ],
                'cookies' => [
                    'badge' => 'Experiencia Digital',
                    'title' => 'Política de Cookies',
                    'subtitle' => 'Información sobre el uso de cookies, análisis estadístico, enlaces a terceros y control de información personal en Sapius.',
                    'sections' => [
                        [
                            'heading' => 'Uso de Cookies',
                            'body' => "Una cookie se refiere a un fichero que es enviado con la finalidad de solicitar permiso para almacenar en su ordenador, al aceptar dicho fichero se crea y la cookie sirve entonces para tener información respecto al tráfico web, y también facilita las futuras visitas a una web recurrente. Otra función que tienen las cookies es que con ellas la web puede reconocerte individualmente y por tanto brindarte el mejor servicio personalizado de su web.\n\nNuestro sitio web emplea las cookies para poder identificar las páginas que son visitadas y su frecuencia. Esta información es empleada únicamente para análisis estadístico y la información se elimina de forma permanente. Usted puede eliminar las cookies en cualquier momento desde su ordenador. Sin embargo, las cookies ayudan a proporcionar un mejor servicio de los sitios web, estas no dan acceso a información de su ordenador ni de usted, a menos de que usted así lo quiera y la proporcione directamente. Usted puede aceptar o negar el uso de cookies, sin embargo, la mayoría de los navegadores aceptan cookies automáticamente pues sirven para tener un mejor servicio web. También puede cambiar la configuración de su ordenador para declinar las cookies. Si se declinan es posible que no pueda utilizar algunos de nuestros servicios.",
                        ],
                        [
                            'heading' => 'Enlaces a Terceros',
                            'body' => 'Este sitio web podría contener enlaces a otros sitios que podrían ser de su interés. Una vez que usted haga clic en estos enlaces y abandone nuestra página, ya no tenemos control sobre el sitio al que es redirigido y por lo tanto no somos responsables de los términos o privacidad ni de la protección de sus datos en esos otros sitios terceros. Dichos sitios están sujetos a sus propias políticas de privacidad por lo que es recomendable que los consulte para confirmar que usted está de acuerdo con estas.',
                        ],
                        [
                            'heading' => 'Control de su información personal',
                            'body' => "En cualquier momento usted puede restringir la recopilación o el uso de la información personal que se proporciona a nuestro sitio web. Cada vez que se le solicite rellenar un formulario, como el de alta de usuario, puede marcar o desmarcar la opción de recibir información por correo electrónico. En caso de que haya marcado la opción de recibir nuestro boletín o publicidad, usted puede cancelarla en cualquier momento.\n\nSapius no venderá, cederá ni distribuirá la información personal que es recopilada sin su consentimiento, salvo que sea requerido por un juez con una orden judicial. Sapius se reserva el derecho de cambiar los términos de la presente Política de Privacidad en cualquier momento.",
                        ],
                    ],
                ],
                'no-access' => [
                    'badge' => 'Seguridad de Plataforma',
                    'title' => 'Acceso Restringido',
                    'subtitle' => 'Esta sección del sitio no está disponible desde dispositivos móviles o tabletas. Por favor, accede desde un ordenador o laptop para continuar.',
                    'sections' => [
                        [
                            'heading' => '1. Protección del entorno de evaluación',
                            'body' => 'Esta sección del sitio no está disponible desde dispositivos móviles o tabletas. Para brindarte una experiencia fiel a las condiciones oficiales de aplicación y proteger el banco de reactivos, debes acceder desde un ordenador o laptop autorizado y sin herramientas de captura activas.',
                        ],
                        [
                            'heading' => '2. ¿Necesitas soporte técnico?',
                            'body' => 'Si consideras que recibiste este aviso por error, escríbenos a alumnos@sapius.com.mx o contáctanos por WhatsApp para asistirte de inmediato.',
                        ],
                    ],
                ],
            ],
            'apps_licenses' => [
                'windows_store_url' => '',
                'windows_direct_download_url' => 'https://sapius.com.mx/updates/detector/Sapius%20Desktop%20Setup%202.3.12.exe',
                'windows_version' => '2.3.12',
                'windows_store_ready' => false,
                'android_play_store_url' => 'https://play.google.com/store/apps/details?id=mx.com.sapius.mobile',
                'android_version' => '1.0.0',
                'android_store_ready' => false,
                'require_approved_enrollment' => true,
                'base_slots_per_platform' => 1,
                'max_slots_per_platform' => 2,
                'extra_windows_slot_price' => null,
                'extra_android_slot_price' => null,
                'extra_bundle_price' => null,
                'self_replace_cooldown_days' => 30,
                'show_dashboard_promo' => true,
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
