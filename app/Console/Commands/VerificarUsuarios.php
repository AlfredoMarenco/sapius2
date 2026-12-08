<?php

namespace App\Console\Commands;

use App\Mail\RecordatorioDatosEmail;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class VerificarUsuarios extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'usuarios:verificar';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verifica usuarios sin documentos y envía recordatorios';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Iniciando verificación de usuarios sin documentación...');

        // Usuarios activos registrados a partir del año actual, con inscripción vigente,
        // que no han subido documento de identidad o pase de ingreso
        $usuarios = User::query()
            ->whereYear('created_at', '>=', date('Y'))
            ->where('activo', 'si')
            ->where('is_blocked', false)
            ->where(function ($q) {
                $q->whereNull('documento_identificacion')
                    ->orWhere('documento_identificacion', '')
                    ->orWhereNull('pase_ingreso')
                    ->orWhere('pase_ingreso', '');
            })
            ->whereHas('enrollments', function ($enrollmentQuery) {
                $enrollmentQuery->whereHas('scheduledCourse', function ($courseQuery) {
                    $courseQuery->where('activo', 'si')
                        ->where('fecha_fin', '>=', now()->startOfDay());
                });
            })
            ->get();

        $count = $usuarios->count();
        $this->info("Se encontraron {$count} usuarios con documentos pendientes.");

        foreach ($usuarios as $user) {
            $email = trim((string) $user->email);
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->warn("Usuario ID {$user->id} sin correo válido ({$email}). Omitiendo.");

                continue;
            }

            try {
                Mail::to($email)->queue(new RecordatorioDatosEmail($user));
                $this->info("Recordatorio encolado para: {$email}");
            } catch (\Exception $e) {
                $this->error("Error al encolar recordatorio para {$email}: ".$e->getMessage());
                Log::error("Error en recordatorio de documentos para {$user->id}: ".$e->getMessage());
            }
        }

        $this->info('Proceso de verificación finalizado.');

        return Command::SUCCESS;
    }
}
