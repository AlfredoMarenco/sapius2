<?php

namespace App\Console\Commands;

use App\Support\LessonTitleFormatter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Normaliza los títulos existentes en `lecciones.titulo` a formato oración (Sentence case).
 */
class NormalizeLessonTitles extends Command
{
    protected $signature = 'lessons:normalize-titles {--dry-run : Muestra los cambios sin escribir en la base de datos}';

    protected $description = 'Normaliza los títulos de módulos, lecciones y clases en la tabla lecciones a formato oración.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $totalReviewed = 0;
        $totalUpdated = 0;

        DB::table('lecciones')
            ->select('id', 'titulo')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($dryRun, &$totalReviewed, &$totalUpdated) {
                foreach ($rows as $row) {
                    $totalReviewed++;
                    if ($row->titulo === null || trim($row->titulo) === '') {
                        continue;
                    }

                    $formatted = LessonTitleFormatter::format($row->titulo);
                    if ($formatted !== $row->titulo) {
                        $totalUpdated++;
                        if ($dryRun) {
                            $this->line("[DRY-RUN] #{$row->id}: \"{$row->titulo}\" -> \"{$formatted}\"");
                        } else {
                            DB::table('lecciones')
                                ->where('id', $row->id)
                                ->update(['titulo' => $formatted]);
                        }
                    }
                }
            });

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Registros revisados: {$totalReviewed}. Títulos normalizados: {$totalUpdated}.");

        return self::SUCCESS;
    }
}
