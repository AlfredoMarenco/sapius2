import React from 'react';
import { WHATSAPP_PHONE } from '@/components/public/PricingCard';

export type PresaleFinePrintVariant =
    | 'nutricion-cursos'
    | 'medicina-cursos'
    | 'guias-nutricion'
    | 'guias-medicina'
    | 'simuladores-nutricion'
    | 'simuladores-medicina';

export interface PresaleFinePrintProps {
    variant: PresaleFinePrintVariant;
    className?: string;
}

export function PresaleFinePrint({
    variant,
    className = '',
}: PresaleFinePrintProps) {
    const isCursos =
        variant === 'nutricion-cursos' || variant === 'medicina-cursos';
    const isMedicina =
        variant === 'medicina-cursos' ||
        variant === 'guias-medicina' ||
        variant === 'simuladores-medicina';

    return (
        <div
            className={`mt-10 rounded-2xl border border-[#101E33]/10 bg-[#F8FAFC] p-5 text-xs leading-relaxed text-[#101E33]/75 ${className}`.trim()}
        >
            <div className="space-y-2">
                <p>
                    <strong className="font-bold text-[#101E33]">
                        Vigencia de la promoción:
                    </strong>{' '}
                    Hasta el 31 de enero de 2027 inclusive. Todos los precios
                    están expresados en MXN.
                </p>

                <p>
                    <strong className="font-bold text-[#101E33]">
                        Compra anticipada y acceso:
                    </strong>{' '}
                    {isMedicina
                        ? 'Todos los simuladores de Medicina se habilitan el 1 de febrero de 2027. La guía digital de Medicina estará disponible a mediados de marzo de 2027 (actualizada para exámenes de junio a diciembre; no disponible a tiempo para el examen de marzo). En paquetes, cada componente se habilita en su fecha.'
                        : 'La guía digital de Nutrición y los cursos asincrónico y Premium (primera generación) se habilitan el 11 de enero de 2027. Todos los simuladores se habilitan el 1 de febrero de 2027. En paquetes, cada componente se habilita en su fecha.'}
                </p>

                <p>
                    <strong className="font-bold text-[#101E33]">
                        *Garantía Sapius:
                    </strong>{' '}
                    Aplicable en el Curso Completo Premium al cumplir los
                    requisitos académicos y las condiciones establecidas en el
                    reglamento del curso. Puedes{' '}
                    <a
                        href={`https://api.whatsapp.com/send?phone=${WHATSAPP_PHONE}&text=${encodeURIComponent(
                            'Hola equipo Sapius, me gustaría consultar los términos y condiciones sobre grupos y promociones por grupo.',
                        )}`}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-semibold text-[#06C156] underline underline-offset-2 hover:text-[#05A84B]"
                    >
                        consultar términos y condiciones sobre grupos y
                        promociones por grupo
                    </a>{' '}
                    con atención a alumnos por WhatsApp.{' '}
                    {isCursos &&
                        'El curso asincrónico no incluye asesorías en vivo, guía impresa, kit de estudio, simulador compacto, Garantía Sapius* ni descuentos grupales.'}
                </p>
            </div>
        </div>
    );
}

export default PresaleFinePrint;
