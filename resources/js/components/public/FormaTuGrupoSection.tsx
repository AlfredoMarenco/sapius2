import { motion } from 'framer-motion';
import { MessageCircle, Users } from 'lucide-react';
import React from 'react';
import { WHATSAPP_PHONE } from '@/components/public/PricingCard';

interface GroupTierRow {
    integrantes: string;
    precio: string;
    ahorro: string;
    descuento: string;
    highlighted?: boolean;
}

const GROUP_TIERS: GroupTierRow[] = [
    {
        integrantes: 'Individual en preventa',
        precio: '$5,999',
        ahorro: '$751',
        descuento: '11.13%',
    },
    {
        integrantes: '5 a 9 alumnos',
        precio: '$5,499',
        ahorro: '$1,251',
        descuento: '18.53%',
    },
    {
        integrantes: '10 a 15 alumnos',
        precio: '$5,299',
        ahorro: '$1,451',
        descuento: '21.50%',
    },
    {
        integrantes: '16 a 20 alumnos',
        precio: '$4,999',
        ahorro: '$1,751',
        descuento: '25.94%',
    },
    {
        integrantes: '21 a 25 alumnos',
        precio: '$4,749',
        ahorro: '$2,001',
        descuento: '29.64%',
    },
    {
        integrantes: '26 o más alumnos',
        precio: '$4,499',
        ahorro: '$2,251',
        descuento: '33.35%',
        highlighted: true,
    },
];

export function FormaTuGrupoSection() {
    const whatsappHref = `https://api.whatsapp.com/send?phone=${WHATSAPP_PHONE}&text=${encodeURIComponent(
        'Hola equipo Sapius, quiero formar mi propio grupo para el curso Nutrición Premium 2027. ¿Me ayudan a cotizar según el número de integrantes?',
    )}`;

    return (
        <section
            id="forma-tu-grupo"
            className="relative overflow-hidden border-t border-[#101E33]/8 bg-white py-16 lg:py-22"
        >
            <div className="mx-auto max-w-[1060px] px-5 sm:px-8 lg:px-10">
                <motion.div
                    initial={{ opacity: 0, y: 16 }}
                    whileInView={{ opacity: 1, y: 0 }}
                    viewport={{ once: true, margin: '-50px' }}
                    transition={{ duration: 0.4, ease: 'easeOut' }}
                >
                    <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-[#FF6B52]/40 bg-[#FFF5F2] px-3.5 py-1 text-xs font-bold text-[#FF6B52]">
                                <Users className="h-3.5 w-3.5" />
                                Descuentos grupales 2027
                            </span>
                            <h2 className="mt-3 font-display text-2xl font-extrabold tracking-tight text-[#101E33] sm:text-4xl">
                                Forma tu propio grupo{' '}
                                <span className="text-[#FF6B52]">
                                    | Nutrición Premium
                                </span>
                            </h2>
                            <p className="mt-2 text-sm text-[#101E33]/80 sm:text-base">
                                Todos los precios grupales incluyen el curso
                                Premium completo y sus beneficios.
                            </p>
                        </div>
                    </div>

                    {/* Tabla responsiva */}
                    <div className="mt-8 overflow-x-auto rounded-2xl border border-[#101E33]/12 bg-white shadow-[0_14px_34px_-16px_rgba(16,30,51,0.14)]">
                        <table className="w-full min-w-[560px] border-collapse text-left">
                            <thead>
                                <tr className="bg-[#E8EEF5] text-xs font-extrabold tracking-wide text-[#101E33] uppercase sm:text-[13px]">
                                    <th className="px-5 py-3.5">Integrantes</th>
                                    <th className="px-5 py-3.5">
                                        Precio por alumno
                                    </th>
                                    <th className="px-5 py-3.5">
                                        Ahorro vs. $6,750
                                    </th>
                                    <th className="px-5 py-3.5">Descuento</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[#101E33]/8 text-sm text-[#101E33]">
                                {GROUP_TIERS.map((row) => (
                                    <tr
                                        key={row.integrantes}
                                        className={
                                            row.highlighted
                                                ? 'bg-[#FFF3EE] font-semibold'
                                                : 'odd:bg-white even:bg-[#F8FAFC]'
                                        }
                                    >
                                        <td className="px-5 py-3.5 font-medium">
                                            {row.integrantes}
                                        </td>
                                        <td className="px-5 py-3.5 font-extrabold text-[#101E33]">
                                            {row.precio}
                                        </td>
                                        <td className="px-5 py-3.5 text-[#101E33]/85">
                                            {row.ahorro}
                                        </td>
                                        <td className="px-5 py-3.5 font-semibold text-[#FF6B52]">
                                            {row.descuento}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* Recuadro destacado coral */}
                    <div className="mt-6 rounded-xl border border-[#FF6B52]/65 bg-[#FFF6F3] p-5 text-xs leading-relaxed text-[#101E33]/90 sm:text-[13.5px]">
                        <strong className="font-extrabold text-[#101E33]">
                            ¡Forma tu propio grupo y obtén el curso Premium
                            desde $4,499 por persona!
                        </strong>{' '}
                        El grupo debe ser formado por los propios interesados. No
                        aplica al incorporarse a grupos previamente conformados
                        por Sapius. El precio depende del número de integrantes
                        con inscripción y anticipo confirmados. Apartado de $500
                        por persona. Descuentos no acumulables.
                    </div>

                    {/* Notas al pie */}
                    <div className="mt-4 space-y-2 text-xs leading-relaxed text-[#101E33]/75 sm:text-[13px]">
                        <p>
                            A partir de 26 integrantes, el precio por persona
                            equivale al de preventa del curso asincrónico
                            individual, pero incluye todos los beneficios
                            Premium.
                        </p>
                        <p>
                            Los descuentos grupales son exclusivos del curso
                            Premium de Nutrición. El curso asincrónico conserva
                            únicamente su precio individual de preventa.
                        </p>
                    </div>

                    {/* CTA WhatsApp */}
                    <div className="mt-7 flex justify-center sm:justify-start">
                        <a
                            href={whatsappHref}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center justify-center gap-2.5 rounded-full bg-[#06C156] px-8 py-3.5 text-sm font-bold text-white shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#05A84B] sm:text-base"
                        >
                            <MessageCircle className="h-5 w-5" />
                            Forma tu grupo
                        </a>
                    </div>
                </motion.div>
            </div>
        </section>
    );
}

export default FormaTuGrupoSection;
