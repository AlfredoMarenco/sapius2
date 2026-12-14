import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, FileUp, Loader2, ReceiptText, AlertCircle, Download } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface FiscalProfileData {
    person_type: string;
    rfc: string;
    legal_name: string;
    tax_regime: string;
    postal_code: string;
    default_cfdi_use: string;
    default_payment_form: string;
    billing_email: string;
    has_constancia: boolean;
    constancia_uploaded_at: string | null;
}

interface Props {
    profile: FiscalProfileData;
    catalogs: {
        regimenes: Array<{ code: string; label: string; fisica: boolean; moral: boolean }>;
        usos: Array<{ code: string; label: string }>;
        formas_pago: Array<{ code: string; label: string }>;
    };
}

export default function FiscalSettings({ profile, catalogs }: Props) {
    const { props } = usePage<any>();
    const flash = props.flash as { success?: string; error?: string } | undefined;

    const { data, setData, put, processing, errors, recentlySuccessful } = useForm({
        rfc: profile.rfc || '',
        legal_name: profile.legal_name || '',
        tax_regime: profile.tax_regime || '612',
        postal_code: profile.postal_code || '',
        default_cfdi_use: profile.default_cfdi_use || 'G03',
        default_payment_form: profile.default_payment_form || '04',
        billing_email: profile.billing_email || '',
    });

    const [parsingPdf, setParsingPdf] = useState(false);
    const [parseMessage, setParseMessage] = useState<string | null>(null);
    const [parseWarnings, setParseWarnings] = useState<string[]>([]);
    const [hasConstancia, setHasConstancia] = useState(profile.has_constancia);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/settings/fiscal', { preserveScroll: true });
    };

    const handleConstanciaUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;

        setParsingPdf(true);
        setParseMessage(null);
        setParseWarnings([]);

        try {
            const formData = new FormData();
            formData.append('constancia', file);

            const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
            const res = await fetch('/settings/fiscal/parse-constancia', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    Accept: 'application/json',
                },
                body: formData,
            });

            const json = await res.json();
            if (!res.ok) {
                setParseWarnings([json.message || 'No se pudo procesar el PDF de la constancia.']);
                return;
            }

            const parsed = json.parsed || {};
            if (parsed.rfc) setData('rfc', parsed.rfc);
            if (parsed.legal_name) setData('legal_name', parsed.legal_name);
            if (parsed.postal_code) setData('postal_code', parsed.postal_code);
            if (parsed.tax_regime) setData('tax_regime', parsed.tax_regime);

            setHasConstancia(Boolean(json.has_constancia));
            setParseWarnings(Array.isArray(parsed.warnings) ? parsed.warnings : []);
            setParseMessage(
                parsed.detected
                    ? 'Datos extraídos de tu Constancia de Situación Fiscal. Revisa que coincidan y haz clic en "Guardar datos fiscales".'
                    : 'Se guardó tu archivo, pero no pudimos leer el texto automáticamente.'
            );
        } catch {
            setParseWarnings(['Ocurrió un error al subir o leer la Constancia Fiscal.']);
        } finally {
            setParsingPdf(false);
            e.target.value = '';
        }
    };

    return (
        <>
            <Head title="Datos Fiscales (SAT)" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Datos Fiscales SAT (CFDI 4.0)"
                    description="Guarda tu información fiscal una sola vez para facturar tus compras en Sapius o solicitar facturas al área administrativa."
                />

                {flash?.success && (
                    <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {flash?.error && (
                    <div className="flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm font-medium text-red-800">
                        <AlertCircle className="w-4 h-4 text-red-600 shrink-0" />
                        <span>{flash.error}</span>
                    </div>
                )}

                {/* Lector de Constancia SAT */}
                <Card className="border-blue-100 bg-blue-50/40 dark:border-blue-900/40 dark:bg-blue-950/20">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base font-bold flex items-center gap-2 text-[#101E33] dark:text-neutral-100">
                            <FileUp className="w-5 h-5 text-[#FF6B52]" />
                            Autocompletar con Constancia de Situación Fiscal (PDF del SAT)
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Opcional: Sube tu Constancia de Situación Fiscal en PDF para llenar automáticamente tu RFC, Nombre o Razón Social, Código Postal y Régimen Fiscal sin errores.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <label className="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#101E33] hover:bg-[#192B47] text-white text-xs font-semibold cursor-pointer transition-colors">
                                {parsingPdf ? (
                                    <>
                                        <Loader2 className="w-4 h-4 animate-spin" />
                                        Leyendo Constancia...
                                    </>
                                ) : (
                                    <>
                                        <FileUp className="w-4 h-4" />
                                        Subir Constancia PDF
                                    </>
                                )}
                                <input
                                    type="file"
                                    accept="application/pdf"
                                    className="hidden"
                                    onChange={handleConstanciaUpload}
                                    disabled={parsingPdf}
                                />
                            </label>

                            {hasConstancia && (
                                <Button asChild variant="outline" size="sm" className="h-9 text-xs gap-1.5">
                                    <a href="/settings/fiscal/constancia" target="_blank" rel="noopener noreferrer">
                                        <Download className="w-3.5 h-3.5" />
                                        Descargar Constancia guardada
                                    </a>
                                </Button>
                            )}
                        </div>

                        {parseMessage && (
                            <p className="text-xs font-medium text-emerald-700 dark:text-emerald-300">{parseMessage}</p>
                        )}
                        {parseWarnings.length > 0 && (
                            <ul className="text-xs text-amber-700 dark:text-amber-300 list-disc pl-4 space-y-0.5">
                                {parseWarnings.map((w, i) => (
                                    <li key={i}>{w}</li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                {/* Formulario CFDI 4.0 */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-bold flex items-center gap-2">
                            <ReceiptText className="w-5 h-5 text-blue-600" />
                            Perfil Fiscal Principal
                        </CardTitle>
                        <CardDescription className="text-xs">
                            En CFDI 4.0 el Nombre o Razón Social (sin régimen societario como S.A. de C.V.), el RFC y el Código Postal deben coincidir exactamente con tu Constancia del SAT.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="rfc">RFC *</Label>
                                    <Input
                                        id="rfc"
                                        value={data.rfc}
                                        onChange={(e) => setData('rfc', e.target.value.toUpperCase())}
                                        placeholder="Ej. XAXX010101000"
                                        maxLength={13}
                                        required
                                    />
                                    <InputError message={errors.rfc} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="postal_code">Código Postal Fiscal *</Label>
                                    <Input
                                        id="postal_code"
                                        value={data.postal_code}
                                        onChange={(e) => setData('postal_code', e.target.value.replace(/\D/g, '').slice(0, 5))}
                                        placeholder="Ej. 97000"
                                        maxLength={5}
                                        required
                                    />
                                    <InputError message={errors.postal_code} />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="legal_name">Nombre Completo o Razón Social (en mayúsculas, sin S.A. de C.V.) *</Label>
                                <Input
                                    id="legal_name"
                                    value={data.legal_name}
                                    onChange={(e) => setData('legal_name', e.target.value.toUpperCase())}
                                    placeholder="Ej. MARIA FERNANDA LOPEZ HERNANDEZ"
                                    required
                                />
                                <InputError message={errors.legal_name} />
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="tax_regime">Régimen Fiscal *</Label>
                                    <select
                                        id="tax_regime"
                                        value={data.tax_regime}
                                        onChange={(e) => setData('tax_regime', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                                        required
                                    >
                                        {catalogs.regimenes.map((r) => (
                                            <option key={r.code} value={r.code}>
                                                {r.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.tax_regime} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="default_cfdi_use">Uso de CFDI predeterminado *</Label>
                                    <select
                                        id="default_cfdi_use"
                                        value={data.default_cfdi_use}
                                        onChange={(e) => setData('default_cfdi_use', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                                        required
                                    >
                                        {catalogs.usos.map((u) => (
                                            <option key={u.code} value={u.code}>
                                                {u.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.default_cfdi_use} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="default_payment_form">Forma de Pago habitual *</Label>
                                    <select
                                        id="default_payment_form"
                                        value={data.default_payment_form}
                                        onChange={(e) => setData('default_payment_form', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                                        required
                                    >
                                        {catalogs.formas_pago.map((f) => (
                                            <option key={f.code} value={f.code}>
                                                {f.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.default_payment_form} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="billing_email">Correo para recibir facturas</Label>
                                    <Input
                                        id="billing_email"
                                        type="email"
                                        value={data.billing_email}
                                        onChange={(e) => setData('billing_email', e.target.value)}
                                        placeholder="correo@ejemplo.com"
                                    />
                                    <InputError message={errors.billing_email} />
                                </div>
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button type="submit" disabled={processing} className="bg-[#FF6B52] hover:bg-[#F0563C] text-white">
                                    {processing ? 'Guardando...' : 'Guardar datos fiscales'}
                                </Button>
                                {recentlySuccessful && (
                                    <span className="text-sm text-emerald-600 font-medium">Guardado correctamente</span>
                                )}
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
