import { Link } from '@inertiajs/react';
import React from 'react';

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
                    están expresados en MXN. A partir del 1 de febrero de 2027,
                    se mostrará el precio regular, salvo promociones autorizadas.
                </p>

                <p>
                    <strong className="font-bold text-[#101E33]">
                        Compra anticipada y acceso:
                    </strong>{' '}
                    {isMedicina
                        ? 'Todos los simuladores de Medicina se habilitan el 1 de febrero de 2027. La guía digital de Medicina estará disponible a mediados de marzo de 2027 (actualizada para exámenes de junio a diciembre; no disponible a tiempo para el examen de marzo). En paquetes, cada componente se habilita en su fecha.'
                        : 'La guía digital de Nutrición y los cursos asincrónico y Premium (primera generación) se habilitan el 11 de enero de 2027. Todos los simuladores se habilitan el 1 de febrero de 2027. En paquetes, cada componente se habilita en su fecha.'}
                </p>

                {isCursos && (
                    <p>
                        <strong className="font-bold text-[#101E33]">
                            Apartados e incorporación:
                        </strong>{' '}
                        La preventa permite asegurar el precio para cualquiera de
                        las generaciones disponibles de 2027. Apartado con $500
                        MXN para cursos; liquidación según el calendario de la
                        generación. Incorporación máxima durante las primeras
                        dos semanas del curso para ponerse al corriente con el
                        contenido.
                    </p>
                )}

                <p>
                    <strong className="font-bold text-[#101E33]">
                        *Garantía Sapius:
                    </strong>{' '}
                    Aplicable en el Curso Completo Premium al cumplir los
                    requisitos académicos y las condiciones establecidas en el
                    reglamento del curso. Consulta{' '}
                    <Link
                        href="/terminos"
                        className="font-semibold text-[#FF6B52] underline underline-offset-2 hover:text-[#F0563C]"
                    >
                        términos y condiciones
                    </Link>
                    .{' '}
                    {isCursos &&
                        'El curso asincrónico no incluye asesorías en vivo, guía impresa, kit de estudio, simulador compacto, Garantía Sapius* ni descuentos grupales.'}
                </p>
            </div>
        </div>
    );
}

export default PresaleFinePrint;
