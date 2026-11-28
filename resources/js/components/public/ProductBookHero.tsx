import { motion } from 'framer-motion';
import React from 'react';
import { BookMockup3D } from '@/components/public/BookMockup3D';
import { PlusGridPattern } from '@/components/public/PlusGridPattern';

export interface ProductBookHeroProps {
    eyebrow?: string;
    titleLine1: string;
    titleLine2: string;
    subtitle?: string;
    actions: React.ReactNode;
    bookSubtitle?: string;
    bookEdition?: string;
    customVisual?: React.ReactNode;
    flushBottom?: boolean;
}

/**
 * Hero compartido con degradado cálido y mockup 3D de Guías y simuladores 2027
 * para las páginas Productos (Canva Page 8) y Grupos y paquetes (Canva Page 9).
 */
export function ProductBookHero({
    eyebrow = 'Curso en línea',
    titleLine1,
    titleLine2,
    subtitle = 'Conoce nuestros programas, cursos y simuladores',
    actions,
    bookSubtitle = 'MATERIAL VIRTUAL\nY FÍSICO',
    bookEdition = '2027',
    customVisual,
    flushBottom = false,
}: ProductBookHeroProps) {
    return (
        <section
            className={`relative overflow-hidden bg-white ${
                flushBottom
                    ? 'pt-14 pb-0 sm:pt-16 lg:pt-18'
                    : 'pt-24 pb-12 sm:pt-28 lg:pt-30 lg:pb-16'
            }`}
        >
            <div
                aria-hidden="true"
                className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_12%_18%,_#FBE3D8_0%,_#FFE9DF_26%,_transparent_56%),radial-gradient(circle_at_84%_58%,_#F7EFEA_0%,_transparent_56%)]"
            />

            {/* Grilla 4x6 navy central superior */}
            <div className="pointer-events-none absolute top-24 left-[43%] hidden opacity-85 lg:top-28 lg:block">
                <PlusGridPattern
                    rows={4}
                    cols={6}
                    color="navy"
                    gap={34}
                    size={9}
                />
            </div>

            {/* Grilla sutil inferior izquierda */}
            <div className="pointer-events-none absolute bottom-5 left-3 hidden opacity-20 sm:left-6 sm:block">
                <PlusGridPattern
                    rows={6}
                    cols={4}
                    color="navy"
                    gap={34}
                    size={8}
                />
            </div>

            {/* Grilla inferior derecha coral */}
            <div className="pointer-events-none absolute right-5 bottom-5 hidden opacity-85 md:block lg:right-8">
                <PlusGridPattern
                    rows={6}
                    cols={4}
                    color="coral"
                    gap={34}
                    size={9}
                />
            </div>

            <div className="relative z-10 mx-auto max-w-[1280px] px-5 sm:px-8 lg:px-10">
                <div
                    className={`grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-8 ${
                        flushBottom ? 'items-end' : 'items-center'
                    }`}
                >
                    <motion.div
                        initial={{ opacity: 0, x: -18 }}
                        whileInView={{ opacity: 1, x: 0 }}
                        viewport={{ once: true }}
                        transition={{ duration: 0.45, ease: 'easeOut' }}
                        className={
                            flushBottom
                                ? 'pt-2 pb-12 lg:col-span-6 lg:self-center lg:pt-0 lg:pb-24 xl:pb-28'
                                : 'lg:col-span-5'
                        }
                    >
                        <p
                            className={`font-normal text-[#101E33] ${
                                flushBottom
                                    ? 'text-xl sm:text-[25px] lg:text-[27px]'
                                    : 'text-lg sm:text-[22px]'
                            }`}
                        >
                            {eyebrow}
                        </p>

                        <h1
                            className={`mt-0.5 font-display text-5xl font-extrabold tracking-tight text-[#101E33] sm:text-6xl ${
                                flushBottom
                                    ? 'leading-[0.96] lg:text-[5.5rem] xl:text-[6.1rem]'
                                    : 'leading-[1.0] lg:text-[4.45rem]'
                            }`}
                        >
                            {titleLine1}
                            <br />
                            {titleLine2}
                        </h1>

                        <p
                            className={`leading-[1.35] font-normal text-[#101E33]/90 ${
                                flushBottom
                                    ? 'mt-5 max-w-[400px] text-lg sm:text-[22px] lg:text-[24px]'
                                    : 'mt-4 max-w-[340px] text-base sm:text-[20px]'
                            }`}
                        >
                            {subtitle}
                        </p>

                        <div
                            className={`mt-8 flex w-full flex-col gap-3.5 ${
                                flushBottom ? 'sm:w-[320px]' : 'sm:w-[290px]'
                            }`}
                        >
                            {actions}
                        </div>
                    </motion.div>

                    <motion.div
                        initial={{ opacity: 0, y: 20 }}
                        whileInView={{ opacity: 1, y: 0 }}
                        viewport={{ once: true }}
                        transition={{ duration: 0.5, delay: 0.08, ease: 'easeOut' }}
                        className={
                            flushBottom
                                ? 'self-end lg:col-span-6'
                                : 'lg:col-span-7'
                        }
                    >
                        {customVisual ?? (
                            <BookMockup3D
                                area="guias_simuladores"
                                subtitle={bookSubtitle}
                                edition={bookEdition}
                            />
                        )}
                    </motion.div>
                </div>
            </div>
        </section>
    );
}

export default ProductBookHero;
