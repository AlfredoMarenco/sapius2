<?php

use App\Http\Controllers\Admin\AcademicTrackingController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CertificateController;
use App\Http\Controllers\Admin\CohortEnrollmentController;
use App\Http\Controllers\Admin\ContenidoProgramadoController;
use App\Http\Controllers\Admin\CourseBuilderController;
use App\Http\Controllers\Admin\CourseCalendarController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\ElectronUpdaterController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\ExamResultController;
use App\Http\Controllers\Admin\InteractivePdfController;
use App\Http\Controllers\Admin\Landing\LandingReviewController;
use App\Http\Controllers\Admin\LandingConfigController;
use App\Http\Controllers\Admin\ManageableController;
use App\Http\Controllers\Admin\MaterialDeliveryController;
use App\Http\Controllers\Admin\MiniTestConfigController;
use App\Http\Controllers\Admin\PredefinedEmailController;
use App\Http\Controllers\Admin\QaFeedbackBotController;
use App\Http\Controllers\Admin\QuizImportController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SatInvoiceController;
use App\Http\Controllers\Admin\ScheduledCourseController;
use App\Http\Controllers\Admin\SupportCenterController;
use App\Http\Controllers\Admin\TrackingExamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ZoomClassController;
use App\Http\Controllers\User\CourseLearningController;
use App\Http\Controllers\User\ZoomRoomController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    // Admin Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Certificates
    Route::get('/certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::get('/certificates/preview', [CertificateController::class, 'preview'])->name('certificates.preview');
    Route::get('/certificates/{id}/download', [CertificateController::class, 'download'])->name('certificates.download');
    Route::post('/certificates/emit', [CertificateController::class, 'emit'])->name('certificates.emit');
    Route::delete('/certificates/{id}', [CertificateController::class, 'destroy'])->name('certificates.destroy');

    // Discounts
    Route::get('/scheduled-courses/{id}/discounts', [DiscountController::class, 'index'])->name('discounts.index');
    Route::post('/scheduled-courses/{id}/discounts', [DiscountController::class, 'store'])->name('discounts.store');
    Route::put('/scheduled-courses/{id}/discounts/{discount_id}', [DiscountController::class, 'update'])->name('discounts.update');
    Route::patch('/scheduled-courses/{id}/discounts/{discount_id}/toggle', [DiscountController::class, 'toggleActive'])->name('discounts.toggle');

    // Cursos (Legacy URL: /admin/cursos y alias /admin/courses)
    Route::get('/cursos', [CourseController::class, 'index'])->name('cursos.index');
    Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('/cursos/create', [CourseController::class, 'create'])->name('cursos.create');
    Route::get('/courses/create', [CourseController::class, 'create'])->name('courses.create');
    Route::post('/cursos', [CourseController::class, 'store'])->name('cursos.store');
    Route::post('/courses', [CourseController::class, 'store'])->name('courses.store');
    Route::post('/cursos/store', [CourseController::class, 'store']);
    Route::post('/courses/store', [CourseController::class, 'store']);

    // Copiar Cursos (Legacy: /admin/cursos/copy y /admin/curso/copy-details/{curso})
    Route::get('/cursos/copy', [CourseController::class, 'copyIndex'])->name('cursos.copy');
    Route::get('/courses/copy', [CourseController::class, 'copyIndex']);
    Route::post('/cursos/copy/create', [CourseController::class, 'copyCreate'])->name('cursos.copy.create');
    Route::post('/courses/copy/create', [CourseController::class, 'copyCreate']);
    Route::get('/curso/copy-details/{curso}', [CourseController::class, 'getAllContentOfCurso'])->name('cursos.details.copy');
    Route::post('/curso/copy-details/coping', [CourseController::class, 'copySelectContentOfCourse'])->name('cursos.content.copy');

    Route::get('/cursos/{id}', [CourseController::class, 'show'])->whereNumber('id');
    Route::get('/courses/{id}', [CourseController::class, 'show'])->name('courses.show')->whereNumber('id');
    Route::get('/cursos/{id}/view', [CourseController::class, 'show'])->name('cursos.show')->whereNumber('id');

    Route::get('/cursos/{id}/edit', [CourseController::class, 'edit'])->name('cursos.edit')->whereNumber('id');
    Route::get('/courses/{id}/edit', [CourseController::class, 'edit'])->name('courses.edit')->whereNumber('id');
    Route::post('/cursos/edit', [CourseController::class, 'edit']);

    Route::match(['put', 'patch', 'post'], '/cursos/{id}', [CourseController::class, 'update'])->whereNumber('id');
    Route::match(['put', 'patch', 'post'], '/courses/{id}', [CourseController::class, 'update'])->whereNumber('id');
    Route::match(['put', 'post'], '/cursos/{id}/update', [CourseController::class, 'update'])->name('cursos.update')->whereNumber('id');
    Route::match(['put', 'post'], '/courses/{id}/update', [CourseController::class, 'update'])->name('courses.update')->whereNumber('id');
    Route::post('/cursos/update', function (Request $r) {
        return app(CourseController::class)->update($r, $r->id);
    });

    Route::match(['patch', 'post'], '/cursos/{id}/toggle', [CourseController::class, 'toggle'])->name('cursos.toggle')->whereNumber('id');
    Route::match(['patch', 'post'], '/courses/{id}/toggle', [CourseController::class, 'toggle'])->name('courses.toggle')->whereNumber('id');
    Route::match(['patch', 'post'], '/cursos/{id}/review', [CourseController::class, 'toggleReview'])->name('cursos.review')->whereNumber('id');
    Route::match(['patch', 'post'], '/courses/{id}/review', [CourseController::class, 'toggleReview'])->name('courses.review')->whereNumber('id');

    Route::match(['delete', 'post'], '/cursos/{id}/destroy', [CourseController::class, 'destroy'])->name('cursos.destroy')->whereNumber('id');
    Route::match(['delete', 'post'], '/courses/{id}/destroy', [CourseController::class, 'destroy'])->whereNumber('id');
    Route::delete('/courses/{id}', [CourseController::class, 'destroy'])->name('courses.destroy')->whereNumber('id');

    // Calendarios (alineado tanto con /calendars como /calendars/upload)
    Route::get('/courses/{course}/calendars', [CourseCalendarController::class, 'index'])->name('courses.calendars');
    Route::post('/courses/{course}/calendars', [CourseCalendarController::class, 'store'])->name('courses.calendars.store');
    Route::post('/courses/{course}/calendars/upload', [CourseCalendarController::class, 'store'])->name('courses.calendars.upload');
    Route::post('/courses/{course}/calendars/reorder', [CourseCalendarController::class, 'reorder'])->name('courses.calendars.reorder');
    Route::delete('/courses/calendars/{calendar}', [CourseCalendarController::class, 'destroy'])->name('courses.calendars.destroy');
    Route::delete('/calendars/{calendar}', [CourseCalendarController::class, 'destroy'])->name('calendars.destroy');

    // Material PDFs Interactivos
    Route::get('/lessons/{leccion_id}/material-pdfs', [InteractivePdfController::class, 'index'])->name('material-pdfs.index');
    Route::post('/material-pdfs', [InteractivePdfController::class, 'store'])->name('material-pdfs.store');
    Route::put('/material-pdfs/{id}', [InteractivePdfController::class, 'update'])->name('material-pdfs.update');
    Route::delete('/material-pdfs/{id}', [InteractivePdfController::class, 'destroy'])->name('material-pdfs.destroy');
    Route::get('/material-pdfs/{id}/edit', [InteractivePdfController::class, 'edit'])->name('material-pdfs.edit');
    Route::get('/material-pdfs/{id}/stream', [InteractivePdfController::class, 'stream'])->name('material-pdfs.stream');
    Route::post('/material-pdfs/{id}/save-layout', [InteractivePdfController::class, 'saveLayout'])->name('material-pdfs.save-layout');
    Route::get('/material-pdfs/{id}/review/{user_id}', [InteractivePdfController::class, 'review'])->name('material-pdfs.review');
    Route::get('/material-pdfs/{id}/revisar/{user_id}', [InteractivePdfController::class, 'review']);

    // Gestión de Alumnos Inscritos en Cohorte (Legacy: /admin/curso)
    Route::match(['get', 'post'], '/curso', [CohortEnrollmentController::class, 'indexPost'])->name('cursos.lista-inscritos');
    Route::get('/curso/{curso_id}/{active?}', [CohortEnrollmentController::class, 'index'])->name('cursos.get-inscritos');
    Route::post('/curso/activate', [CohortEnrollmentController::class, 'activate'])->name('curso.activate');
    Route::post('/curso/destroy', [CohortEnrollmentController::class, 'destroy'])->name('curso.destroy');
    Route::get('/cursos/{id}/inscritos', [CohortEnrollmentController::class, 'getAlumnosByCurso'])->name('cursos.inscritos');
    Route::post('/curso-programado/{id}/agregar-alumnos', [CohortEnrollmentController::class, 'addStudents'])->name('curso_programado.agregarAlumnos');
    Route::post('/curso-programado/{id}/manual-enroll', [CohortEnrollmentController::class, 'manualEnroll'])->name('curso_programado.manualEnroll');

    // Seguimiento Académico y Desbloqueo de Lecciones
    Route::get('/curso/homework-tracking/{curso_programado_id}/{user_id}', [AcademicTrackingController::class, 'homework'])->name('curso.homework.tracking');
    Route::get('/homework/{homework}/download', [AcademicTrackingController::class, 'downloadHomework'])->name('homework.download');
    Route::post('/homework/{homework}/grade', [AcademicTrackingController::class, 'gradeHomework'])->name('homework.grade');
    Route::get('/curso/progress/{curso_programado_id}/{user_id}', [AcademicTrackingController::class, 'progress'])->name('curso.progress');
    Route::post('/curso/lesson/unlock', [AcademicTrackingController::class, 'toggleLessonUnlock'])->name('curso.lesson.unlock');

    // Tracking Exams functionalities
    Route::delete('/tracking/exams/{exam}/reset', [TrackingExamController::class, 'reset'])->name('tracking.exams.reset');
    Route::patch('/tracking/exams/{exam}/feedback', [TrackingExamController::class, 'toggleFeedback'])->name('tracking.exams.feedback');
    Route::get('/tracking/{enrollment}/exams-report', [TrackingExamController::class, 'downloadReport'])->name('tracking.exams.report');

    // Evaluaciones y Exámenes
    Route::get('/evaluacion/resultados/{inscripcion_id}', [ExamResultController::class, 'listaResultados'])->name('curso.lista-resultados');
    Route::post('/examen/finalizar', [ExamResultController::class, 'cambiarEstadoFinalizado'])->name('examen.cambiarEstadoFinalizado');
    Route::post('/examen/retro', [ExamResultController::class, 'cambiarEstadoRetro'])->name('examen.cambiarEstadoRetro');
    Route::post('/examen/reiniciar', [ExamResultController::class, 'reiniciarExamen'])->name('examen.reiniciar');
    Route::get('/exportCalificaciones/{inscripcion_id}', [ExamResultController::class, 'exportReport'])->name('exportCalificaciones');
    Route::get('/exportAllResults/{curso_id}', [ExamResultController::class, 'exportAllStudentResults'])->name('exportAllResults');

    Route::get('/cursos/{course}/builder', [CourseBuilderController::class, 'show'])->name('courses.builder');
    Route::get('/courses/{course}/builder', [CourseBuilderController::class, 'show']);
    Route::post('/courses/{course}/modules', [CourseBuilderController::class, 'storeModule'])->name('courses.modules.store');
    Route::post('/courses/{course}/modules/reorder', [CourseBuilderController::class, 'reorderModules'])->name('courses.modules.reorder');
    Route::match(['post', 'patch'], '/modules/{module}', [CourseBuilderController::class, 'updateModule'])->name('courses.modules.update');
    Route::delete('/modules/{module}', [CourseBuilderController::class, 'destroyModule'])->name('courses.modules.destroy');
    Route::post('/modules/{module}/lessons', [CourseBuilderController::class, 'storeLesson'])->name('modules.lessons.store');
    Route::post('/modules/{module}/lessons/reorder', [CourseBuilderController::class, 'reorderLessons'])->name('modules.lessons.reorder');
    Route::match(['post', 'patch'], '/lessons/{lesson}', [CourseBuilderController::class, 'updateLesson'])->name('lessons.update');
    Route::delete('/lessons/{lesson}', [CourseBuilderController::class, 'destroyLesson'])->name('lessons.destroy');
    Route::post('/lessons/{lesson}/media', [CourseBuilderController::class, 'storeMedia'])->name('lessons.media.store');
    Route::post('/media/upload-chunk', [CourseBuilderController::class, 'uploadChunk'])->name('media.upload-chunk');
    Route::delete('/media/{media}', [CourseBuilderController::class, 'destroyMedia'])->name('media.destroy');
    Route::match(['post', 'patch'], '/lessons/{lesson}/quiz', [CourseBuilderController::class, 'storeQuiz'])->name('lessons.quiz.store');
    Route::delete('/quizzes/{quiz}', [CourseBuilderController::class, 'destroyQuiz'])->name('quizzes.destroy');
    Route::delete('/quizzes/{quiz}/questions', [CourseBuilderController::class, 'clearQuizQuestions'])->name('quizzes.questions.clear');
    Route::post('/quizzes/{quiz}/duplicate', [CourseBuilderController::class, 'duplicateQuiz'])->name('quizzes.duplicate');
    Route::post('/quizzes/{quiz}/questions', [CourseBuilderController::class, 'storeQuestion'])->name('quizzes.questions.store');
    Route::patch('/questions/{question}', [CourseBuilderController::class, 'updateQuestion'])->name('questions.update');
    Route::delete('/questions/{question}', [CourseBuilderController::class, 'destroyQuestion'])->name('questions.destroy');

    // Importador / Exportador Masivo de Preguntas y acceso privado a imágenes de preguntas
    Route::post('/quizzes/{quiz}/import-questions', [QuizImportController::class, 'import'])->name('quizzes.questions.import');
    Route::get('/quizzes/{quiz}/export-questions', [QuizImportController::class, 'export'])->name('quizzes.questions.export');
    Route::get('/preguntas/imagen/{filename}', [CourseLearningController::class, 'preguntaImagen'])
        ->where('filename', '.*')
        ->name('preguntas.imagen');
    Route::post('/lessons/{lesson}/homework', [CourseBuilderController::class, 'storeHomework'])->name('lessons.homework.store');
    Route::post('/editor/upload-image', [CourseBuilderController::class, 'uploadEditorImage'])->name('editor.upload-image');

    // Programación de Cursos (Legacy URL: /admin/registro/programacion)
    Route::match(['get', 'post'], '/registro/programacion', [ScheduledCourseController::class, 'index'])->name('schedule');
    Route::resource('courses.schedules', ScheduledCourseController::class)->shallow();
    Route::patch('/schedules/{schedule}/toggle', [ScheduledCourseController::class, 'toggle'])->name('schedules.toggle');
    Route::patch('/schedules/{schedule}/review', [ScheduledCourseController::class, 'toggleReview'])->name('schedules.review');
    Route::patch('/schedules/{schedule}/msi', [ScheduledCourseController::class, 'updateMsi'])->name('schedules.msi');
    Route::patch('/schedules/{schedule}/settings', [ScheduledCourseController::class, 'updateSettings'])->name('schedules.settings');
    Route::get('/schedules/{schedule}/guia/preview', [ScheduledCourseController::class, 'previewGuia'])->name('schedules.guia.preview');
    Route::delete('/schedules/{schedule}/guia', [ScheduledCourseController::class, 'destroyGuia'])->name('schedules.guia.destroy');
    Route::resource('categories', CategoryController::class);

    // Clases en Vivo Zoom por Cohorte
    Route::get('/schedules/{schedule}/zoom-classes', [ZoomClassController::class, 'index'])->name('schedules.zoom.index');
    Route::post('/schedules/{schedule}/zoom-classes', [ZoomClassController::class, 'store'])->name('schedules.zoom.store');
    Route::put('/zoom-classes/{zoomClass}', [ZoomClassController::class, 'update'])->name('zoom.update');
    Route::delete('/zoom-classes/{zoomClass}', [ZoomClassController::class, 'destroy'])->name('zoom.destroy');
    Route::get('/zoom-classes/{zoomClass}/host-launch', [ZoomClassController::class, 'hostLaunch'])->name('zoom.host-launch');
    Route::get('/zoom-classes/{zoomClass}/room', [ZoomRoomController::class, 'show'])->name('zoom.room');
    Route::get('/zoom-classes/{zoomClass}/embed', [ZoomRoomController::class, 'embed'])->name('zoom.embed');
    Route::post('/zoom-classes/{zoomClass}/signature', [ZoomRoomController::class, 'signature'])->name('zoom.signature');

    // Programación de Contenido por Cohorte (Legacy: /admin/registro/contenido)
    Route::match(['get', 'post'], '/registro/contenido', [ContenidoProgramadoController::class, 'index'])->name('contenido.index');
    Route::post('/registro/contenido/store', [ContenidoProgramadoController::class, 'store'])->name('contenido.store');

    // Configuraciones de Landing (Legacy URL: /admin/configuraciones)
    Route::get('/configuraciones', [LandingConfigController::class, 'index'])->name('configuracion.index');
    Route::post('/configuraciones/upload', [LandingConfigController::class, 'uploadSlide'])->name('configuracion.slide');
    Route::match(['delete', 'post'], '/configuraciones/delete/{slide}', [LandingConfigController::class, 'deleteSlide'])->name('configuracion.slide.delete');
    Route::post('/configuraciones/pride/upload', [LandingConfigController::class, 'uploadPride'])->name('configuracion.pride');
    Route::put('/configuraciones/pride/{pride}/update', [LandingConfigController::class, 'updatePride'])->name('configuracion.pride.update');
    Route::match(['delete', 'post'], '/configuraciones/pride/{pride}/delete', [LandingConfigController::class, 'deletePride'])->name('configuracion.pride.delete');
    Route::post('/configuraciones/teacher/upload', [LandingConfigController::class, 'uploadTeacher'])->name('configuracion.teacher');
    Route::put('/configuraciones/teacher/{teacher}/update', [LandingConfigController::class, 'updateTeacher'])->name('configuracion.teacher.update');
    Route::match(['delete', 'post'], '/configuraciones/teacher/{teacher}/delete', [LandingConfigController::class, 'deleteTeacher'])->name('configuracion.teacher.delete');
    Route::post('/configuraciones/trigger-reminders', [LandingConfigController::class, 'triggerOverdueReminders'])->name('configuracion.trigger-reminders');

    // CMS Landing Unificado: Paquetes, FAQs, Ajustes del Sitio y Solicitudes Orgullo Sapius
    Route::post('/configuraciones/packages', [LandingConfigController::class, 'storePackage'])->name('configuracion.packages.store');
    Route::put('/configuraciones/packages/{package}', [LandingConfigController::class, 'updatePackage'])->name('configuracion.packages.update');
    Route::delete('/configuraciones/packages/{package}', [LandingConfigController::class, 'deletePackage'])->name('configuracion.packages.delete');
    Route::post('/configuraciones/packages/reset', [LandingConfigController::class, 'resetPackages'])->name('configuracion.packages.reset');

    Route::post('/configuraciones/faqs', [LandingConfigController::class, 'storeFaq'])->name('configuracion.faqs.store');
    Route::put('/configuraciones/faqs/{faq}', [LandingConfigController::class, 'updateFaq'])->name('configuracion.faqs.update');
    Route::delete('/configuraciones/faqs/{faq}', [LandingConfigController::class, 'deleteFaq'])->name('configuracion.faqs.delete');
    Route::post('/configuraciones/faqs/reset', [LandingConfigController::class, 'resetFaqs'])->name('configuracion.faqs.reset');

    Route::post('/configuraciones/site-settings', [LandingConfigController::class, 'updateSiteSettings'])->name('configuracion.site-settings.update');

    Route::post('/configuraciones/pride-submissions/{submission}/approve', [LandingConfigController::class, 'approvePrideSubmission'])->name('configuracion.pride-submissions.approve');
    Route::delete('/configuraciones/pride-submissions/{submission}', [LandingConfigController::class, 'deletePrideSubmission'])->name('configuracion.pride-submissions.delete');

    // Reviews (Legacy URL: /admin/reviews)
    Route::resource('reviews', LandingReviewController::class);

    // Mini-Test Vocacional Administrable (/admin/mini-test)
    Route::get('/mini-test', [MiniTestConfigController::class, 'index'])->name('mini-test.index');
    Route::post('/mini-test', [MiniTestConfigController::class, 'update'])->name('mini-test.update');
    Route::post('/mini-test/reset', [MiniTestConfigController::class, 'reset'])->name('mini-test.reset');

    // Plantillas de Correo Administrables + Vista Previa (/admin/correos)
    Route::get('/correos', [EmailTemplateController::class, 'index'])->name('emails.index');
    Route::post('/correos/preview', [EmailTemplateController::class, 'preview'])->name('emails.preview');
    Route::put('/correos/{key}', [EmailTemplateController::class, 'update'])->name('emails.update');
    Route::post('/correos/{key}/reset', [EmailTemplateController::class, 'reset'])->name('emails.reset');
    Route::post('/correos/{key}/send-test', [EmailTemplateController::class, 'sendTest'])
        ->middleware('throttle:5,1')
        ->name('emails.send-test');

    // Módulo Comunicaciones -> Correos predefinidos (/admin/comunicaciones/correos-predefinidos)
    Route::prefix('comunicaciones')->name('comunicaciones.')->group(function () {
        Route::get('/correos-predefinidos', [PredefinedEmailController::class, 'index'])->name('correos.index');
        Route::post('/categorias', [PredefinedEmailController::class, 'storeCategory'])->name('categorias.store');
        Route::put('/categorias/{id}', [PredefinedEmailController::class, 'updateCategory'])->name('categorias.update');
        Route::delete('/categorias/{id}', [PredefinedEmailController::class, 'destroyCategory'])->name('categorias.destroy');
        Route::post('/plantillas', [PredefinedEmailController::class, 'storeTemplate'])->name('plantillas.store');
        Route::put('/plantillas/{id}', [PredefinedEmailController::class, 'updateTemplate'])->name('plantillas.update');
        Route::post('/plantillas/{id}/duplicar', [PredefinedEmailController::class, 'duplicateTemplate'])->name('plantillas.duplicate');
        Route::patch('/plantillas/{id}/toggle', [PredefinedEmailController::class, 'toggleTemplate'])->name('plantillas.toggle');
        Route::delete('/plantillas/{id}', [PredefinedEmailController::class, 'destroyTemplate'])->name('plantillas.destroy');
        Route::post('/plantillas/importar-docx', [PredefinedEmailController::class, 'parseDocx'])->name('plantillas.import-docx');
        Route::post('/plantillas/importar-docx/confirmar', [PredefinedEmailController::class, 'confirmDocxImport'])->name('plantillas.confirm-docx');
        Route::post('/plantillas/importar-sistema', [PredefinedEmailController::class, 'importSystemTemplates'])->name('plantillas.import-system');
        Route::put('/identidad-visual', [PredefinedEmailController::class, 'updateVisualIdentity'])->name('identidad.update');
        Route::post('/imagenes', [PredefinedEmailController::class, 'uploadImage'])->name('imagenes.upload');
        Route::get('/alumnos/buscar', [PredefinedEmailController::class, 'searchStudents'])->name('alumnos.search');
        Route::post('/borradores', [PredefinedEmailController::class, 'saveDraft'])->name('borradores.store');
        Route::delete('/borradores/{id}', [PredefinedEmailController::class, 'destroyDraft'])->name('borradores.destroy');
        Route::post('/enviar', [PredefinedEmailController::class, 'sendEmail'])->middleware('throttle:30,1')->name('enviar');
        Route::get('/historial', [PredefinedEmailController::class, 'listHistory'])->name('historial.index');
        Route::get('/alumnos/{userId}/historial', [PredefinedEmailController::class, 'studentHistory'])->name('alumnos.historial');
    });

    // Users Management & Verification (Legacy URLs)
    Route::get('/users/search', [UserController::class, 'search'])->name('users.search');
    Route::post('/users/store', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{activo?}', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{id}/view', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{id}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::get('/users/{id}/verify', [UserController::class, 'verify'])->name('users.verify');
    Route::post('/users/approve', [UserController::class, 'approve'])->name('users.approve');
    Route::post('/users/unapprove', [UserController::class, 'unapprove'])->name('users.unapprove');
    Route::post('/users/{id}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    Route::post('/users/{id}/clear-mac', [UserController::class, 'clearMac'])->name('users.clearMac');
    Route::post('/users/{id}/approve-mac', [UserController::class, 'approveMac'])->name('users.approveMac');
    Route::post('/users/{id}/reject-mac', [UserController::class, 'rejectMac'])->name('users.rejectMac');
    Route::post('/users/{id}/devices/grant-slot', [UserController::class, 'grantDeviceSlot'])->whereNumber('id')->name('users.devices.grantSlot');
    Route::post('/users/{id}/devices/{deviceId}/revoke', [UserController::class, 'revokeDevice'])->whereNumber('id')->whereNumber('deviceId')->name('users.devices.revoke');
    Route::post('/users/{id}/devices/toggle-demo', [UserController::class, 'toggleDemoUnlimited'])->whereNumber('id')->name('users.devices.toggleDemo');
    Route::get('/users/image/{file}', [UserController::class, 'userPicture'])->name('users.image');
    Route::get('/users/documento/{file}', [UserController::class, 'documento'])->name('users.documento');
    Route::get('/users/pase/{file}', [UserController::class, 'pase'])->name('users.pase');
    Route::match(['put', 'post'], '/users/{id}', [UserController::class, 'update'])->name('users.update');
    Route::get('/users/{id}/deletion-summary', [UserController::class, 'deletionSummary'])->whereNumber('id')->name('users.deletion-summary');
    Route::delete('/users/{id}/force-delete', [UserController::class, 'forceDestroy'])->whereNumber('id')->name('users.force-destroy');
    Route::middleware(['invoicing.enabled'])->group(function () {
        Route::put('/users/{id}/fiscal-profile', [UserController::class, 'updateFiscalProfile'])->whereNumber('id')->name('users.fiscal.update');
        Route::get('/users/{id}/fiscal-constancia', [UserController::class, 'downloadFiscalConstancia'])->whereNumber('id')->name('users.fiscal.constancia');
    });
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->name('users.destroy');

    // Facturación SAT (CFDI 4.0) — deshabilitada en standby con INVOICING_ENABLED=false
    Route::middleware(['invoicing.enabled'])->group(function () {
        Route::get('/facturacion', [SatInvoiceController::class, 'index'])->name('facturacion.index');
        Route::post('/facturacion/emitir-compra', [SatInvoiceController::class, 'stampPurchase'])->name('facturacion.stamp-purchase');
        Route::post('/facturacion/emitir-manual', [SatInvoiceController::class, 'stampManual'])->name('facturacion.stamp-manual');
        Route::post('/facturacion/emitir-global', [SatInvoiceController::class, 'stampGlobal'])->name('facturacion.stamp-global');
        Route::post('/facturacion/{invoice}/cancelar', [SatInvoiceController::class, 'cancel'])->name('facturacion.cancel');
        Route::post('/facturacion/{invoice}/email', [SatInvoiceController::class, 'sendEmail'])->name('facturacion.email');
        Route::get('/facturacion/{invoice}/pdf', [SatInvoiceController::class, 'downloadPdf'])->name('facturacion.pdf');
        Route::get('/facturacion/{invoice}/xml', [SatInvoiceController::class, 'downloadXml'])->name('facturacion.xml');
    });

    // Reports (Legacy URL: /admin/reports)
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/inscriptions', [ReportController::class, 'inscriptions'])->name('reports.inscriptions');
    Route::get('/reports/inscriptions/{id}', [ReportController::class, 'showInscription'])->name('reports.inscriptions.show');

    // Secciones Administrables (Legacy URLs: /admin/manageable)
    Route::get('/manageable', [ManageableController::class, 'index'])->name('manageable.index');
    Route::post('/manageable/store', [ManageableController::class, 'store'])->name('manageable.store');
    Route::put('/manageable/update', [ManageableController::class, 'update'])->name('manageable.update');
    Route::post('/manageable/exam-criteria', [ManageableController::class, 'updateExamCriteria'])->name('manageable.exam-criteria.update');
    Route::match(['delete', 'post'], '/manageable/simulators/medicine/delete/{id}', [ManageableController::class, 'deleteManageablesimulatormedicine'])->name('manageablesimulatormedicine.delete');
    Route::match(['delete', 'post'], '/manageable/simulators/nutrition/delete/{id}', [ManageableController::class, 'deleteManageablesimulatornutrition'])->name('manageablesimulatornutrition.delete');
    Route::match(['delete', 'post'], '/manageable/guides/medicine/delete/{id}', [ManageableController::class, 'deleteManageableguiamedicine'])->name('manageableguiamedicine.delete');
    Route::match(['delete', 'post'], '/manageable/guides/nutrition/delete/{id}', [ManageableController::class, 'deleteManageableguianutrition'])->name('manageableguianutrition.delete');

    // Electron Auto Updater (Legacy URLs: /admin/electron/updater)
    Route::get('/electron/updater', [ElectronUpdaterController::class, 'index'])->name('electron.updater.index');
    Route::post('/electron/updater/upload', [ElectronUpdaterController::class, 'upload'])->name('electron.updater.upload');

    // Material Didáctico y Envíos
    Route::post('/curso-programado/{id}/enrollments/{enrollment}/delivery', [CohortEnrollmentController::class, 'updateEnrollmentDelivery'])
        ->name('cursos.enrollments.delivery');
    Route::get('/envios', [MaterialDeliveryController::class, 'index'])->name('envios.index');
    Route::post('/envios/sync-enrollments', [MaterialDeliveryController::class, 'syncExistingEnrollments'])->name('envios.sync-enrollments');
    Route::post('/envios/origin', [MaterialDeliveryController::class, 'updateOrigin'])->name('envios.origin.update');
    Route::post('/envios/{shipment}/classroom-deliver', [MaterialDeliveryController::class, 'markClassroomDelivered'])->name('envios.classroom-deliver');
    Route::post('/envios/{shipment}/mark-classroom-delivered', [MaterialDeliveryController::class, 'markClassroomDelivered'])->name('envios.mark-classroom-delivered');
    Route::post('/envios/{shipment}/classroom-revert', [MaterialDeliveryController::class, 'revertClassroom'])->name('envios.classroom-revert');
    Route::post('/envios/{shipment}/revert-classroom', [MaterialDeliveryController::class, 'revertClassroom'])->name('envios.revert-classroom');
    Route::match(['post', 'patch'], '/envios/{shipment}/mode', [MaterialDeliveryController::class, 'updateMode'])->name('envios.mode');
    Route::post('/envios/{shipment}/manual-guide', [MaterialDeliveryController::class, 'storeManualGuide'])->name('envios.manual-guide');
    Route::post('/envios/{shipment}/quote', [MaterialDeliveryController::class, 'quoteShipment'])->name('envios.quote');
    Route::post('/envios/{shipment}/emit-label', [MaterialDeliveryController::class, 'emitLabel'])->name('envios.emit-label');
    Route::post('/envios/{shipment}/sync-tracking', [MaterialDeliveryController::class, 'syncTracking'])->name('envios.sync-tracking');
    Route::get('/envios/{shipment}/label', [MaterialDeliveryController::class, 'downloadLabel'])->name('envios.label');
    Route::post('/envios/{shipment}/toggle-settled', [MaterialDeliveryController::class, 'togglePaymentSettled'])->name('envios.toggle-settled');
    Route::post('/envios/{shipment}/mark-returned', [MaterialDeliveryController::class, 'markReturned'])->name('envios.mark-returned');
    Route::post('/envios/{shipment}/enable-reship', [MaterialDeliveryController::class, 'enableReship'])->name('envios.enable-reship');
    Route::post('/envios/batch-quote', [MaterialDeliveryController::class, 'quoteBatch'])->name('envios.batch-quote');
    Route::post('/envios/batch-emit', [MaterialDeliveryController::class, 'emitBatch'])->name('envios.batch-emit');
    Route::get('/envios/batch-labels', [MaterialDeliveryController::class, 'downloadBatchLabels'])->name('envios.batch-labels');
    Route::post('/envios/pickups', [MaterialDeliveryController::class, 'schedulePickup'])->name('envios.pickups.store');
    Route::post('/envios/universities', [MaterialDeliveryController::class, 'storeUniversity'])->name('envios.universities.store');
    Route::put('/envios/universities/{university}', [MaterialDeliveryController::class, 'updateUniversity'])->name('envios.universities.update');
    Route::get('/envios/universities/export', [MaterialDeliveryController::class, 'exportUniversityList'])->name('envios.universities.export');
    Route::post('/envios/presets', [MaterialDeliveryController::class, 'storePreset'])->name('envios.presets.store');
    Route::put('/envios/presets/{preset}', [MaterialDeliveryController::class, 'updatePreset'])->name('envios.presets.update');
    Route::delete('/envios/presets/{preset}', [MaterialDeliveryController::class, 'destroyPreset'])->name('envios.presets.destroy');

    // Centro de Soporte y Base de Conocimiento del Chatbot
    Route::get('/soporte', [SupportCenterController::class, 'index'])->name('soporte.index');
    Route::post('/soporte/tickets/{ticket}/reply', [SupportCenterController::class, 'replyTicket'])->name('soporte.tickets.reply');
    Route::patch('/soporte/tickets/{ticket}/status', [SupportCenterController::class, 'updateTicketStatus'])->name('soporte.tickets.status');
    Route::post('/soporte/kb', [SupportCenterController::class, 'storeKb'])->name('soporte.kb.store');
    Route::put('/soporte/kb/{article}', [SupportCenterController::class, 'updateKb'])->name('soporte.kb.update');
    Route::delete('/soporte/kb/{article}', [SupportCenterController::class, 'destroyKb'])->name('soporte.kb.destroy');
    Route::post('/soporte/kb/seed', [SupportCenterController::class, 'seedKb'])->name('soporte.kb.seed');
});

// QA Feedback Bot (Administradores activos o revisores con pase HMAC-SHA256 vigente)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/qa-bot/reports', [QaFeedbackBotController::class, 'index'])->name('qa-bot.index');
    Route::post('/qa-bot/reports', [QaFeedbackBotController::class, 'store'])->name('qa-bot.store');
    Route::patch('/qa-bot/reports/{id}', [QaFeedbackBotController::class, 'update'])->name('qa-bot.update');
    Route::delete('/qa-bot/reports/{id}', [QaFeedbackBotController::class, 'destroy'])->name('qa-bot.destroy');
    Route::get('/qa-bot/screenshots/{filename}', [QaFeedbackBotController::class, 'screenshot'])->name('qa-bot.screenshot');
    Route::post('/qa-bot/revoke-pass', [QaFeedbackBotController::class, 'revokePass'])->name('qa-bot.revoke-pass');
});
