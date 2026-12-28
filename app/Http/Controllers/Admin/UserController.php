<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountUnlockedEmail;
use App\Mail\RegistroEmail;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\SatInvoice;
use App\Models\User;
use App\Models\UserFiscalProfile;
use App\Models\UserStrikeHistory;
use App\Models\YucatanDeliveryUniversity;
use App\Services\DeviceLicenseService;
use App\Services\Invoicing\BillablePurchasesService;
use App\Services\MaterialDeliveryProvisionService;
use App\Services\UserPermanentDeletionService;
use App\Support\SatCatalogs;
use App\Support\StrikeDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request, $activo = 'enable')
    {
        $query = User::with('roles');

        if ($activo == 'enable') {
            $query->where('activo', 'si');
        } elseif ($activo == 'disable') {
            $query->where('activo', 'no');
        } elseif ($activo == 'blocked') {
            $query->where('is_blocked', 1);
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('apellido', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('folio', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('id', 'desc')->paginate(20)->withQueryString()->through(function ($u) {
            $role = $u->role;

            return [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'role' => $role,
                'also_instructor' => $role === 'admin' && $u->isInstructorCapable(),
                'is_active' => $u->activo === 'si',
                'is_validated' => $u->validado === 'si',
                'is_blocked' => (bool) $u->is_blocked,
                'strikes' => $u->strikes ?? 0,
                'mac_address' => $u->mac_address,
                'pending_mac_address' => $u->pending_mac_address,
                'created_at' => $u->created_at ? $u->created_at->format('d/m/Y') : null,
            ];
        });

        $roles = Role::orderBy('id')->get(['id', 'name', 'slug']);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $roles,
            'activeFilter' => $activo,
            'searchTerm' => $request->input('search', ''),
        ]);
    }

    public function show($id)
    {
        $user = User::with('roles')->findOrFail($id);

        $enrollments = Enrollment::with('scheduledCourse.course')
            ->where('user_id', $id)
            ->get()
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'course_title' => $e->scheduledCourse && $e->scheduledCourse->course ? $e->scheduledCourse->course->title : 'Curso',
                    'status' => $e->aceptado,
                    'created_at' => $e->created_at ? $e->created_at->format('d/m/Y H:i') : null,
                ];
            });

        $firstRole = $user->roles->first();

        $strikeHistory = Schema::hasTable('user_strike_histories')
            ? UserStrikeHistory::where('user_id', $user->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (UserStrikeHistory $record) => StrikeDetails::formatForAdmin($record))
                ->values()
            : [];

        $fiscalProfile = Schema::hasTable('user_fiscal_profiles')
            ? UserFiscalProfile::where('user_id', $user->id)->first()
            : null;

        $satInvoices = Schema::hasTable('sat_invoices')
            ? SatInvoice::where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(25)
                ->get()
                ->map(fn (SatInvoice $inv) => [
                    'id' => $inv->id,
                    'uuid' => $inv->uuid,
                    'status' => $inv->status,
                    'total' => $inv->total,
                    'concept_description' => $inv->concept_description,
                    'stamped_at' => $inv->stamped_at?->format('d/m/Y H:i'),
                ])
                ->values()
                ->all()
            : [];

        $billablePurchases = app(BillablePurchasesService::class)->getStudentPurchases($user);

        return Inertia::render('Admin/Users/Show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->telefono,
                'folio' => $user->folio,
                'university' => $user->universidad_procedencia,
                'specialty' => $user->especialidad,
                'role' => $firstRole ? strtolower($firstRole->slug ?? $firstRole->name) : 'alumno',
                'is_active' => $user->activo === 'si',
                'is_validated' => $user->validado === 'si',
                'is_blocked' => (bool) $user->is_blocked,
                'strikes' => $user->strikes ?? 0,
                'mac_address' => $user->mac_address,
                'pending_mac_address' => $user->pending_mac_address,
                'created_at' => $user->created_at ? $user->created_at->format('d/m/Y') : null,
            ],
            'enrollments' => $enrollments,
            'strikeHistory' => $strikeHistory,
            'deletionSummary' => app(UserPermanentDeletionService::class)->inspect($user, request()->user()),
            'fiscalProfile' => $fiscalProfile ? [
                'person_type' => $fiscalProfile->person_type,
                'rfc' => $fiscalProfile->rfc,
                'legal_name' => $fiscalProfile->legal_name,
                'tax_regime' => $fiscalProfile->tax_regime,
                'postal_code' => $fiscalProfile->postal_code,
                'default_cfdi_use' => $fiscalProfile->default_cfdi_use,
                'default_payment_form' => $fiscalProfile->default_payment_form,
                'billing_email' => $fiscalProfile->billing_email ?: $user->email,
                'has_constancia' => ! empty($fiscalProfile->constancia_pdf_path),
            ] : null,
            'satInvoices' => $satInvoices,
            'billablePurchases' => $billablePurchases,
            'satCatalogs' => [
                'regimenes' => SatCatalogs::regimenesForFrontend(),
                'usos' => SatCatalogs::usosForFrontend(),
                'formas_pago' => SatCatalogs::formasPagoForFrontend(),
            ],
        ]);
    }

    public function updateFiscalProfile(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'rfc' => ['required', 'string', 'max:15'],
            'legal_name' => ['required', 'string', 'max:255'],
            'tax_regime' => ['required', 'string', Rule::in(array_keys(SatCatalogs::REGIMENES_FISCALES))],
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'default_cfdi_use' => ['required', 'string', Rule::in(array_keys(SatCatalogs::USOS_CFDI))],
            'default_payment_form' => ['required', 'string', Rule::in(array_keys(SatCatalogs::FORMAS_PAGO))],
            'billing_email' => ['nullable', 'email', 'max:180'],
        ]);

        $rfc = SatCatalogs::normalizeRfc($validated['rfc']);
        if (! SatCatalogs::isValidRfc($rfc)) {
            return back()->withErrors(['rfc' => 'El RFC no tiene un formato válido ante el SAT.']);
        }

        if (! SatCatalogs::isValidUsoCfdiForRegimen($validated['default_cfdi_use'], $validated['tax_regime'])) {
            return back()->withErrors(['default_cfdi_use' => 'El Uso de CFDI no es compatible con el Régimen Fiscal.']);
        }

        UserFiscalProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'person_type' => SatCatalogs::detectPersonTypeFromRfc($rfc),
                'rfc' => $rfc,
                'legal_name' => SatCatalogs::normalizeLegalName($validated['legal_name'], $rfc),
                'tax_regime' => $validated['tax_regime'],
                'postal_code' => $validated['postal_code'],
                'default_cfdi_use' => $validated['default_cfdi_use'],
                'default_payment_form' => $validated['default_payment_form'],
                'billing_email' => $validated['billing_email'] ?: $user->email,
            ]
        );

        return back()->with('success', 'Perfil fiscal del alumno actualizado correctamente.');
    }

    public function downloadFiscalConstancia($id)
    {
        $profile = UserFiscalProfile::where('user_id', $id)->firstOrFail();

        if (! $profile->constancia_pdf_path || ! Storage::disk('local')->exists($profile->constancia_pdf_path)) {
            abort(404, 'El alumno no ha subido su Constancia de Situación Fiscal.');
        }

        return Storage::disk('local')->download(
            $profile->constancia_pdf_path,
            'Constancia_'.$profile->rfc.'.pdf'
        );
    }

    public function verify($id)
    {
        $user = User::with('roles')->findOrFail($id);
        $firstRole = $user->roles->first();

        return Inertia::render('Admin/Users/Verify', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $firstRole ? strtolower($firstRole->slug ?? $firstRole->name) : 'alumno',
                'phone' => $user->telefono,
                'fecha_sustentacion' => $user->fecha_sustentacion,
                'folio' => $user->folio,
                'university' => $user->universidad_procedencia,
                'specialty' => $user->especialidad,
                'is_validated' => $user->validado === 'si',
                'is_active' => $user->activo === 'si',
                'is_blocked' => (bool) $user->is_blocked,
                'strikes' => $user->strikes ?? 0,
                'foto' => $user->foto,
                'documento_identificacion' => $user->documento_identificacion,
                'pase_ingreso' => $user->pase_ingreso,
                'mac_address' => $user->mac_address,
                'pending_mac_address' => $user->pending_mac_address,
                'created_at' => $user->created_at ? $user->created_at->format('d/m/Y') : null,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'apellido' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => $request->has('password_confirmation') ? 'nullable|string|min:8|confirmed' : 'nullable|string|min:8',
            'rol_id' => 'required|exists:roles,id',
            'also_instructor' => 'nullable|boolean',
            'validado' => 'nullable|in:si,no',
            'activo' => 'nullable|in:si,no',
        ]);

        $alsoInstructor = $request->boolean('also_instructor');

        $user = DB::transaction(function () use ($validated, $alsoInstructor) {
            $user = new User;
            $user->nombre = strip_tags($validated['nombre']);
            $user->apellido = strip_tags($validated['apellido']);
            $user->username = strip_tags($validated['username']);
            $user->email = strip_tags($validated['email']);
            $user->password = Hash::make($validated['password'] ?? Str::password(12));
            $user->activo = $validated['activo'] ?? 'si';
            $user->validado = $validated['validado'] ?? 'si';
            $user->save();

            $now = now();
            $roleIds = [(int) $validated['rol_id']];
            $primaryRole = Role::find((int) $validated['rol_id']);
            if ($alsoInstructor && $primaryRole && strtolower((string) $primaryRole->slug) === 'admin') {
                $instructorRoleId = Role::where('slug', 'instructor')->value('id');
                if ($instructorRoleId) {
                    $roleIds[] = (int) $instructorRoleId;
                }
            }

            $syncPayload = [];
            foreach (array_unique($roleIds) as $rId) {
                $syncPayload[$rId] = [
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $user->roles()->sync($syncPayload);

            return $user;
        });

        try {
            Mail::to($user->email)
                ->cc(config('mail.to_support', 'atencion@sapius.com.mx'))
                ->send(new RegistroEmail($user));
        } catch (\Throwable $e) {
            Log::warning("Error enviando RegistroEmail desde Admin::UserController::store a {$user->email}: {$e->getMessage()}");
        }

        return redirect()->route('admin.users.index')->with('success', 'Usuario creado correctamente.');
    }

    public function edit($id)
    {
        $user = User::with('roles')->findOrFail($id);
        $roles = DB::table('roles')->get();
        YucatanDeliveryUniversity::ensureDefaultUniversitiesExist();
        $yucatanUniversities = Schema::hasTable('yucatan_delivery_universities')
            ? YucatanDeliveryUniversity::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name', 'city'])
            : [];

        $primaryRole = $user->roles->sortBy(function ($r) {
            return match (strtolower((string) ($r->slug ?? $r->name ?? ''))) {
                'admin', 'administrador' => 0,
                'instructor' => 1,
                default => 2,
            };
        })->first();

        return Inertia::render('Admin/Users/Edit', [
            'user' => [
                'id' => $user->id,
                'nombre' => $user->nombre,
                'apellido' => $user->apellido,
                'username' => $user->username,
                'email' => $user->email,
                'telefono' => $user->telefono,
                'folio' => $user->folio,
                'universidad_procedencia' => $user->universidad_procedencia,
                'especialidad' => $user->especialidad,
                'rol_id' => $primaryRole ? $primaryRole->id : null,
                'also_instructor' => $user->isInstructorCapable(),
            ],
            'roles' => $roles,
            'yucatanUniversities' => $yucatanUniversities,
        ]);
    }

    public function approve(Request $request)
    {
        $id = $request->id ?: $request->user_id;
        $user = User::findOrFail($id);
        $user->validado = 'si';
        $user->save();

        return redirect()->back()->with('success', 'Usuario validado correctamente.');
    }

    public function unapprove(Request $request)
    {
        $id = $request->id ?: $request->user_id;
        $user = User::findOrFail($id);
        $user->validado = 'no';
        $user->save();

        return redirect()->back()->with('success', 'Validación revocada.');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->activo = ($user->activo == 'si') ? 'no' : 'si';

        if ($user->activo === 'no') {
            if (Schema::hasColumn('users', 'api_token')) {
                $user->api_token = null;
            }
            if (Schema::hasColumn('users', 'session_id')) {
                if (! empty($user->session_id)) {
                    try {
                        Session::getHandler()->destroy($user->session_id);
                    } catch (\Throwable $e) {
                        // Ignorar si la sesión ya expiró
                    }
                }
                $user->session_id = null;
            }
        }

        $user->save();

        $status = $user->activo == 'si' ? 'activado' : 'desactivado';

        return redirect()->back()->with('success', 'El usuario ha sido '.$status.'.');
    }

    public function deletionSummary(Request $request, $id, UserPermanentDeletionService $deletionService)
    {
        $user = User::with('roles')->findOrFail($id);

        return response()->json($deletionService->inspect($user, $request->user()));
    }

    public function forceDestroy(Request $request, $id, UserPermanentDeletionService $deletionService)
    {
        $user = User::with('roles')->findOrFail($id);

        $validated = $request->validate([
            'confirm_username' => 'required|string|max:255',
            'force_with_enrollments' => 'nullable|boolean',
            'send_confirmation_email' => 'nullable|boolean',
            'request_date' => 'nullable|string|max:100',
        ]);

        $expectedToken = (string) ($user->username ?: $user->email ?: $user->id);
        if (trim($validated['confirm_username']) !== $expectedToken) {
            return redirect()->back()->withErrors([
                'confirm_username' => "Debes escribir exactamente '{$expectedToken}' para confirmar la eliminación definitiva.",
            ]);
        }

        $result = $deletionService->deletePermanently($user, $request->user(), [
            'force_with_enrollments' => (bool) ($validated['force_with_enrollments'] ?? false),
            'send_confirmation_email' => $request->has('send_confirmation_email')
                ? $request->boolean('send_confirmation_email')
                : true,
            'request_date' => $validated['request_date'] ?? null,
        ]);

        $msg = 'La cuenta fue eliminada permanentemente.';
        if ($result['email_sent']) {
            $msg .= ' Se envió el correo de confirmación ARCO al usuario.';
        }

        return redirect()->route('admin.users.index')->with('success', $msg);
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'nombre' => 'required|string|max:255',
            'apellido' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username,'.$id,
            'email' => 'required|email|max:255|unique:users,email,'.$id,
            'rol_id' => 'required|exists:roles,id',
            'also_instructor' => 'nullable|boolean',
            'password' => 'nullable|string|min:8',
            'telefono' => 'nullable|string|max:30',
            'folio' => 'nullable|string|max:100',
            'universidad_procedencia' => 'nullable|string|max:255',
            'especialidad' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $user, $validated) {
            $user->nombre = strip_tags($validated['nombre']);
            $user->apellido = strip_tags($validated['apellido']);
            $user->username = strip_tags($validated['username']);
            $user->email = strip_tags($validated['email']);
            if ($request->has('telefono')) {
                $user->telefono = $validated['telefono'] !== null ? strip_tags($validated['telefono']) : null;
            }
            if ($request->has('folio')) {
                $user->folio = $validated['folio'] !== null ? strip_tags($validated['folio']) : null;
            }
            if ($request->has('universidad_procedencia')) {
                $user->universidad_procedencia = $validated['universidad_procedencia'] !== null ? strip_tags($validated['universidad_procedencia']) : null;
            }
            if ($request->has('especialidad')) {
                $user->especialidad = $validated['especialidad'] !== null ? strip_tags($validated['especialidad']) : null;
            }
            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }
            $user->save();

            $now = now();
            $roleIds = [(int) $validated['rol_id']];
            $primaryRole = Role::find((int) $validated['rol_id']);
            if ($request->boolean('also_instructor') && $primaryRole && strtolower((string) $primaryRole->slug) === 'admin') {
                $instructorRoleId = Role::where('slug', 'instructor')->value('id');
                if ($instructorRoleId) {
                    $roleIds[] = (int) $instructorRoleId;
                }
            }

            $syncPayload = [];
            foreach (array_unique($roleIds) as $rId) {
                $syncPayload[$rId] = [
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $user->roles()->sync($syncPayload);
            $user->unsetRelation('roles');
        });

        app(MaterialDeliveryProvisionService::class)->syncUnshippedForUser($user->fresh());

        return redirect()->route('admin.users.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function unlock($id)
    {
        $user = User::findOrFail($id);
        $user->is_blocked = 0;
        $user->strikes = 0;
        $user->save();

        try {
            Mail::to($user->email)
                ->cc(config('mail.to_support', 'atencion@sapius.com.mx'))
                ->send(new AccountUnlockedEmail($user));
        } catch (\Throwable $e) {
            Log::warning("Error enviando AccountUnlockedEmail a {$user->email}: {$e->getMessage()}");
        }

        return redirect()->back()->with('success', 'El usuario ha sido desbloqueado exitosamente.');
    }

    public function clearMac($id)
    {
        $user = User::findOrFail($id);
        $service = app(DeviceLicenseService::class);
        if (! $service->hasTables() && ! Schema::hasColumn('users', 'mac_address')) {
            return redirect()->back()->with('error', 'La base de datos actual no cuenta con las columnas de control MAC.');
        }

        $service->clearAllDevicesByAdmin($user);

        return redirect()->back()->with('success', 'Los dispositivos vinculados han sido desvinculados exitosamente.');
    }

    public function approveMac($id)
    {
        $user = User::findOrFail($id);
        $service = app(DeviceLicenseService::class);
        if (! $service->hasTables() && (! Schema::hasColumn('users', 'mac_address') || ! Schema::hasColumn('users', 'pending_mac_address'))) {
            return redirect()->back()->with('error', 'La base de datos actual no cuenta con las columnas de control MAC.');
        }

        if ($service->approvePendingDeviceByAdmin($user)) {
            return redirect()->back()->with('success', 'Nueva dirección MAC aprobada exitosamente.');
        }

        return redirect()->back()->with('error', 'No hay ninguna solicitud de dispositivo pendiente.');
    }

    public function rejectMac($id)
    {
        $user = User::findOrFail($id);
        $service = app(DeviceLicenseService::class);
        if (! $service->hasTables() && ! Schema::hasColumn('users', 'pending_mac_address')) {
            return redirect()->back()->with('error', 'La base de datos actual no cuenta con las columnas de control MAC.');
        }

        $service->rejectPendingDeviceByAdmin($user);

        return redirect()->back()->with('success', 'Solicitud de dirección MAC rechazada.');
    }

    public function grantDeviceSlot(Request $request, $id)
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:windows,android,bundle'],
            'slots' => ['nullable', 'integer', 'min:1', 'max:2'],
        ]);

        $user = User::findOrFail($id);
        app(DeviceLicenseService::class)->grantExtraSlot(
            $user,
            $validated['platform'],
            (int) ($validated['slots'] ?? 1)
        );

        return redirect()->back()->with('success', 'Cupo de dispositivo adicional otorgado correctamente.');
    }

    public function revokeDevice(Request $request, $id, $deviceId)
    {
        $user = User::findOrFail($id);
        $revoked = app(DeviceLicenseService::class)->revokeDeviceByAdmin(
            $user,
            (int) $deviceId,
            $request->input('reason', 'admin_revoked')
        );

        if (! $revoked) {
            return redirect()->back()->with('error', 'Dispositivo no encontrado para este usuario.');
        }

        return redirect()->back()->with('success', 'Dispositivo revocado correctamente.');
    }

    public function toggleDemoUnlimited(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $service = app(DeviceLicenseService::class);
        $enabled = $request->has('enabled')
            ? $request->boolean('enabled')
            : ! $service->isDemoUnlimited($user);

        $service->setDemoUnlimited($user, $enabled);

        return redirect()->back()->with(
            'success',
            $enabled
                ? 'Cuenta marcada como demo ilimitada para revisión de tiendas.'
                : 'Se desactivó el modo demo ilimitado para esta cuenta.'
        );
    }

    public function search(Request $request)
    {
        $query = $request->input('q');

        if (empty($query)) {
            return response()->json([]);
        }

        $users = User::where('nombre', 'LIKE', "%{$query}%")
            ->orWhere('apellido', 'LIKE', "%{$query}%")
            ->orWhere('email', 'LIKE', "%{$query}%")
            ->limit(10)
            ->get(['id', 'nombre', 'apellido', 'email', 'telefono', 'username']);

        $results = $users->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => trim($user->nombre.' '.$user->apellido) ?: $user->username,
                'email' => $user->email,
                'phone' => $user->telefono ?? '',
            ];
        });

        return response()->json($results);
    }

    public function userPicture($file)
    {
        return $this->servePrivateFile([
            storage_path('app/images/usuarios'),
            storage_path('app/public/images/usuarios'),
        ], $file, false);
    }

    public function documento($file)
    {
        return $this->servePrivateFile([
            storage_path('app/documentos/identificaciones'),
        ], $file, true);
    }

    public function pase($file)
    {
        return $this->servePrivateFile([
            storage_path('app/documentos/pases'),
        ], $file, true);
    }

    private function servePrivateFile(array $directories, string $file, bool $download)
    {
        $safeFilename = basename($file);
        if ($safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
            abort(404);
        }

        foreach ($directories as $dir) {
            $baseDir = realpath($dir);
            if ($baseDir === false) {
                continue;
            }

            $candidatePath = realpath($baseDir.DIRECTORY_SEPARATOR.$safeFilename);
            if (
                $candidatePath !== false
                && is_file($candidatePath)
                && str_starts_with($candidatePath, $baseDir.DIRECTORY_SEPARATOR)
            ) {
                $headers = [
                    'X-Content-Type-Options' => 'nosniff',
                ];

                return $download
                    ? response()->download($candidatePath, $safeFilename, $headers)
                    : response()->file($candidatePath, $headers);
            }
        }

        abort(404);
    }
}
