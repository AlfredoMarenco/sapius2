<?php

namespace App\Services;

use App\Models\PublicPricingPackage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

class PublicCatalogService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getDefaultPackages(): array
    {
        return [
            // EGEL NUTRICIÓN - TOP
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'top',
                'title' => 'Simulador compacto',
                'ribbon' => null,
                'price' => '$299 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'compacto'],
                'whatsapp_label' => 'Simulador compacto EGEL Nutrición ($299 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'top',
                'title' => 'Guía digital',
                'ribbon' => 'MÁS POPULAR',
                'price' => '$999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Libro digital de repaso en la plataforma; no incluye videoclases ni asesorías por sí sola.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'guia'],
                'whatsapp_label' => 'Guía digital EGEL Nutrición ($999 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'top',
                'title' => 'Simuladores digitales',
                'ribbon' => null,
                'price' => '$1,499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Batería de simuladores con preguntas, tiempo, intentos y retroalimentación según instrumento.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'simulador'],
                'whatsapp_label' => 'Simuladores digitales EGEL Nutrición ($1,499 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'top',
                'title' => 'Guía digital + simuladores',
                'ribbon' => null,
                'price' => '$1,999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'guia', 'simulador'],
                'whatsapp_label' => 'Guía digital + simuladores EGEL Nutrición ($1,999 MXN)',
                'custom_href' => null,
                'position' => 4,
                'is_active' => true,
            ],

            // EGEL NUTRICIÓN - BOTTOM
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'bottom',
                'title' => 'Curso completo asincrónico',
                'ribbon' => null,
                'price' => '$4,499 MXN',
                'old_price' => null,
                'payment_note' => 'Opciones de pago',
                'description' => null,
                'features' => [
                    '10 semanas',
                    'Videoclases',
                    'Lecturas',
                    'Tareas',
                    'Exámenes diarios',
                    'Retroalimentación',
                    'Guía digital',
                    'Simuladores digitales',
                ],
                'footnote' => 'No incluye asesorías en vivo, guía impresa ni garantía.',
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'navy',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'asincronico'],
                'whatsapp_label' => 'Curso completo asincrónico EGEL Nutrición ($4,499 MXN)',
                'custom_href' => null,
                'position' => 5,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-nutricion',
                'section_group' => 'bottom',
                'title' => 'Curso completo Premium',
                'ribbon' => 'PROMOCIÓN',
                'price' => '$5,999 MXN',
                'old_price' => '$6,750 MXN',
                'payment_note' => 'Opciones de pago',
                'description' => null,
                'features' => [
                    '10 semanas',
                    'Videoclases',
                    'Lecturas',
                    'Tareas',
                    'Exámenes diarios',
                    'Retroalimentación',
                    'Guía digital e impresa',
                    'Simuladores digitales',
                    'Simulador compacto',
                    'Asesorías dominicales y finales en vivo',
                    'Kit de estudio SAPIUS',
                    'Garantía condicionada',
                ],
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'navy',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'premium'],
                'whatsapp_label' => 'Curso completo Premium EGEL Nutrición ($5,999 MXN)',
                'custom_href' => null,
                'position' => 6,
                'is_active' => true,
            ],

            // EGEL MEDICINA - TOP
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Simulador Individual',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '5 instrumentos diferentes.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador Individual EGEL Medicina ($499 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Guía digital',
                'ribbon' => 'MUY PRONTO',
                'price' => '$999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Próximamente.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Lista de espera',
                'cta_mode' => 'waitlist',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'guia'],
                'whatsapp_label' => 'Guía digital EGEL Medicina ($999 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Paquete de 5',
                'ribbon' => null,
                'price' => '$2,495 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '703 reactivos en conjunto (base de conteos comunicado).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'paquete'],
                'whatsapp_label' => 'Paquete de 5 Simuladores EGEL Medicina ($2,495 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Guía digital + paquete de 5',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,999 MXN',
                'old_price' => '$3,494 MXN',
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + paquete de 5 EGEL Medicina ($2,999 MXN)',
                'custom_href' => null,
                'position' => 4,
                'is_active' => true,
            ],

            // GUÍAS NUTRICIÓN
            [
                'page_scope' => 'guias-nutricion',
                'section_group' => 'main',
                'title' => 'Guía digital',
                'ribbon' => 'MÁS POPULAR',
                'price' => '$999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Libro digital de repaso en la plataforma; no incluye videoclases ni asesorías por sí sola.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'guia'],
                'whatsapp_label' => 'Guía digital EGEL Nutrición ($999 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'guias-nutricion',
                'section_group' => 'main',
                'title' => 'Guía digital + simuladores',
                'ribbon' => null,
                'price' => '$1,999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'guia', 'simulador'],
                'whatsapp_label' => 'Guía digital + simuladores EGEL Nutrición ($1,999 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'guias-nutricion',
                'section_group' => 'main',
                'title' => 'Curso completo Premium',
                'ribbon' => 'PROMOCIÓN',
                'price' => '$5,999 MXN',
                'old_price' => '$6,750 MXN',
                'payment_note' => 'Opciones de pago',
                'description' => 'Incluye guía digital e impresa, 10 semanas de preparación, simuladores, asesorías en vivo y kit de estudio SAPIUS.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'navy',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'premium'],
                'whatsapp_label' => 'Curso completo Premium EGEL Nutrición ($5,999 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],

            // GUÍAS MEDICINA
            [
                'page_scope' => 'guias-medicina',
                'section_group' => 'main',
                'title' => 'Guía digital',
                'ribbon' => 'MUY PRONTO',
                'price' => '$999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Próximamente.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Lista de espera',
                'cta_mode' => 'waitlist',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'guia'],
                'whatsapp_label' => 'Guía digital EGEL Medicina ($999 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'guias-medicina',
                'section_group' => 'main',
                'title' => 'Guía digital + paquete de 5',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,999 MXN',
                'old_price' => '$3,494 MXN',
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + paquete de 5 EGEL Medicina ($2,999 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],

            // SIMULADORES NUTRICIÓN
            [
                'page_scope' => 'simuladores-nutricion',
                'section_group' => 'main',
                'title' => 'Simulador compacto',
                'ribbon' => null,
                'price' => '$299 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'compacto'],
                'whatsapp_label' => 'Simulador compacto EGEL Nutrición ($299 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-nutricion',
                'section_group' => 'main',
                'title' => 'Simuladores digitales',
                'ribbon' => null,
                'price' => '$1,499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => 'Batería de simuladores con preguntas, tiempo, intentos y retroalimentación según instrumento.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'simulador'],
                'whatsapp_label' => 'Simuladores digitales EGEL Nutrición ($1,499 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-nutricion',
                'section_group' => 'main',
                'title' => 'Guía digital + simuladores',
                'ribbon' => null,
                'price' => '$1,999 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'guia', 'simulador'],
                'whatsapp_label' => 'Guía digital + simuladores EGEL Nutrición ($1,999 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],

            // SIMULADORES MEDICINA
            [
                'page_scope' => 'simuladores-medicina',
                'section_group' => 'main',
                'title' => 'Simulador Individual',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '5 instrumentos diferentes.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador Individual EGEL Medicina ($499 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-medicina',
                'section_group' => 'main',
                'title' => 'Paquete de 5',
                'ribbon' => null,
                'price' => '$2,495 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '703 reactivos en conjunto (base de conteos comunicado).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'paquete'],
                'whatsapp_label' => 'Paquete de 5 Simuladores EGEL Medicina ($2,495 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-medicina',
                'section_group' => 'main',
                'title' => 'Guía digital + paquete de 5',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,999 MXN',
                'old_price' => '$3,494 MXN',
                'payment_note' => 'Un solo pago',
                'description' => '30 reactivos, 60 segundos. 2 intentos (confirmado por Sapius).',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + paquete de 5 EGEL Medicina ($2,999 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],

            // FAQ COMPACT
            [
                'page_scope' => 'faq-compact',
                'section_group' => 'main',
                'title' => 'Simulador Individual',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '5 instrumentos diferentes.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador Individual EGEL Medicina ($499 MXN)',
                'custom_href' => '/simuladores-medicina',
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'faq-compact',
                'section_group' => 'main',
                'title' => 'Simulador Individual',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => null,
                'payment_note' => 'Un solo pago',
                'description' => '5 instrumentos diferentes.',
                'features' => null,
                'footnote' => null,
                'cta_label' => 'Comprar',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador Individual EGEL Medicina ($499 MXN)',
                'custom_href' => '/simuladores-medicina',
                'position' => 2,
                'is_active' => true,
            ],
        ];
    }

    public function seedDefaultsIfEmpty(): void
    {
        try {
            if (! Schema::hasTable('public_pricing_packages')) {
                return;
            }

            if (PublicPricingPackage::count() === 0) {
                foreach (self::getDefaultPackages() as $pkg) {
                    PublicPricingPackage::create($pkg);
                }
            }
        } catch (QueryException) {
            // Ignore gracefully if table is unavailable
        }
    }

    public function resetToDefaults(): void
    {
        if (! Schema::hasTable('public_pricing_packages')) {
            return;
        }

        PublicPricingPackage::query()->delete();
        foreach (self::getDefaultPackages() as $pkg) {
            PublicPricingPackage::create($pkg);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPackagesForScope(string $scope, bool $onlyActive = true): array
    {
        try {
            if (Schema::hasTable('public_pricing_packages') && PublicPricingPackage::count() > 0) {
                $query = PublicPricingPackage::where('page_scope', $scope)
                    ->orderBy('position')
                    ->orderBy('id');

                if ($onlyActive) {
                    $query->where('is_active', true);
                }

                return $query->get()->map(fn (PublicPricingPackage $pkg): array => $this->toFrontendArray($pkg))->values()->all();
            }
        } catch (QueryException) {
            // Fallback to defaults
        }

        return collect(self::getDefaultPackages())
            ->filter(fn (array $pkg): bool => $pkg['page_scope'] === $scope && (! $onlyActive || ($pkg['is_active'] ?? true)))
            ->values()
            ->map(fn (array $pkg, int $idx): array => $this->defaultToFrontendArray($pkg, $idx + 1))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllPackagesForAdmin(): array
    {
        $this->seedDefaultsIfEmpty();

        if (! Schema::hasTable('public_pricing_packages')) {
            return collect(self::getDefaultPackages())
                ->values()
                ->map(fn (array $pkg, int $idx): array => $this->defaultToFrontendArray($pkg, $idx + 1))
                ->all();
        }

        return PublicPricingPackage::orderBy('page_scope')
            ->orderBy('section_group')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (PublicPricingPackage $pkg): array => $this->toFrontendArray($pkg))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function toFrontendArray(PublicPricingPackage $pkg): array
    {
        return [
            'id' => $pkg->id,
            'pageScope' => $pkg->page_scope,
            'sectionGroup' => $pkg->section_group,
            'title' => $pkg->title,
            'ribbon' => $pkg->ribbon,
            'price' => $pkg->price,
            'oldPrice' => $pkg->old_price,
            'paymentNote' => $pkg->payment_note,
            'description' => $pkg->description,
            'features' => $pkg->features ?? [],
            'footnote' => $pkg->footnote,
            'ctaLabel' => $pkg->cta_label,
            'ctaMode' => $pkg->cta_mode,
            'borderVariant' => $pkg->border_variant,
            'scheduledCourseId' => $pkg->scheduled_course_id,
            'keywords' => $pkg->keywords ?? [],
            'whatsappLabel' => $pkg->whatsapp_label,
            'customHref' => $pkg->custom_href,
            'position' => $pkg->position,
            'isActive' => $pkg->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $pkg
     * @return array<string, mixed>
     */
    protected function defaultToFrontendArray(array $pkg, int $fallbackId): array
    {
        return [
            'id' => $fallbackId,
            'pageScope' => $pkg['page_scope'],
            'sectionGroup' => $pkg['section_group'],
            'title' => $pkg['title'],
            'ribbon' => $pkg['ribbon'],
            'price' => $pkg['price'],
            'oldPrice' => $pkg['old_price'],
            'paymentNote' => $pkg['payment_note'],
            'description' => $pkg['description'],
            'features' => $pkg['features'] ?? [],
            'footnote' => $pkg['footnote'],
            'ctaLabel' => $pkg['cta_label'],
            'ctaMode' => $pkg['cta_mode'],
            'borderVariant' => $pkg['border_variant'],
            'scheduledCourseId' => $pkg['scheduled_course_id'],
            'keywords' => $pkg['keywords'] ?? [],
            'whatsappLabel' => $pkg['whatsapp_label'],
            'customHref' => $pkg['custom_href'],
            'position' => $pkg['position'],
            'isActive' => $pkg['is_active'],
        ];
    }
}
