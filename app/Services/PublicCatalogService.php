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
                'old_price' => '$349 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => '30 reactivos y 2 intentos.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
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
                'old_price' => '$1,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Material digital de estudio y repaso.',
                'features' => null,
                'footnote' => 'Acceso: 11 de enero de 2027',
                'cta_label' => 'Comprar en preventa',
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
                'title' => 'Paquete de simuladores',
                'ribbon' => null,
                'price' => '$1,499 MXN',
                'old_price' => '$1,649 MXN',
                'payment_note' => 'Preventa · Ahorra $150',
                'description' => 'Batería de simuladores de Nutrición.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'simulador'],
                'whatsapp_label' => 'Paquete de simuladores EGEL Nutrición ($1,499 MXN)',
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
                'old_price' => '$2,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Incluye ambos productos.',
                'features' => null,
                'footnote' => 'Acceso: Guía: 11 de enero. Simuladores: 1 de febrero.',
                'cta_label' => 'Comprar en preventa',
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
                'old_price' => '$4,999 MXN',
                'payment_note' => 'Preventa · Ahorra $500',
                'description' => null,
                'features' => [
                    '10 a 12 semanas',
                    'Acceso a la plataforma Sapius y videoclases pregrabadas',
                    'Flexibilidad de horarios; estudio autónomo',
                    'Lecturas, tareas y ejercicios de reforzamiento',
                    'Exámenes diarios y retroalimentación',
                    'Guía digital y simuladores digitales',
                ],
                'footnote' => 'No incluye asesorías en vivo, guía impresa, kit de estudio, simulador compacto ni Garantía Sapius*. Sin descuentos grupales.',
                'cta_label' => 'Aparta tu lugar',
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
                'payment_note' => 'Preventa · Ahorra $751',
                'description' => null,
                'features' => [
                    '10 a 12 semanas',
                    'Videoclases',
                    'Lecturas y tareas',
                    'Exámenes diarios',
                    'Retroalimentación',
                    'Simuladores digitales',
                    'Guía digital e impresa',
                    'Simulador compacto (Nutrición)',
                    'Asesorías dominicales y finales en vivo',
                    'Kit de estudio Sapius',
                    'Garantía Sapius*',
                ],
                'footnote' => 'Primera habilitación: 11 de enero de 2027. Aparta tu lugar con $500 MXN.',
                'cta_label' => 'Aparta tu lugar',
                'cta_mode' => 'whatsapp',
                'border_variant' => 'navy',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'premium'],
                'whatsapp_label' => 'apartar mi lugar con $500 MXN en el Curso completo Premium EGEL Nutrición ($5,999 MXN)',
                'custom_href' => null,
                'position' => 6,
                'is_active' => true,
            ],

            // EGEL MEDICINA - TOP
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Simulador individual completo',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => '$549 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => 'Un simulador completo de Medicina.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador individual completo EGEL Medicina ($499 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Guía digital',
                'ribbon' => 'PREVENTA 2027',
                'price' => '$999 MXN',
                'old_price' => '$1,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Material digital especializado en Medicina.',
                'features' => null,
                'footnote' => "Acceso: mediados de marzo de 2027\nGuía actualizada para exámenes de junio a diciembre. No disponible a tiempo para el examen de marzo.",
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'presale',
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
                'title' => 'Paquete de 5 simuladores',
                'ribbon' => null,
                'price' => '$1,999 MXN',
                'old_price' => '$2,499 MXN',
                'payment_note' => 'Preventa · Ahorra $500',
                'description' => 'Incluye cinco simuladores completos.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'paquete'],
                'whatsapp_label' => 'Paquete de 5 simuladores EGEL Medicina ($1,999 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],
            [
                'page_scope' => 'egel-medicina',
                'section_group' => 'top',
                'title' => 'Guía digital + 5 simuladores',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,499 MXN',
                'old_price' => '$3,249 MXN',
                'payment_note' => 'Preventa · Ahorra $750',
                'description' => 'Incluye guía y cinco simuladores.',
                'features' => null,
                'footnote' => "Acceso: simuladores desde el 1 de febrero. Guía: mediados de marzo.\nGuía para exámenes de junio a diciembre; no para marzo.",
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + 5 simuladores EGEL Medicina ($2,499 MXN)',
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
                'old_price' => '$1,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Material digital de estudio y repaso.',
                'features' => null,
                'footnote' => 'Acceso: 11 de enero de 2027',
                'cta_label' => 'Comprar en preventa',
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
                'old_price' => '$2,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Incluye ambos productos.',
                'features' => null,
                'footnote' => 'Acceso: Guía: 11 de enero. Simuladores: 1 de febrero.',
                'cta_label' => 'Comprar en preventa',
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
                'payment_note' => 'Preventa · Ahorra $751',
                'description' => 'Incluye guía digital e impresa, 10 a 12 semanas de preparación, simuladores, asesorías en vivo, kit de estudio Sapius y Garantía Sapius*.',
                'features' => null,
                'footnote' => 'Primera habilitación: 11 de enero de 2027. Aparta tu lugar con $500 MXN.',
                'cta_label' => 'Aparta tu lugar',
                'cta_mode' => 'whatsapp',
                'border_variant' => 'navy',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'premium'],
                'whatsapp_label' => 'apartar mi lugar con $500 MXN en el Curso completo Premium EGEL Nutrición ($5,999 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],

            // GUÍAS MEDICINA
            [
                'page_scope' => 'guias-medicina',
                'section_group' => 'main',
                'title' => 'Guía digital',
                'ribbon' => 'PREVENTA 2027',
                'price' => '$999 MXN',
                'old_price' => '$1,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Material digital especializado en Medicina.',
                'features' => null,
                'footnote' => "Acceso: mediados de marzo de 2027\nGuía actualizada para exámenes de junio a diciembre. No disponible a tiempo para el examen de marzo.",
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'presale',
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
                'title' => 'Guía digital + 5 simuladores',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,499 MXN',
                'old_price' => '$3,249 MXN',
                'payment_note' => 'Preventa · Ahorra $750',
                'description' => 'Incluye guía y cinco simuladores.',
                'features' => null,
                'footnote' => "Acceso: simuladores desde el 1 de febrero. Guía: mediados de marzo.\nGuía para exámenes de junio a diciembre; no para marzo.",
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + 5 simuladores EGEL Medicina ($2,499 MXN)',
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
                'old_price' => '$349 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => '30 reactivos y 2 intentos.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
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
                'title' => 'Paquete de simuladores',
                'ribbon' => null,
                'price' => '$1,499 MXN',
                'old_price' => '$1,649 MXN',
                'payment_note' => 'Preventa · Ahorra $150',
                'description' => 'Batería de simuladores de Nutrición.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'simulador'],
                'whatsapp_label' => 'Paquete de simuladores EGEL Nutrición ($1,499 MXN)',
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
                'old_price' => '$2,249 MXN',
                'payment_note' => 'Preventa · Ahorra $250',
                'description' => 'Incluye ambos productos.',
                'features' => null,
                'footnote' => 'Acceso: Guía: 11 de enero. Simuladores: 1 de febrero.',
                'cta_label' => 'Comprar en preventa',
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
                'title' => 'Simulador individual completo',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => '$549 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => 'Un simulador completo de Medicina.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador individual completo EGEL Medicina ($499 MXN)',
                'custom_href' => null,
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-medicina',
                'section_group' => 'main',
                'title' => 'Paquete de 5 simuladores',
                'ribbon' => null,
                'price' => '$1,999 MXN',
                'old_price' => '$2,499 MXN',
                'payment_note' => 'Preventa · Ahorra $500',
                'description' => 'Incluye cinco simuladores completos.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'paquete'],
                'whatsapp_label' => 'Paquete de 5 simuladores EGEL Medicina ($1,999 MXN)',
                'custom_href' => null,
                'position' => 2,
                'is_active' => true,
            ],
            [
                'page_scope' => 'simuladores-medicina',
                'section_group' => 'main',
                'title' => 'Guía digital + 5 simuladores',
                'ribbon' => 'PROMOCIÓN 2027',
                'price' => '$2,499 MXN',
                'old_price' => '$3,249 MXN',
                'payment_note' => 'Preventa · Ahorra $750',
                'description' => 'Incluye guía y cinco simuladores.',
                'features' => null,
                'footnote' => "Acceso: simuladores desde el 1 de febrero. Guía: mediados de marzo.\nGuía para exámenes de junio a diciembre; no para marzo.",
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'presale',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'preventa'],
                'whatsapp_label' => 'Guía digital + 5 simuladores EGEL Medicina ($2,499 MXN)',
                'custom_href' => null,
                'position' => 3,
                'is_active' => true,
            ],

            // FAQ COMPACT
            [
                'page_scope' => 'faq-compact',
                'section_group' => 'main',
                'title' => 'Simulador compacto',
                'ribbon' => null,
                'price' => '$299 MXN',
                'old_price' => '$349 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => '30 reactivos y 2 intentos (Nutrición).',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['nutricion', 'compacto'],
                'whatsapp_label' => 'Simulador compacto EGEL Nutrición ($299 MXN)',
                'custom_href' => '/simuladores-nutricion',
                'position' => 1,
                'is_active' => true,
            ],
            [
                'page_scope' => 'faq-compact',
                'section_group' => 'main',
                'title' => 'Simulador individual completo',
                'ribbon' => null,
                'price' => '$499 MXN',
                'old_price' => '$549 MXN',
                'payment_note' => 'Preventa · Ahorra $50',
                'description' => 'Un simulador completo de Medicina.',
                'features' => null,
                'footnote' => 'Acceso: 1 de febrero de 2027',
                'cta_label' => 'Comprar en preventa',
                'cta_mode' => 'buy',
                'border_variant' => 'coral',
                'scheduled_course_id' => null,
                'keywords' => ['medicina', 'individual'],
                'whatsapp_label' => 'Simulador individual completo EGEL Medicina ($499 MXN)',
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
