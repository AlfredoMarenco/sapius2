import { pdfjs } from 'react-pdf';

if (typeof window !== 'undefined' && !pdfjs.GlobalWorkerOptions.workerSrc) {
    pdfjs.GlobalWorkerOptions.workerSrc = '/js/pdf.worker.min.js?v=6.3.289';
}

export interface ScheduleLessonShape {
    id: number;
    title: string;
    position: number;
    fecha_inicial: string | null;
    fecha_final: string | null;
    hora_inicial: string;
    hora_final: string;
}

export interface ScheduleModuleShape {
    id: number;
    title: string;
    position: number;
    fecha_inicial: string | null;
    fecha_final: string | null;
    hora_inicial: string;
    hora_final: string;
    lessons: ScheduleLessonShape[];
}

export interface SourceCohortEntry {
    lesson_id: number;
    lesson_title: string;
    module_title: string;
    module_index: number;
    lesson_index: number;
    fecha_inicial: string | null;
    fecha_final: string | null;
    hora_inicial: string;
    hora_final: string;
}

export interface SourceCohortSchedule {
    id: number;
    course_id: number;
    course_title: string;
    internal_id: string;
    start_date: string | null;
    end_date: string | null;
    scheduled_lessons_count: number;
    entries: SourceCohortEntry[];
}

export interface ClosingDateConfig {
    globalCloseDateYmd: string;
    splitThemesClose: boolean;
    themesCloseDateYmd: string;
}

export type PdfEntryKind = 'topic' | 'module_simulator' | 'global_simulator' | 'diagnostic';

export interface PdfScheduleEntry {
    index: number;
    dateYmd: string;
    rawDateLabel: string;
    themeText: string;
    activityText: string;
    coreLabel: string;
    kind: PdfEntryKind;
    moduleNumber: number | null;
    isInformational: boolean;
    informationalReason?: string;
}

export interface PdfExtractionResult {
    entries: PdfScheduleEntry[];
    detectedExamDateYmd: string | null;
    totalPages: number;
}

export interface LessonDateProposal {
    lessonId: number;
    lessonTitle: string;
    moduleId: number;
    moduleTitle: string;
    matchedEntryIndex: number | null;
    matchedPdfLabel: string | null;
    openDateYmd: string | null;
    closeDateYmd: string | null;
    confidence: 'high' | 'medium' | 'unmatched';
    score: number;
}

const MONTHS_ES: Record<string, number> = {
    enero: 1,
    ene: 1,
    febrero: 2,
    feb: 2,
    marzo: 3,
    mar: 3,
    abril: 4,
    abr: 4,
    mayo: 5,
    may: 5,
    junio: 6,
    jun: 6,
    julio: 7,
    jul: 7,
    agosto: 8,
    ago: 8,
    septiembre: 9,
    setiembre: 9,
    sep: 9,
    sept: 9,
    octubre: 10,
    oct: 10,
    noviembre: 11,
    nov: 11,
    diciembre: 12,
    dic: 12,
};

const STOPWORDS = new Set([
    'de',
    'del',
    'la',
    'las',
    'el',
    'los',
    'en',
    'y',
    'e',
    'a',
    'para',
    'con',
    'por',
    'un',
    'una',
    'al',
]);

const ACCESSORY_WORDS = new Set([
    'tema',
    'indicadores',
    'calculo',
    'matriz',
    'alimentacion',
    'alimentarios',
    'paciente',
    'ncpt',
    'simulador',
    'digital',
    'examen',
    'global',
    'modulo',
]);

