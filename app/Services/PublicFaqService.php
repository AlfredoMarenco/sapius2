<?php

namespace App\Services;

use App\Models\PublicFaq;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

class PublicFaqService
{
    /**
     * @var array<string, array{title: string, subtitle: string}>
     */
    public const GROUP_META = [
        'antes-de-comprar' => [
            'title' => 'Antes de comprar',
            'subtitle' => 'Productos, fechas, precios, grupos y resultados.',
        ],
        'conoce-tu-preparacion' => [
            'title' => 'Conoce tu preparación',
            'subtitle' => 'Metodología, simuladores, plataforma y asesorías.',
        ],
        'despues-de-comprar' => [
            'title' => 'Después de comprar',
            'subtitle' => 'Accesos, facturación, envíos y garantía.',
        ],
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getDefaultFaqs(): array
    {
        return [
            [
                'group_key' => 'antes-de-comprar',
                'category_key' => 'cat-1',
                'category_title' => 'Productos y elección de curso',
                'question' => '¿Qué opciones de preparación ofrece SAPIUS?',
                'answer' => 'En SAPIUS contamos con diferentes herramientas y modalidades de preparación para el EGEL Plus, como guías de estudio, simuladores, paquetes de preparación y cursos completos. Cada opción está diseñada para cubrir distintas necesidades, tiempos y formas de estudio. Podemos ayudarte a identificar cuál se adapta mejor a tu objetivo.',
                'is_featured' => true,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'group_key' => 'antes-de-comprar',
                'category_key' => 'cat-1',
                'category_title' => 'Productos y elección de curso',
                'question' => '¿Cuál es la diferencia entre la Guía, los Simuladores, los paquetes y los Cursos Completos?',
                'answer' => 'La Guía es un recurso de apoyo para estudiar y repasar los contenidos. Los Simuladores permiten practicar mediante evaluaciones similares al formato del examen. Los paquetes combinan diferentes herramientas de preparación, mientras que los Cursos Completos ofrecen una preparación más integral. El contenido y los beneficios específicos dependen del producto.',
                'is_featured' => true,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'group_key' => 'antes-de-comprar',
                'category_key' => 'cat-2',
                'category_title' => 'Fechas y planeación de estudio',
                'question' => '¿Todavía estoy a tiempo de prepararme?',
                'answer' => '¡Sí podemos ayudarte a evaluar tus opciones! El tiempo disponible dependerá de la fecha de tu examen y del producto que elijas. Compártenos cuándo presentarás tu EGEL para orientarte sobre la preparación más conveniente.',
                'is_featured' => true,
                'position' => 3,
                'is_active' => true,
            ],
            [
                'group_key' => 'antes-de-comprar',
                'category_key' => 'cat-3',
                'category_title' => 'Precios, promociones y formas de pago',
                'question' => '¿Tienen promociones o meses sin intereses?',
                'answer' => 'Las promociones y disponibilidad de meses sin intereses pueden cambiar dependiendo de la temporada y de los métodos de pago vigentes. Escríbenos para conocer las promociones disponibles al momento de tu consulta.',
                'is_featured' => false,
                'position' => 4,
                'is_active' => true,
            ],
            [
                'group_key' => 'antes-de-comprar',
                'category_key' => 'cat-4',
                'category_title' => 'Grupos y universidades',
                'question' => '¿Manejan descuentos para grupos?',
                'answer' => 'Podemos revisar opciones especiales para grupos de estudiantes. Los beneficios y precios preferenciales dependen del número de participantes y de las condiciones de cada propuesta. Contáctanos para solicitar una cotización grupal.',
                'is_featured' => false,
                'position' => 5,
                'is_active' => true,
            ],
            [
                'group_key' => 'conoce-tu-preparacion',
                'category_key' => 'cat-6',
                'category_title' => 'Contenido y metodología de estudio',
                'question' => '¿Cómo funciona el Método SUMA?',
                'answer' => 'El Método SUMA es una metodología de preparación de SAPIUS diseñada para ayudarte a organizar y fortalecer tu aprendizaje progresivo durante el proceso de estudio.',
                'is_featured' => true,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'group_key' => 'conoce-tu-preparacion',
                'category_key' => 'cat-7',
                'category_title' => 'Simuladores y evaluaciones',
                'question' => '¿Los simuladores tienen retroalimentación?',
                'answer' => 'La retroalimentación disponible depende del producto y de la configuración del simulador. Algunos recursos ofrecen información detallada para ayudarte a revisar tus respuestas e identificar áreas de oportunidad.',
                'is_featured' => false,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'group_key' => 'conoce-tu-preparacion',
                'category_key' => 'cat-8',
                'category_title' => 'Modalidad y plataforma',
                'question' => '¿Las clases son en vivo o grabadas?',
                'answer' => 'Los cursos asincrónicos utilizan contenidos grabados para que puedas consultarlos según tu disponibilidad. Otras modalidades como Premium incluyen asesorías en vivo dominicales y finales.',
                'is_featured' => false,
                'position' => 3,
                'is_active' => true,
            ],
            [
                'group_key' => 'despues-de-comprar',
                'category_key' => 'cat-10',
                'category_title' => 'Accesos, pagos y facturación',
                'question' => '¿Cuándo recibo mi acceso después de comprar?',
                'answer' => 'El tiempo de activación depende del proceso de validación del pago y del producto adquirido. Una vez confirmada tu compra, recibirás las instrucciones para acceder a los recursos correspondientes.',
                'is_featured' => false,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'group_key' => 'despues-de-comprar',
                'category_key' => 'cat-11',
                'category_title' => 'Material físico, envíos y garantía',
                'question' => '¿Qué productos cuentan con garantía?',
                'answer' => 'La garantía condicionada aplica únicamente para el Curso Completo Premium, de acuerdo con los términos y condiciones establecidos para ese producto.',
                'is_featured' => false,
                'position' => 2,
                'is_active' => true,
            ],
        ];
    }

    public function seedDefaultsIfEmpty(): void
    {
        try {
            if (! Schema::hasTable('public_faqs')) {
                return;
            }

            if (PublicFaq::count() === 0) {
                foreach (self::getDefaultFaqs() as $faq) {
                    PublicFaq::create($faq);
                }
            }
        } catch (QueryException) {
            // Ignore gracefully
        }
    }

    public function resetToDefaults(): void
    {
        if (! Schema::hasTable('public_faqs')) {
            return;
        }

        PublicFaq::query()->delete();
        foreach (self::getDefaultFaqs() as $faq) {
            PublicFaq::create($faq);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getProgressiveGroups(): array
    {
        try {
            if (Schema::hasTable('public_faqs') && PublicFaq::count() > 0) {
                $rows = PublicFaq::where('is_active', true)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->get();

                return $this->buildProgressiveGroups($rows->map(fn (PublicFaq $f): array => [
                    'id' => 'faq-'.$f->id,
                    'group_key' => $f->group_key,
                    'category_key' => $f->category_key,
                    'category_title' => $f->category_title,
                    'question' => $f->question,
                    'answer' => $f->answer,
                ])->all());
            }
        } catch (QueryException) {
            // Fallback to defaults
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllFaqsForAdmin(): array
    {
        $this->seedDefaultsIfEmpty();

        if (! Schema::hasTable('public_faqs')) {
            return collect(self::getDefaultFaqs())
                ->values()
                ->map(fn (array $f, int $idx): array => array_merge($f, ['id' => $idx + 1]))
                ->all();
        }

        return PublicFaq::orderBy('group_key')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (PublicFaq $f): array => [
                'id' => $f->id,
                'group_key' => $f->group_key,
                'category_key' => $f->category_key,
                'category_title' => $f->category_title,
                'question' => $f->question,
                'answer' => $f->answer,
                'is_featured' => $f->is_featured,
                'position' => $f->position,
                'is_active' => $f->is_active,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function buildProgressiveGroups(array $items): array
    {
        $groups = [];

        foreach (self::GROUP_META as $groupKey => $meta) {
            $groupItems = collect($items)->where('group_key', $groupKey);
            if ($groupItems->isEmpty()) {
                continue;
            }

            $categories = $groupItems
                ->groupBy('category_title')
                ->map(function ($catItems, $catTitle) {
                    $first = $catItems->first();

                    return [
                        'id' => $first['category_key'] ?? 'cat',
                        'title' => (string) $catTitle,
                        'items' => $catItems->map(fn ($item): array => [
                            'id' => (string) $item['id'],
                            'question' => (string) $item['question'],
                            'answer' => (string) $item['answer'],
                        ])->values()->all(),
                    ];
                })
                ->values()
                ->all();

            $groups[] = [
                'id' => $groupKey,
                'title' => $meta['title'],
                'subtitle' => $meta['subtitle'],
                'categories' => $categories,
            ];
        }

        return $groups;
    }
}
