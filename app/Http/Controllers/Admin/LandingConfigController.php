<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pride;
use App\Models\PublicFaq;
use App\Models\PublicPrideSubmission;
use App\Models\PublicPricingPackage;
use App\Models\ScheduledCourse;
use App\Models\Slide;
use App\Models\Teacher;
use App\Services\MiniTestConfigService;
use App\Services\PublicCatalogService;
use App\Services\PublicFaqService;
use App\Services\PublicSiteSettingsService;
use App\Traits\OptimizesImages;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class LandingConfigController extends Controller
{
    use OptimizesImages;

    public function index(
        MiniTestConfigService $miniTestService,
        PublicCatalogService $catalogService,
        PublicFaqService $faqService,
        PublicSiteSettingsService $settingsService,
    ) {
        $slides = Slide::where('section', 'LIKE', 'slider-index')->orWhereNull('section')->orderBy('position', 'asc')->get();
        $prides = Pride::orderBy('position', 'asc')->get();
        $teachers = Teacher::orderBy('position', 'asc')->get();

        $scheduledCourses = [];
        try {
            if (Schema::hasTable('cursos_programados') && Schema::hasTable('cursos')) {
                $now = now();
                $query = ScheduledCourse::with('course')
                    ->where('activo', 'si')
                    ->whereHas('course', fn ($q) => $q->where('activo', 'si'));

                if (Schema::hasColumn('cursos_programados', 'fecha_fin')) {
                    $query->where(function ($q) use ($now) {
                        $q->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', $now);
                    });
                }

                if (Schema::hasColumn('cursos_programados', 'fecha_inicio_venta') && Schema::hasColumn('cursos_programados', 'fecha_fin_venta')) {
                    $query->where(function ($q) use ($now) {
                        $q->whereNull('fecha_inicio_venta')->orWhere('fecha_inicio_venta', '<=', $now);
                    })->where(function ($q) use ($now) {
                        $q->whereNull('fecha_fin_venta')->orWhere('fecha_fin_venta', '>=', $now);
                    });
                }

                $scheduledCourses = $query
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn (ScheduledCourse $scheduled): array => [
                        'id' => $scheduled->id,
                        'identificador' => $scheduled->identificador,
                        'precio' => (float) ($scheduled->precio ?? 0),
                        'course_title' => $scheduled->course?->title ?? 'Programa Sapius',
                        'course_slug' => $scheduled->course?->slug,
                    ])
                    ->values()
                    ->all();
            }
        } catch (QueryException) {
            $scheduledCourses = [];
        }

        $prideSubmissions = [];
        try {
            if (Schema::hasTable('public_pride_submissions')) {
                $prideSubmissions = PublicPrideSubmission::orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                    ->orderByDesc('id')
                    ->get()
                    ->toArray();
            }
        } catch (QueryException) {
            $prideSubmissions = [];
        }

        return Inertia::render('Admin/Landing/Index', [
            'slides' => $slides,
            'prides' => $prides,
            'teachers' => $teachers,
            'miniTestConfig' => $miniTestService->getConfig(),
            'scheduledCourses' => $scheduledCourses,
            'pricingPackages' => $catalogService->getAllPackagesForAdmin(),
            'faqs' => $faqService->getAllFaqsForAdmin(),
            'siteSettings' => $settingsService->getAll(),
            'prideSubmissions' => $prideSubmissions,
        ]);
    }

    public function uploadSlide(Request $request)
    {
        $request->validate(['image' => 'required|image|max:4096']);
        $url = $this->optimizeAndStoreImage($request->file('image'), 'slider-index');

        Slide::create([
            'img' => $url,
            'section' => 'slider-index',
            'position' => (Slide::max('position') ?? 0) + 1,
        ]);

        return redirect()->back()->with('success', 'Slide subido con éxito.');
    }

    public function deleteSlide(Slide $slide)
    {
        $slide->delete();

        return redirect()->back()->with('success', 'Slide eliminado.');
    }

    public function uploadPride(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'text' => 'required|string',
            'text2' => 'required|string',
            'image' => 'required|image|max:4096',
        ]);

        $url = $this->optimizeAndStoreImage($request->file('image'), 'prides');

        Pride::create([
            'img' => $url,
            'name' => $request->name,
            'text' => $request->text,
            'text2' => $request->text2,
            'position' => (Pride::max('position') ?? 0) + 1,
        ]);

        return redirect()->back()->with('success', 'Orgullo Sapius agregado.');
    }

    public function updatePride(Request $request, Pride $pride)
    {
        $request->validate([
            'name' => 'required|string',
            'text' => 'required|string',
            'text2' => 'required|string',
            'image' => 'nullable|image|max:4096',
        ]);

        $data = [
            'name' => $request->name,
            'text' => $request->text,
            'text2' => $request->text2,
        ];

        if ($request->hasFile('image')) {
            $data['img'] = $this->optimizeAndStoreImage($request->file('image'), 'prides');
        }

        $pride->update($data);

        return redirect()->back()->with('success', 'Orgullo Sapius actualizado.');
    }

    public function deletePride(Pride $pride)
    {
        $pride->delete();

        return redirect()->back()->with('success', 'Orgullo Sapius eliminado.');
    }

    public function uploadTeacher(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'description' => 'required|string',
            'image' => 'required|image|max:4096',
        ]);

        $url = $this->optimizeAndStoreImage($request->file('image'), 'teachers');

        Teacher::create([
            'img' => $url,
            'name' => $request->name,
            'description' => $request->description,
            'position' => (Teacher::max('position') ?? 0) + 1,
        ]);

        return redirect()->back()->with('success', 'Profesor agregado.');
    }

    public function updateTeacher(Request $request, Teacher $teacher)
    {
        $request->validate([
            'name' => 'required|string',
            'description' => 'required|string',
            'image' => 'nullable|image|max:4096',
        ]);

        $data = [
            'name' => $request->name,
            'description' => $request->description,
        ];

        if ($request->hasFile('image')) {
            $data['img'] = $this->optimizeAndStoreImage($request->file('image'), 'teachers');
        }

        $teacher->update($data);

        return redirect()->back()->with('success', 'Profesor actualizado.');
    }

    public function deleteTeacher(Teacher $teacher)
    {
        $teacher->delete();

        return redirect()->back()->with('success', 'Profesor eliminado.');
    }

    public function triggerOverdueReminders()
    {
        try {
            Artisan::call('reminders:overdue-lessons');

            return redirect()->back()->with('success', 'Recordatorios de lecciones atrasadas ejecutados correctamente.');
        } catch (\Throwable $e) {
            Log::error('Error ejecutando reminders:overdue-lessons: '.$e->getMessage());

            return redirect()->back()->with('error', 'Error al ejecutar los recordatorios de lecciones atrasadas.');
        }
    }

    public function storePackage(Request $request)
    {
        $validated = $this->validatePackagePayload($request);
        $validated['position'] = $validated['position'] ?? ((PublicPricingPackage::where('page_scope', $validated['page_scope'])->max('position') ?? 0) + 1);
        PublicPricingPackage::create($validated);

        return redirect()->back()->with('success', 'Paquete comercial creado correctamente.');
    }

    public function updatePackage(Request $request, PublicPricingPackage $package)
    {
        $validated = $this->validatePackagePayload($request);
        $package->update($validated);

        return redirect()->back()->with('success', 'Paquete comercial actualizado.');
    }

    public function deletePackage(PublicPricingPackage $package)
    {
        $package->delete();

        return redirect()->back()->with('success', 'Paquete comercial eliminado.');
    }

    public function resetPackages(PublicCatalogService $catalogService)
    {
        $catalogService->resetToDefaults();

        return redirect()->back()->with('success', 'Paquetes restaurados a los valores oficiales.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePackagePayload(Request $request): array
    {
        $validated = $request->validate([
            'page_scope' => ['required', 'string', 'in:egel-nutricion,egel-medicina,guias-nutricion,guias-medicina,simuladores-nutricion,simuladores-medicina,faq-compact'],
            'section_group' => ['required', 'string', 'in:top,bottom,main'],
            'title' => ['required', 'string', 'max:200'],
            'ribbon' => ['nullable', 'string', 'max:80'],
            'price' => ['required', 'string', 'max:80'],
            'old_price' => ['nullable', 'string', 'max:80'],
            'payment_note' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', 'string', 'max:240'],
            'footnote' => ['nullable', 'string', 'max:500'],
            'cta_label' => ['required', 'string', 'max:60'],
            'cta_mode' => ['required', 'string', 'in:buy,presale,waitlist,whatsapp'],
            'border_variant' => ['required', 'string', 'in:coral,navy'],
            'scheduled_course_id' => ['nullable', 'integer', 'min:1'],
            'keywords' => ['nullable', 'array'],
            'keywords.*' => ['nullable', 'string', 'max:80'],
            'whatsapp_label' => ['nullable', 'string', 'max:255'],
            'custom_href' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ]);

        $validated['features'] = collect($validated['features'] ?? [])
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all() ?: null;

        $validated['keywords'] = collect($validated['keywords'] ?? [])
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all() ?: [];

        return $validated;
    }

    public function storeFaq(Request $request)
    {
        $validated = $this->validateFaqPayload($request);
        $validated['position'] = $validated['position'] ?? ((PublicFaq::where('group_key', $validated['group_key'])->max('position') ?? 0) + 1);
        PublicFaq::create($validated);

        return redirect()->back()->with('success', 'Pregunta frecuente agregada.');
    }

    public function updateFaq(Request $request, PublicFaq $faq)
    {
        $validated = $this->validateFaqPayload($request);
        $faq->update($validated);

        return redirect()->back()->with('success', 'Pregunta frecuente actualizada.');
    }

    public function deleteFaq(PublicFaq $faq)
    {
        $faq->delete();

        return redirect()->back()->with('success', 'Pregunta frecuente eliminada.');
    }

    public function resetFaqs(PublicFaqService $faqService)
    {
        $faqService->resetToDefaults();

        return redirect()->back()->with('success', 'Banco oficial de preguntas frecuentes restaurado.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateFaqPayload(Request $request): array
    {
        $validated = $request->validate([
            'group_key' => ['required', 'string', 'in:antes-de-comprar,conoce-tu-preparacion,despues-de-comprar'],
            'category_key' => ['nullable', 'string', 'max:80'],
            'category_title' => ['required', 'string', 'max:200'],
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:4000'],
            'is_featured' => ['nullable', 'boolean'],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ]);

        if (empty($validated['category_key'])) {
            $validated['category_key'] = \Illuminate\Support\Str::slug($validated['category_title']);
        }
        $validated['is_featured'] = (bool) ($validated['is_featured'] ?? false);

        return $validated;
    }

    public function updateSiteSettings(Request $request, PublicSiteSettingsService $settingsService)
    {
        $validated = $request->validate([
            'group_key' => ['required', 'string', 'in:contact,kpis,legal'],
            'payload' => ['required', 'array'],
        ]);

        $settingsService->saveGroup(
            $validated['group_key'],
            $validated['payload'],
            $request->user()?->id,
        );

        return redirect()->back()->with('success', 'Configuración del sitio público actualizada.');
    }

    public function approvePrideSubmission(PublicPrideSubmission $submission)
    {
        $pride = Pride::create([
            'name' => $submission->name,
            'text' => $submission->headline,
            'text2' => $submission->testimonial,
            'img' => $submission->img ?: '/img/brand2026/expert-placeholder.png',
            'position' => (Pride::max('position') ?? 0) + 1,
        ]);

        $submission->update([
            'status' => 'approved',
            'approved_pride_id' => $pride->id,
        ]);

        return redirect()->back()->with('success', 'Testimonio aprobado y publicado en Orgullo Sapius.');
    }

    public function deletePrideSubmission(PublicPrideSubmission $submission)
    {
        $submission->delete();

        return redirect()->back()->with('success', 'Solicitud eliminada.');
    }
}