export function normalizeTextForMatch(input: string | null | undefined): string {
    if (!input) return '';
    return input
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[“”"']/g, ' ')
        .replace(/[^a-z0-9\s]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function isSimulatorModuleTitle(moduleTitle: string): boolean {
    return normalizeTextForMatch(moduleTitle).includes('simulador');
}

export function resolveLessonCloseDate(
    moduleTitle: string,
    openDateYmd: string | null,
    closing: ClosingDateConfig,
): string | null {
    const isSim = isSimulatorModuleTitle(moduleTitle);
    let closeYmd =
        closing.splitThemesClose && !isSim && closing.themesCloseDateYmd
            ? closing.themesCloseDateYmd
            : closing.globalCloseDateYmd;

    if (!closeYmd) {
        return null;
    }

    if (openDateYmd && closeYmd < openDateYmd) {
        closeYmd =
            closing.globalCloseDateYmd && closing.globalCloseDateYmd >= openDateYmd
                ? closing.globalCloseDateYmd
                : openDateYmd;
    }

    return closeYmd;
}

function parseSpanishDateFromLine(line: string, fallbackYear: number): { dateYmd: string; label: string } | null {
    const trimmed = line.trim();
    if (!trimmed) return null;

    // 1) "01 de marzo 2027" / "1 de marzo de 2027" / "Lunes 01 de marzo 2027"
    const longMatch = trimmed.match(
        /(?:^|\b)(\d{1,2})\s+de\s+(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)(?:\s+de)?(?:\s+(20\d{2}))?(?:\b|$)/i,
    );
    if (longMatch) {
        const day = Number(longMatch[1]);
        const month = MONTHS_ES[longMatch[2].toLowerCase()];
        const year = longMatch[3] ? Number(longMatch[3]) : fallbackYear;
        if (month && day >= 1 && day <= 31) {
            return {
                dateYmd: `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
                label: longMatch[0].trim(),
            };
        }
    }

    // 2) "01 mar 2027"
    const shortMatch = trimmed.match(
        /(?:^|\b)(\d{1,2})\s+(ene|feb|mar|abr|may|jun|jul|ago|sep|sept|oct|nov|dic)[a-z.]*(?:\s+(20\d{2}))?(?:\b|$)/i,
    );
    if (shortMatch) {
        const day = Number(shortMatch[1]);
        const month = MONTHS_ES[shortMatch[2].toLowerCase()];
        const year = shortMatch[3] ? Number(shortMatch[3]) : fallbackYear;
        if (month && day >= 1 && day <= 31) {
            return {
                dateYmd: `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
                label: shortMatch[0].trim(),
            };
        }
    }

    // 3) "01/03/2027" or "01-03-2027"
    const dmyMatch = trimmed.match(/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](20\d{2})\b/);
    if (dmyMatch) {
        const day = Number(dmyMatch[1]);
        const month = Number(dmyMatch[2]);
        const year = Number(dmyMatch[3]);
        if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
            return {
                dateYmd: `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
                label: dmyMatch[0],
            };
        }
    }

    // 4) "2027-03-01"
    const ymdMatch = trimmed.match(/\b(20\d{2})-(\d{2})-(\d{2})\b/);
    if (ymdMatch) {
        return {
            dateYmd: ymdMatch[0],
            label: ymdMatch[0],
        };
    }

    return null;
}

function isNoiseLine(text: string): boolean {
    const norm = normalizeTextForMatch(text);
    if (!norm) return true;
    if (norm.startsWith('semana ') && norm.length < 15) return true;
    if (norm === 'fecha tema actividad material de apoyo') return true;
    if (norm.includes('fechas tentativas') && norm.includes('pagina')) return true;
    if (norm.startsWith('curso egel') && norm.includes('generacion')) return true;
    return false;
}

function classifyEntry(rawTheme: string, rawActivity: string): {
    coreLabel: string;
    kind: PdfEntryKind;
    moduleNumber: number | null;
    isInformational: boolean;
    informationalReason?: string;
} {
    const themeClean = rawTheme.replace(/\s+/g, ' ').trim();
    const activityClean = rawActivity.replace(/\s+/g, ' ').trim();
    const normTheme = normalizeTextForMatch(themeClean);
    const normAct = normalizeTextForMatch(activityClean);

    if (/\bexamen\s+(egel|exani|ceneval|enarm|nacional|oficial)\b/i.test(normTheme)) {
        return {
            coreLabel: themeClean,
            kind: 'topic',
            moduleNumber: null,
            isInformational: true,
            informationalReason: 'Día del examen oficial',
        };
    }

    if (/^(asesoria|sesion|clase)\s+en\s+vivo\b/i.test(normTheme)) {
        return {
            coreLabel: themeClean,
            kind: 'topic',
            moduleNumber: null,
            isInformational: true,
            informationalReason: 'Asesoría en vivo',
        };
    }

    if (normTheme.includes('repaso en la plataforma') || normAct === 'repaso') {
        return {
            coreLabel: themeClean,
            kind: 'topic',
            moduleNumber: null,
            isInformational: true,
            informationalReason: 'Día de repaso general',
        };
    }

    if (normAct.includes('elige el simulador del dia')) {
        return {
            coreLabel: themeClean,
            kind: 'global_simulator',
            moduleNumber: null,
            isInformational: true,
            informationalReason: 'Práctica libre de simuladores',
        };
    }

    // 1) Simulador de módulo: "-Simulador Módulo 1 · Atención nutricia"
    const modSimMatch = themeClean.match(/Simulador\s+M[oó]dulo\s*(\d+)?\s*[·:\-]?\s*(.+)?/i);
    if (modSimMatch) {
        const modNum = modSimMatch[1] ? Number(modSimMatch[1]) : null;
        const subLabel = (modSimMatch[2] || '')
            .replace(/-\s*Retroalimentaci[oó]n.*$/i, '')
            .trim();
        return {
            coreLabel: subLabel || themeClean,
            kind: 'module_simulator',
            moduleNumber: modNum,
            isInformational: false,
        };
    }

    // 2) Simulador global: "-Examen “Simulador Atención nutricia”"
    if (normAct.includes('simulador global') || /Examen\s+[“"']?Simulador\b/i.test(themeClean)) {
        const quoted = themeClean.match(/[“"']([^”"']+)[”"']/);
        const rawSim = quoted ? quoted[1] : themeClean;
        const cleaned = rawSim.replace(/^Simulador\s+/i, '').trim();
        return {
            coreLabel: cleaned,
            kind: 'global_simulator',
            moduleNumber: null,
            isInformational: false,
        };
    }

    // 3) Examen diagnóstico
    if (normTheme.includes('examen diagnostico')) {
        return {
            coreLabel: 'Examen diagnóstico',
            kind: 'diagnostic',
            moduleNumber: null,
            isInformational: false,
        };
    }

    // 4) Tema estándar: -Tema: “...”
    const quotedMatch = themeClean.match(/Tema\s*:\s*[“"']([^”"']+)[”"']/i) || themeClean.match(/[“"']([^”"']+)[”"']/);
    if (quotedMatch) {
        return {
            coreLabel: quotedMatch[1].trim(),
            kind: 'topic',
            moduleNumber: null,
            isInformational: false,
        };
    }

    const fallback = themeClean
        .replace(/-\s*Video de bienvenida/gi, '')
        .replace(/-\s*Examen/gi, '')
        .replace(/-\s*Retroalimentaci[oó]n/gi, '')
        .replace(/-\s*Cuadernillo/gi, '')
        .trim();

    return {
        coreLabel: fallback || themeClean,
        kind: 'topic',
        moduleNumber: null,
        isInformational: false,
    };
}

/**
 * Lee un PDF de Cronograma en el navegador usando pdfjs-dist y extrae las filas (Fecha + Tema).
 */
export async function extractScheduleEntriesFromPdf(
    file: File,
    fallbackYear = new Date().getFullYear(),
): Promise<PdfExtractionResult> {
    const buffer = await file.arrayBuffer();
    const doc = await pdfjs.getDocument({ data: buffer }).promise;
    const entries: PdfScheduleEntry[] = [];
    let detectedExamDateYmd: string | null = null;

    for (let pageNum = 1; pageNum <= doc.numPages; pageNum++) {
        const page = await doc.getPage(pageNum);
        const content = await page.getTextContent();

        interface PositionedItem {
            str: string;
            x: number;
            y: number;
        }

        const positioned: PositionedItem[] = [];
        for (const rawItem of content.items) {
            if ('str' in rawItem && 'transform' in rawItem) {
                const text = String(rawItem.str ?? '').trim();
                if (!text) continue;
                positioned.push({
                    str: text,
                    x: Number(rawItem.transform[4] ?? 0),
                    y: Number(rawItem.transform[5] ?? 0),
                });
            }
        }

        // Agrupar en líneas visuales por coordenada Y (arriba -> abajo)
        positioned.sort((a, b) => b.y - a.y || a.x - b.x);
        const lines: { y: number; items: PositionedItem[] }[] = [];
        for (const item of positioned) {
            const existing = lines.find((l) => Math.abs(l.y - item.y) <= 4.5);
            if (existing) {
                existing.items.push(item);
            } else {
                lines.push({ y: item.y, items: [item] });
            }
        }

        for (const l of lines) {
            l.items.sort((a, b) => a.x - b.x);
        }

        // Detectar umbrales de columnas si existe encabezado "Fecha | Tema | Actividad | Material"
        let temaX = 110;
        let actX = 320;
        let matX = 540;
        for (const l of lines) {
            const joined = normalizeTextForMatch(l.items.map((i) => i.str).join(' '));
            if (joined.includes('fecha') && joined.includes('tema')) {
                const tItem = l.items.find((i) => normalizeTextForMatch(i.str) === 'tema');
                const aItem = l.items.find((i) => normalizeTextForMatch(i.str) === 'actividad');
                const mItem = l.items.find((i) => normalizeTextForMatch(i.str).startsWith('material'));
                if (tItem) temaX = tItem.x - 10;
                if (aItem) actX = aItem.x - 10;
                if (mItem) matX = mItem.x - 10;
                break;
            }
        }

        let currentBlock: {
            dateYmd: string;
            rawDateLabel: string;
            themeParts: string[];
            activityParts: string[];
        } | null = null;

        const flushBlock = () => {
            if (!currentBlock) return;
            const themeText = currentBlock.themeParts.join(' ').replace(/\s+/g, ' ').trim();
            const activityText = currentBlock.activityParts.join(' ').replace(/\s+/g, ' ').trim();
            if (!themeText && !activityText) {
                currentBlock = null;
                return;
            }

            const meta = classifyEntry(themeText, activityText);
            if (meta.informationalReason === 'Día del examen oficial') {
                detectedExamDateYmd = currentBlock.dateYmd;
            }

            entries.push({
                index: entries.length,
                dateYmd: currentBlock.dateYmd,
                rawDateLabel: currentBlock.rawDateLabel,
                themeText,
                activityText,
                coreLabel: meta.coreLabel,
                kind: meta.kind,
                moduleNumber: meta.moduleNumber,
                isInformational: meta.isInformational,
                informationalReason: meta.informationalReason,
            });
            currentBlock = null;
        };

        for (const l of lines) {
            const fullLine = l.items.map((i) => i.str).join(' ').trim();
            if (isNoiseLine(fullLine)) continue;

            const dateItems = l.items.filter((i) => i.x < temaX).map((i) => i.str).join(' ');
            const themeItems = l.items.filter((i) => i.x >= temaX && i.x < actX).map((i) => i.str).join(' ');
            const actItems = l.items.filter((i) => i.x >= actX && i.x < matX).map((i) => i.str).join(' ');

            const parsedDate = parseSpanishDateFromLine(dateItems || fullLine, fallbackYear);
            if (parsedDate) {
                flushBlock();
                currentBlock = {
                    dateYmd: parsedDate.dateYmd,
                    rawDateLabel: parsedDate.label,
                    themeParts: themeItems ? [themeItems] : [],
                    activityParts: actItems ? [actItems] : [],
                };
            } else if (currentBlock) {
                if (themeItems) currentBlock.themeParts.push(themeItems);
                if (actItems) currentBlock.activityParts.push(actItems);
            }
        }

        flushBlock();
    }

    return {
        entries,
        detectedExamDateYmd,
        totalPages: doc.numPages,
    };
}

function levenshtein(a: string, b: string): number {
    const m = a.length;
    const n = b.length;
    if (m === 0) return n;
    if (n === 0) return m;
    const dp: number[] = Array.from({ length: n + 1 }, (_, j) => j);
    for (let i = 1; i <= m; i++) {
        let prev = dp[0];
        dp[0] = i;
        for (let j = 1; j <= n; j++) {
            const tmp = dp[j];
            dp[j] = a[i - 1] === b[j - 1] ? prev : 1 + Math.min(prev, dp[j], dp[j - 1]);
            prev = tmp;
        }
    }
    return dp[n];
}

function tokenize(text: string, stripAccessory = false): string[] {
    return normalizeTextForMatch(text)
        .split(' ')
        .filter((t) => t.length > 0 && !STOPWORDS.has(t) && (!stripAccessory || !ACCESSORY_WORDS.has(t)));
}

function tokenMatchScore(a: string, b: string): number {
    if (a === b) return 1.0;
    if (a.length >= 4 && b.length >= 4) {
        const dist = levenshtein(a, b);
        if (dist <= 1 || (Math.min(a.length, b.length) >= 6 && dist <= 2)) {
            return 0.9;
        }
        if ((a.startsWith(b) && b.length >= 5) || (b.startsWith(a) && a.length >= 5)) {
            return 0.85;
        }
    }
    return 0;
}

function computeTitleSimilarity(pdfLabel: string, lessonTitle: string): number {
    const normPdf = normalizeTextForMatch(pdfLabel);
    const normLes = normalizeTextForMatch(lessonTitle);
    if (!normPdf || !normLes) return 0;
    if (normPdf === normLes) return 1.0;

    const pdfCore = tokenize(pdfLabel, true);
    const lesCore = tokenize(lessonTitle, true);
    if (pdfCore.length === 0 || lesCore.length === 0) {
        const pdfAll = tokenize(pdfLabel, false);
        const lesAll = tokenize(lessonTitle, false);
        if (pdfAll.join(' ') === lesAll.join(' ')) return 0.95;
        return 0;
    }

    if (pdfCore.join(' ') === lesCore.join(' ')) {
        return 0.96;
    }

    let matchedPdf = 0;
    for (const pt of pdfCore) {
        let best = 0;
        for (const lt of lesCore) {
            best = Math.max(best, tokenMatchScore(pt, lt));
        }
        matchedPdf += best;
    }

    let matchedLes = 0;
    for (const lt of lesCore) {
        let best = 0;
        for (const pt of pdfCore) {
            best = Math.max(best, tokenMatchScore(lt, pt));
        }
        matchedLes += best;
    }

    const precision = matchedPdf / pdfCore.length;
    const recall = matchedLes / lesCore.length;
    if (precision === 0 || recall === 0) return 0;

    return (2 * precision * recall) / (precision + recall);
}

/**
 * Empareja las entradas extraídas del PDF con las clases existentes del curso SIN tocar ningún título.
 */
export function matchPdfEntriesToModules(
    entries: PdfScheduleEntry[],
    modules: ScheduleModuleShape[],
    closing: ClosingDateConfig,
): LessonDateProposal[] {
    const activeEntries = entries.filter((e) => !e.isInformational);

    interface FlatLesson {
        moduleIndex: number;
        moduleId: number;
        moduleTitle: string;
        lessonId: number;
        lessonTitle: string;
        existingOpen: string | null;
        existingClose: string | null;
    }

    const flatLessons: FlatLesson[] = [];
    modules.forEach((mod, mIdx) => {
        mod.lessons.forEach((les) => {
            flatLessons.push({
                moduleIndex: mIdx,
                moduleId: mod.id,
                moduleTitle: mod.title,
                lessonId: les.id,
                lessonTitle: les.title,
                existingOpen: les.fecha_inicial,
                existingClose: les.fecha_final,
            });
        });
    });

    interface CandidatePair {
        entryIdx: number;
        lessonIdx: number;
        score: number;
    }

    const pairs: CandidatePair[] = [];

    activeEntries.forEach((entry, eIdx) => {
        flatLessons.forEach((les, lIdx) => {
            const lesNorm = normalizeTextForMatch(les.lessonTitle);
            const modIsSimGlobal = isSimulatorModuleTitle(les.moduleTitle);
            const lesIsSim = lesNorm.includes('simulador');

            let score = computeTitleSimilarity(entry.coreLabel, les.lessonTitle);

            if (entry.kind === 'diagnostic') {
                score = lesNorm.includes('diagnostico') ? 1.0 : 0;
            } else if (entry.kind === 'global_simulator') {
                if (modIsSimGlobal) {
                    score += 0.35;
                } else {
                    score -= 0.4;
                }
            } else if (entry.kind === 'module_simulator') {
                if (lesIsSim) {
                    score += 0.25;
                    if (entry.moduleNumber !== null && entry.moduleNumber - 1 === les.moduleIndex) {
                        score += 0.2;
                    }
                } else {
                    // Nunca pisar una clase teórica con una fila de "Simulador Módulo X"
                    score = 0;
                }
            } else {
                // Tema teórico normal
                if (modIsSimGlobal || lesIsSim) {
                    score -= 0.45;
                }
            }

            if (score >= 0.45) {
                pairs.push({ entryIdx: eIdx, lessonIdx: lIdx, score });
            }
        });
    });

    pairs.sort((a, b) => b.score - a.score);

    const usedEntries = new Set<number>();
    const assignedByLesson = new Map<number, { entry: PdfScheduleEntry; score: number }>();

    for (const p of pairs) {
        if (usedEntries.has(p.entryIdx) || assignedByLesson.has(p.lessonIdx)) {
            continue;
        }
        usedEntries.add(p.entryIdx);
        assignedByLesson.set(p.lessonIdx, {
            entry: activeEntries[p.entryIdx],
            score: Math.min(1, p.score),
        });
    }

    return flatLessons.map((les, lIdx) => {
        const hit = assignedByLesson.get(lIdx);
        if (!hit) {
            return {
                lessonId: les.lessonId,
                lessonTitle: les.lessonTitle,
                moduleId: les.moduleId,
                moduleTitle: les.moduleTitle,
                matchedEntryIndex: null,
                matchedPdfLabel: null,
                openDateYmd: les.existingOpen,
                closeDateYmd: les.existingClose,
                confidence: 'unmatched',
                score: 0,
            };
        }

        const openYmd = hit.entry.dateYmd;
        const closeYmd = resolveLessonCloseDate(les.moduleTitle, openYmd, closing);

        return {
            lessonId: les.lessonId,
            lessonTitle: les.lessonTitle,
            moduleId: les.moduleId,
            moduleTitle: les.moduleTitle,
            matchedEntryIndex: hit.entry.index,
            matchedPdfLabel: `${hit.entry.rawDateLabel} · ${hit.entry.coreLabel}`,
            openDateYmd: openYmd,
            closeDateYmd: closeYmd,
            confidence: hit.score >= 0.72 ? 'high' : 'medium',
            score: hit.score,
        };
    });
}

function addDaysYmd(ymd: string, days: number): string {
    const [y, m, d] = ymd.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + days));
    return `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}-${String(dt.getUTCDate()).padStart(2, '0')}`;
}

function getWeekdayYmd(ymd: string): number {
    const [y, m, d] = ymd.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d)).getUTCDay(); // 0=Dom..6=Sáb
}

/**
 * Genera fechas secuenciales (ej. 1 clase por día) para cohortes sin PDF.
 */
export function generateSequentialDatesForModules(
    modules: ScheduleModuleShape[],
    options: {
        startDateYmd: string;
        stepDays: number;
        activeWeekdays: number[];
        closing: ClosingDateConfig;
    },
): LessonDateProposal[] {
    const proposals: LessonDateProposal[] = [];
    const allowedDays = options.activeWeekdays.length > 0 ? options.activeWeekdays : [0, 1, 2, 3, 4, 5, 6];
    let cursor = options.startDateYmd;

    const moveToNextAllowed = (ymd: string): string => {
        let current = ymd;
        for (let guard = 0; guard < 14; guard++) {
            if (allowedDays.includes(getWeekdayYmd(current))) {
                return current;
            }
            current = addDaysYmd(current, 1);
        }
        return current;
    };

    let isFirst = true;

    for (const mod of modules) {
        for (const les of mod.lessons) {
            if (isFirst) {
                cursor = moveToNextAllowed(cursor);
                isFirst = false;
            } else {
                cursor = moveToNextAllowed(addDaysYmd(cursor, Math.max(1, options.stepDays)));
            }

            const closeYmd = resolveLessonCloseDate(mod.title, cursor, options.closing);
            proposals.push({
                lessonId: les.id,
                lessonTitle: les.title,
                moduleId: mod.id,
                moduleTitle: mod.title,
                matchedEntryIndex: null,
                matchedPdfLabel: null,
                openDateYmd: cursor,
                closeDateYmd: closeYmd,
                confidence: 'high',
                score: 1,
            });
        }
    }

    return proposals;
}

/**
 * Mapea las fechas de una cohorte origen ya programada hacia las clases del curso actual
 * por coincidencia de título/módulo (sin alterar títulos).
 */
export function mapDatesFromSourceCohort(
    sourceEntries: SourceCohortEntry[],
    targetModules: ScheduleModuleShape[],
): LessonDateProposal[] {
    const proposals: LessonDateProposal[] = [];

    targetModules.forEach((mod, mIdx) => {
        const modNorm = normalizeTextForMatch(mod.title);
        mod.lessons.forEach((les, lIdx) => {
            const lesNorm = normalizeTextForMatch(les.title);

            // 1) Exact match by lesson title + module title
            let match = sourceEntries.find(
                (e) =>
                    normalizeTextForMatch(e.lesson_title) === lesNorm &&
                    normalizeTextForMatch(e.module_title) === modNorm,
            );

            // 2) Exact match by lesson title
            if (!match) {
                match = sourceEntries.find((e) => normalizeTextForMatch(e.lesson_title) === lesNorm);
            }

            // 3) Same position within same module index if titles are similar
            if (!match) {
                const posCandidate = sourceEntries.find(
                    (e) => e.module_index === mIdx && e.lesson_index === lIdx,
                );
                if (posCandidate && computeTitleSimilarity(posCandidate.lesson_title, les.title) >= 0.55) {
                    match = posCandidate;
                }
            }

            if (match && (match.fecha_inicial || match.fecha_final)) {
                proposals.push({
                    lessonId: les.id,
                    lessonTitle: les.title,
                    moduleId: mod.id,
                    moduleTitle: mod.title,
                    matchedEntryIndex: null,
                    matchedPdfLabel: `${match.module_title} · ${match.lesson_title}`,
                    openDateYmd: match.fecha_inicial,
                    closeDateYmd: match.fecha_final,
                    confidence: 'high',
                    score: 1,
                });
            } else {
                proposals.push({
                    lessonId: les.id,
                    lessonTitle: les.title,
                    moduleId: mod.id,
                    moduleTitle: mod.title,
                    matchedEntryIndex: null,
                    matchedPdfLabel: null,
                    openDateYmd: les.fecha_inicial,
                    closeDateYmd: les.fecha_final,
                    confidence: 'unmatched',
                    score: 0,
                });
            }
        });
    });

    return proposals;
}

/**
 * Recalcula la fecha_inicial (mínima) y fecha_final (máxima) de cada módulo padre
 * a partir de sus clases hijas.
 */
export function recalculateParentModuleDates(modules: ScheduleModuleShape[]): ScheduleModuleShape[] {
    return modules.map((mod) => {
        const opens = mod.lessons
            .map((l) => l.fecha_inicial)
            .filter((d): d is string => Boolean(d && /^\d{4}-\d{2}-\d{2}$/.test(d)))
            .sort();
        const closes = mod.lessons
            .map((l) => l.fecha_final)
            .filter((d): d is string => Boolean(d && /^\d{4}-\d{2}-\d{2}$/.test(d)))
            .sort();

        return {
            ...mod,
            fecha_inicial: opens.length > 0 ? opens[0] : mod.fecha_inicial,
            fecha_final: closes.length > 0 ? closes[closes.length - 1] : mod.fecha_final,
            hora_inicial: mod.hora_inicial || '00:00',
            hora_final: mod.hora_final || '23:59',
        };
    });
}
