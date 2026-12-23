import { ArrowRight, Sparkles } from 'lucide-react';
import React from 'react';

export interface PresaleBannerProps {
    title?: string;
    subtitle?: string;
    targetHref: string;
    buttonLabel?: string;
}

export function PresaleBanner({
    title = 'Asegura tu lugar hoy con precios de preventa 2027',
    subtitle = 'Aprovecha descuentos exclusivos hasta el 31 de enero de 2027 en cursos, guías digitales y simuladores EGEL Plus.',
    targetHref,
    buttonLabel = 'Comprar tu preventa',
}: PresaleBannerProps) {
    const handleClick = (e: React.MouseEvent<HTMLAnchorElement>) => {
        if (targetHref.startsWith('#') && typeof document !== 'undefined') {
            const target = document.getElementById(targetHref.slice(1));
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
    };

    return (
        <section className="relative overflow-hidden border-t border-[#101E33]/8 bg-white py-14 lg:py-16">
            <div className="mx-auto max-w-[1280px] px-5 sm:px-8 lg:px-10">
                <div className="relative overflow-hidden rounded-[28px] border border-[#FF6B52]/40 bg-[radial-gradient(circle_at_12%_20%,_#FFE5DC_0%,_#FFF7F4_45%,_#EDF4FF_100%)] p-8 shadow-[0_18px_40px_-16px_rgba(16,30,51,0.14)] sm:p-10 lg:px-12 lg:py-11">
                    <div className="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-center">
                        <div className="max-w-2xl">
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-[#FF6B52]/45 bg-white/90 px-3.5 py-1 text-xs font-extrabold text-[#FF6B52]">
                                <Sparkles className="h-3.5 w-3.5" />
                                Preventa 2027 · Hasta el 31 de enero
                            </span>
                            <h2 className="mt-3 font-display text-2xl leading-[1.12] font-extrabold tracking-tight text-[#101E33] sm:text-3xl lg:text-[2.15rem]">
                                {title}
                            </h2>
                            <p className="mt-2 text-sm leading-relaxed text-[#101E33]/80 sm:text-base">
                                {subtitle}
                            </p>
                        </div>

                        <div className="shrink-0">
                            <a
                                href={targetHref}
                                onClick={handleClick}
                                className="inline-flex items-center justify-center gap-2 rounded-full bg-[#FF6B52] px-8 py-4 text-base font-bold text-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#F0563C]"
                            >
                                {buttonLabel}
                                <ArrowRight className="h-4 w-4" />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

export default PresaleBanner;
