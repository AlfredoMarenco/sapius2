import { ChevronLeft, ChevronRight, HelpCircle, X } from 'lucide-react';
import { useCallback, useEffect, useLayoutEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/ui/button';

export interface TourStep {
    selector?: string;
    title: string;
    description: string;
    placement?: 'top' | 'bottom' | 'left' | 'right';
}

interface GuidedTourProps {
    storageKey: string;
    steps: TourStep[];
    autoStart?: boolean;
    buttonLabel?: string;
    buttonClassName?: string;
    variant?: 'pill' | 'outline' | 'ghost';
}

interface RectState {
    top: number;
    left: number;
    width: number;
    height: number;
}

const PADDING = 8;

function isElementVisible(el: Element): boolean {
    const htmlEl = el as HTMLElement;
    const rect = htmlEl.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) {
        return false;
    }
    const style = window.getComputedStyle(htmlEl);
    return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
}

export function GuidedTour({
    storageKey,
    steps,
    autoStart = true,
    buttonLabel = 'Ver Tutorial',
    buttonClassName = '',
    variant = 'pill',
}: GuidedTourProps) {
    const [active, setActive] = useState(false);
    const [activeSteps, setActiveSteps] = useState<TourStep[]>([]);
    const [stepIndex, setStepIndex] = useState(0);
    const [targetRect, setTargetRect] = useState<RectState | null>(null);
    const [viewport, setViewport] = useState({ width: 1280, height: 720 });

    const finishTour = useCallback(() => {
        setActive(false);
        setTargetRect(null);
        try {
            window.localStorage.setItem(storageKey, '1');
        } catch {
            // Ignore storage errors (private browsing, etc.)
        }
    }, [storageKey]);

    const launchTour = useCallback(() => {
        if (typeof window === 'undefined' || typeof document === 'undefined') {
            return;
        }
        const resolved = steps.filter((step) => {
            if (!step.selector) {
                return true;
            }
            const el = document.querySelector(step.selector);
            return el !== null && isElementVisible(el);
        });
        if (resolved.length === 0) {
            return;
        }
        setActiveSteps(resolved);
        setStepIndex(0);
        setViewport({ width: window.innerWidth, height: window.innerHeight });
        setActive(true);
    }, [steps]);

    useEffect(() => {
        if (!autoStart || typeof window === 'undefined') {
            return;
        }
        try {
            if (window.localStorage.getItem(storageKey) === '1') {
                return;
            }
        } catch {
            return;
        }

        const timer = window.setTimeout(() => {
            launchTour();
        }, 650);

        return () => window.clearTimeout(timer);
    }, [autoStart, storageKey, launchTour]);

    const currentStep = activeSteps[stepIndex];

    const measureTarget = useCallback(() => {
        if (!active || !currentStep) {
            setTargetRect(null);
            return;
        }
        setViewport({ width: window.innerWidth, height: window.innerHeight });
        if (!currentStep.selector) {
            setTargetRect(null);
            return;
        }
        const el = document.querySelector(currentStep.selector);
        if (!el || !isElementVisible(el)) {
            setTargetRect(null);
            return;
        }
        const rect = el.getBoundingClientRect();
        setTargetRect({
            top: Math.max(0, rect.top - PADDING),
            left: Math.max(0, rect.left - PADDING),
            width: Math.min(window.innerWidth, rect.width + PADDING * 2),
            height: Math.min(window.innerHeight, rect.height + PADDING * 2),
        });
    }, [active, currentStep]);

    useLayoutEffect(() => {
        if (!active || !currentStep) {
            return;
        }
        if (currentStep.selector) {
            const el = document.querySelector(currentStep.selector);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
            }
        }
        const raf = window.requestAnimationFrame(measureTarget);
        const timer = window.setTimeout(measureTarget, 260);
        window.addEventListener('resize', measureTarget);
        window.addEventListener('scroll', measureTarget, true);

        return () => {
            window.cancelAnimationFrame(raf);
            window.clearTimeout(timer);
            window.removeEventListener('resize', measureTarget);
            window.removeEventListener('scroll', measureTarget, true);
        };
    }, [active, currentStep, measureTarget]);

    useEffect(() => {
        if (!active) {
            return;
        }
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                finishTour();
            } else if (e.key === 'ArrowRight' || e.key === 'Enter') {
                e.preventDefault();
                if (stepIndex >= activeSteps.length - 1) {
                    finishTour();
                } else {
                    setStepIndex((idx) => idx + 1);
                }
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                setStepIndex((idx) => Math.max(0, idx - 1));
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [active, stepIndex, activeSteps.length, finishTour]);

    const buttonStyles =
        variant === 'pill'
            ? 'inline-flex items-center gap-1.5 rounded-full border border-white/25 bg-white/15 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs backdrop-blur-sm transition hover:bg-white/25 cursor-pointer'
            : variant === 'outline'
              ? 'inline-flex items-center gap-1.5 rounded-full border border-[#101E33]/20 bg-white px-3.5 py-1.5 text-xs font-semibold text-[#101E33] shadow-xs transition hover:border-[#FF6B52] hover:text-[#FF6B52] dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-100 cursor-pointer'
              : 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground cursor-pointer';

    const popoverWidth = Math.min(360, viewport.width - 32);
    let popoverStyle: React.CSSProperties = {
        position: 'fixed',
        top: '50%',
        left: '50%',
        transform: 'translate(-50%, -50%)',
        width: popoverWidth,
    };

    if (targetRect && currentStep?.selector) {
        const gap = 14;
        const estHeight = 200;
        const placement = currentStep.placement || 'bottom';
        let top = targetRect.top + targetRect.height + gap;
        let left = targetRect.left + targetRect.width / 2 - popoverWidth / 2;

        if (placement === 'top' || (top + estHeight > viewport.height - 16 && targetRect.top - estHeight - gap > 16)) {
            top = Math.max(16, targetRect.top - estHeight - gap);
        } else if (placement === 'right' && targetRect.left + targetRect.width + gap + popoverWidth < viewport.width - 16) {
            left = targetRect.left + targetRect.width + gap;
            top = Math.max(16, Math.min(targetRect.top, viewport.height - estHeight - 16));
        } else if (placement === 'left' && targetRect.left - gap - popoverWidth > 16) {
            left = targetRect.left - gap - popoverWidth;
            top = Math.max(16, Math.min(targetRect.top, viewport.height - estHeight - 16));
        } else if (top + estHeight > viewport.height - 16) {
            top = Math.max(16, viewport.height - estHeight - 16);
        }

        left = Math.max(16, Math.min(left, viewport.width - popoverWidth - 16));
        popoverStyle = {
            position: 'fixed',
            top,
            left,
            width: popoverWidth,
        };
    }

    return (
        <>
            <button
                type="button"
                onClick={launchTour}
                className={`${buttonStyles} ${buttonClassName}`.trim()}
            >
                <HelpCircle className="h-3.5 w-3.5 shrink-0" />
                <span>{buttonLabel}</span>
            </button>

            {active &&
                currentStep &&
                typeof document !== 'undefined' &&
                createPortal(
                    <div
                        data-anticheat-allow-input="true"
                        className="fixed inset-0 z-[9999]"
                        role="dialog"
                        aria-modal="true"
                        aria-label={currentStep.title}
                    >
                        {targetRect ? (
                            <>
                                <div
                                    className="fixed inset-0 bg-transparent"
                                    onClick={finishTour}
                                />
                                <div
                                    className="pointer-events-none fixed rounded-xl ring-2 ring-[#FF6B52] transition-all duration-200"
                                    style={{
                                        top: targetRect.top,
                                        left: targetRect.left,
                                        width: targetRect.width,
                                        height: targetRect.height,
                                        boxShadow: '0 0 0 9999px rgba(16, 30, 51, 0.72)',
                                    }}
                                />
                            </>
                        ) : (
                            <div
                                className="fixed inset-0 bg-[#101E33]/72 backdrop-blur-[1px]"
                                onClick={finishTour}
                            />
                        )}

                        <div
                            style={popoverStyle}
                            className="z-[10000] rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <span className="inline-block rounded-full bg-[#FF6B52]/12 px-2.5 py-0.5 text-[11px] font-bold text-[#FF6B52]">
                                        Paso {stepIndex + 1} de {activeSteps.length}
                                    </span>
                                    <h3 className="mt-1.5 text-base font-bold leading-snug">
                                        {currentStep.title}
                                    </h3>
                                </div>
                                <button
                                    type="button"
                                    onClick={finishTour}
                                    aria-label="Cerrar tutorial"
                                    className="rounded-full p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 cursor-pointer"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>

                            <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                {currentStep.description}
                            </p>

                            <div className="mt-4 flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    onClick={finishTour}
                                    className="text-xs font-medium text-slate-400 transition hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer"
                                >
                                    Omitir
                                </button>
                                <div className="flex items-center gap-2">
                                    {stepIndex > 0 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setStepIndex((idx) => Math.max(0, idx - 1))}
                                        >
                                            <ChevronLeft className="mr-0.5 h-3.5 w-3.5" />
                                            Anterior
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="bg-[#FF6B52] text-white hover:bg-[#e55a42]"
                                        onClick={() => {
                                            if (stepIndex >= activeSteps.length - 1) {
                                                finishTour();
                                            } else {
                                                setStepIndex((idx) => idx + 1);
                                            }
                                        }}
                                    >
                                        {stepIndex >= activeSteps.length - 1 ? (
                                            '¡Entendido!'
                                        ) : (
                                            <>
                                                Siguiente
                                                <ChevronRight className="ml-0.5 h-3.5 w-3.5" />
                                            </>
                                        )}
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )}
        </>
    );
}
