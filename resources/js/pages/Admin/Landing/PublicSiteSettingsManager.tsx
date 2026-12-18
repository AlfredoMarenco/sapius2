import { router } from '@inertiajs/react';
import { BarChart3, FileText, Phone, Plus, Save, Smartphone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';

export interface AppsLicensesSettings {
    windows_store_url: string;
    windows_direct_download_url: string;
    windows_version: string;
    windows_store_ready: boolean;
    android_play_store_url: string;
    android_version: string;
    android_store_ready: boolean;
    require_approved_enrollment: boolean;
    base_slots_per_platform: number;
    max_slots_per_platform: number;
    extra_windows_slot_price: number | null;
    extra_android_slot_price: number | null;
    extra_bundle_price: number | null;
    self_replace_cooldown_days: number;
    show_dashboard_promo: boolean;
}

const DEFAULT_APPS_LICENSES: AppsLicensesSettings = {
    windows_store_url: '',
    windows_direct_download_url: 'https://sapius.com.mx/updates/detector/Sapius%20Desktop%20Setup%202.3.12.exe',
    windows_version: '2.3.12',
    windows_store_ready: false,
    android_play_store_url: 'https://play.google.com/store/apps/details?id=mx.com.sapius.mobile',
    android_version: '1.0.0',
    android_store_ready: false,
    require_approved_enrollment: true,
    base_slots_per_platform: 1,
    max_slots_per_platform: 2,
    extra_windows_slot_price: null,
    extra_android_slot_price: null,
    extra_bundle_price: null,
    self_replace_cooldown_days: 30,
    show_dashboard_promo: true,
};

export interface SiteSettingsPayload {
    contact: Record<string, string>;
    kpis: {
        home_experience: Array<{ value: string; line1: string; line2: string }>;
        pride_stats: Array<{ kpi: string; label: string }>;
    };
    legal: Record<string, {
        badge: string;
        title: string;
        subtitle: string;
        sections: Array<{ heading: string; body: string }>;
    }>;
    apps_licenses?: AppsLicensesSettings;
}

export function PublicSiteSettingsManager({ settings }: { settings: SiteSettingsPayload }) {
    const [subTab, setSubTab] = useState<'contact' | 'kpis' | 'legal' | 'apps_licenses'>('contact');
    const [contact, setContact] = useState(settings.contact);
    const [kpis, setKpis] = useState(settings.kpis);
    const [legal, setLegal] = useState(settings.legal);
    const [appsLicenses, setAppsLicenses] = useState<AppsLicensesSettings>({
        ...DEFAULT_APPS_LICENSES,
        ...(settings.apps_licenses || {}),
    });
    const [selectedLegalKey, setSelectedLegalKey] = useState<'privacidad' | 'terms' | 'cookies' | 'no-access'>('privacidad');
    const [saving, setSaving] = useState(false);

    const saveGroup = (groupKey: 'contact' | 'kpis' | 'legal' | 'apps_licenses', payload: unknown) => {
        setSaving(true);
        router.post(
            '/admin/configuraciones/site-settings',
            { group_key: groupKey, payload: payload as any },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Configuración guardada correctamente.'),
                onError: () => toast.error('No se pudo guardar la configuración.'),
                onFinish: () => setSaving(false),
            },
        );
    };

    const currentLegal = legal[selectedLegalKey] || { badge: '', title: '', subtitle: '', sections: [] };

    return (
        <div className="space-y-5">
            <div className="flex flex-wrap gap-2 bg-neutral-100 dark:bg-neutral-800 p-1.5 rounded-xl w-fit">
                <button
                    type="button"
                    onClick={() => setSubTab('contact')}
                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${subTab === 'contact' ? 'bg-[#101E33] text-white' : 'text-neutral-600 dark:text-neutral-300'}`}
                >
                    <Phone className="w-3.5 h-3.5" /> Contacto y Redes
                </button>
                <button
                    type="button"
                    onClick={() => setSubTab('kpis')}
                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${subTab === 'kpis' ? 'bg-[#101E33] text-white' : 'text-neutral-600 dark:text-neutral-300'}`}
                >
                    <BarChart3 className="w-3.5 h-3.5" /> KPIs e Indicadores
                </button>
                <button
                    type="button"
                    onClick={() => setSubTab('legal')}
                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${subTab === 'legal' ? 'bg-[#101E33] text-white' : 'text-neutral-600 dark:text-neutral-300'}`}
                >
                    <FileText className="w-3.5 h-3.5" /> Documentos Legales
                </button>
                <button
                    type="button"
                    onClick={() => setSubTab('apps_licenses')}
                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${subTab === 'apps_licenses' ? 'bg-[#101E33] text-white' : 'text-neutral-600 dark:text-neutral-300'}`}
                >
                    <Smartphone className="w-3.5 h-3.5" /> Apps y Licencias
                </button>
            </div>

            {subTab === 'contact' && (
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-base">Datos de Contacto, Horarios y Redes Sociales</CardTitle>
                            <CardDescription>Se reflejan en el Footer, página de Contacto y enlaces de WhatsApp.</CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            disabled={saving}
                            onClick={() => saveGroup('contact', contact)}
                            className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                        >
                            <Save className="w-4 h-4 mr-1.5" /> {saving ? 'Guardando...' : 'Guardar Contacto'}
                        </Button>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <Label className="text-xs">WhatsApp (solo dígitos con lada, ej. 529992988744)</Label>
                            <Input value={contact.whatsapp_phone || ''} onChange={(e) => setContact({ ...contact, whatsapp_phone: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">Teléfono Visible</Label>
                            <Input value={contact.display_phone || ''} onChange={(e) => setContact({ ...contact, display_phone: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">Correo Ventas / Facturación</Label>
                            <Input value={contact.email_sales || ''} onChange={(e) => setContact({ ...contact, email_sales: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">Correo Soporte / Academia</Label>
                            <Input value={contact.email_support || ''} onChange={(e) => setContact({ ...contact, email_support: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">Horario Lunes a Viernes</Label>
                            <Input value={contact.schedule_weekdays_hours || ''} onChange={(e) => setContact({ ...contact, schedule_weekdays_hours: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">Horario Sábado y Domingo</Label>
                            <Input value={contact.schedule_weekends_hours || ''} onChange={(e) => setContact({ ...contact, schedule_weekends_hours: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">URL Facebook</Label>
                            <Input value={contact.facebook_url || ''} onChange={(e) => setContact({ ...contact, facebook_url: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">URL Instagram</Label>
                            <Input value={contact.instagram_url || ''} onChange={(e) => setContact({ ...contact, instagram_url: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">URL X / Twitter</Label>
                            <Input value={contact.twitter_url || ''} onChange={(e) => setContact({ ...contact, twitter_url: e.target.value })} className="mt-1" />
                        </div>
                        <div>
                            <Label className="text-xs">URL LinkedIn</Label>
                            <Input value={contact.linkedin_url || ''} onChange={(e) => setContact({ ...contact, linkedin_url: e.target.value })} className="mt-1" />
                        </div>
                    </CardContent>
                </Card>
            )}

            {subTab === 'kpis' && (
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-base">KPIs de Experiencia (Inicio y Orgullo Sapius)</CardTitle>
                            <CardDescription>Edita los 5 indicadores de "Nuestra experiencia" y los 3 de Orgullo Sapius.</CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            disabled={saving}
                            onClick={() => saveGroup('kpis', kpis)}
                            className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                        >
                            <Save className="w-4 h-4 mr-1.5" /> {saving ? 'Guardando...' : 'Guardar KPIs'}
                        </Button>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="space-y-3">
                            <h4 className="text-xs font-bold uppercase text-neutral-500">Inicio — Nuestra Experiencia (5 bloques)</h4>
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                {kpis.home_experience.map((item, idx) => (
                                    <div key={idx} className="p-3 rounded-xl border space-y-2">
                                        <Input
                                            value={item.value}
                                            placeholder="Valor (+13)"
                                            onChange={(e) => {
                                                const next = [...kpis.home_experience];
                                                next[idx] = { ...next[idx], value: e.target.value };
                                                setKpis({ ...kpis, home_experience: next });
                                            }}
                                        />
                                        <Input
                                            value={item.line1}
                                            placeholder="Línea 1"
                                            onChange={(e) => {
                                                const next = [...kpis.home_experience];
                                                next[idx] = { ...next[idx], line1: e.target.value };
                                                setKpis({ ...kpis, home_experience: next });
                                            }}
                                        />
                                        <Input
                                            value={item.line2}
                                            placeholder="Línea 2"
                                            onChange={(e) => {
                                                const next = [...kpis.home_experience];
                                                next[idx] = { ...next[idx], line2: e.target.value };
                                                setKpis({ ...kpis, home_experience: next });
                                            }}
                                        />
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-3">
                            <h4 className="text-xs font-bold uppercase text-neutral-500">Orgullo Sapius (3 bloques)</h4>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                {kpis.pride_stats.map((item, idx) => (
                                    <div key={idx} className="p-3 rounded-xl border space-y-2">
                                        <Input
                                            value={item.kpi}
                                            placeholder="KPI (+5)"
                                            onChange={(e) => {
                                                const next = [...kpis.pride_stats];
                                                next[idx] = { ...next[idx], kpi: e.target.value };
                                                setKpis({ ...kpis, pride_stats: next });
                                            }}
                                        />
                                        <Input
                                            value={item.label}
                                            placeholder="Etiqueta"
                                            onChange={(e) => {
                                                const next = [...kpis.pride_stats];
                                                next[idx] = { ...next[idx], label: e.target.value };
                                                setKpis({ ...kpis, pride_stats: next });
                                            }}
                                        />
                                    </div>
                                ))}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            )}

            {subTab === 'legal' && (
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-base">Documentos Legales Públicos</CardTitle>
                            <CardDescription>Edita Aviso de Privacidad, Términos, Cookies y Acceso Restringido.</CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            disabled={saving}
                            onClick={() => saveGroup('legal', legal)}
                            className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                        >
                            <Save className="w-4 h-4 mr-1.5" /> {saving ? 'Guardando...' : 'Guardar Legales'}
                        </Button>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="flex flex-wrap gap-2">
                            {([
                                ['privacidad', 'Aviso de Privacidad'],
                                ['terms', 'Términos y Condiciones'],
                                ['cookies', 'Política de Cookies'],
                                ['no-access', 'Acceso Restringido'],
                            ] as const).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setSelectedLegalKey(key)}
                                    className={`px-3 py-1.5 rounded-lg text-xs font-semibold border ${selectedLegalKey === key ? 'bg-[#101E33] text-white border-[#101E33]' : 'bg-white text-neutral-700'}`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <Label className="text-xs">Etiqueta (Badge)</Label>
                                <Input
                                    value={currentLegal.badge}
                                    onChange={(e) => setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, badge: e.target.value } })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Título</Label>
                                <Input
                                    value={currentLegal.title}
                                    onChange={(e) => setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, title: e.target.value } })}
                                    className="mt-1"
                                />
                            </div>
                        </div>

                        <div>
                            <Label className="text-xs">Subtítulo</Label>
                            <Input
                                value={currentLegal.subtitle}
                                onChange={(e) => setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, subtitle: e.target.value } })}
                                className="mt-1"
                            />
                        </div>

                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <Label className="text-xs font-bold uppercase text-neutral-500">Secciones</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setLegal({
                                            ...legal,
                                            [selectedLegalKey]: {
                                                ...currentLegal,
                                                sections: [...currentLegal.sections, { heading: 'Nueva sección', body: '' }],
                                            },
                                        })
                                    }
                                >
                                    <Plus className="w-3.5 h-3.5 mr-1" /> Agregar Sección
                                </Button>
                            </div>

                            {currentLegal.sections.map((sec, idx) => (
                                <div key={idx} className="p-3 rounded-xl border space-y-2">
                                    <div className="flex items-center gap-2">
                                        <Input
                                            value={sec.heading}
                                            onChange={(e) => {
                                                const next = [...currentLegal.sections];
                                                next[idx] = { ...next[idx], heading: e.target.value };
                                                setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, sections: next } });
                                            }}
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="text-red-600"
                                            onClick={() => {
                                                const next = currentLegal.sections.filter((_, i) => i !== idx);
                                                setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, sections: next } });
                                            }}
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </Button>
                                    </div>
                                    <Textarea
                                        rows={3}
                                        value={sec.body}
                                        onChange={(e) => {
                                            const next = [...currentLegal.sections];
                                            next[idx] = { ...next[idx], body: e.target.value };
                                            setLegal({ ...legal, [selectedLegalKey]: { ...currentLegal, sections: next } });
                                        }}
                                    />
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            )}

            {subTab === 'apps_licenses' && (
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between gap-4">
                        <div>
                            <CardTitle className="text-base">Aplicaciones Oficiales y Licencias por Dispositivo</CardTitle>
                            <CardDescription>
                                Configura las URLs de Microsoft Store y Google Play, precios de cupos extra (solo web) y reglas de reemplazo.
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            disabled={saving}
                            onClick={() => saveGroup('apps_licenses', appsLicenses)}
                            className="bg-[#FF6B52] hover:bg-[#F0563C] text-white font-semibold"
                        >
                            <Save className="w-4 h-4 mr-1.5" /> {saving ? 'Guardando...' : 'Guardar Apps y Licencias'}
                        </Button>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div className="space-y-4 rounded-xl border p-4">
                                <div className="flex items-center justify-between">
                                    <h4 className="text-sm font-bold">Windows Desktop (Microsoft Store)</h4>
                                    <div className="flex items-center gap-2">
                                        <Label htmlFor="windows_store_ready" className="text-xs">Publicada en Store</Label>
                                        <Switch
                                            id="windows_store_ready"
                                            checked={appsLicenses.windows_store_ready}
                                            onCheckedChange={(checked) => setAppsLicenses({ ...appsLicenses, windows_store_ready: checked })}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <Label className="text-xs">URL de Microsoft Store</Label>
                                    <Input
                                        value={appsLicenses.windows_store_url}
                                        placeholder="https://apps.microsoft.com/detail/..."
                                        onChange={(e) => setAppsLicenses({ ...appsLicenses, windows_store_url: e.target.value })}
                                        className="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">URL de instalador directo (respaldo)</Label>
                                    <Input
                                        value={appsLicenses.windows_direct_download_url}
                                        onChange={(e) => setAppsLicenses({ ...appsLicenses, windows_direct_download_url: e.target.value })}
                                        className="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Versión actual Windows</Label>
                                    <Input
                                        value={appsLicenses.windows_version}
                                        onChange={(e) => setAppsLicenses({ ...appsLicenses, windows_version: e.target.value })}
                                        className="mt-1"
                                    />
                                </div>
                            </div>

                            <div className="space-y-4 rounded-xl border p-4">
                                <div className="flex items-center justify-between">
                                    <h4 className="text-sm font-bold">Android Mobile (Google Play)</h4>
                                    <div className="flex items-center gap-2">
                                        <Label htmlFor="android_store_ready" className="text-xs">Publicada en Play</Label>
                                        <Switch
                                            id="android_store_ready"
                                            checked={appsLicenses.android_store_ready}
                                            onCheckedChange={(checked) => setAppsLicenses({ ...appsLicenses, android_store_ready: checked })}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <Label className="text-xs">URL de Google Play Store</Label>
                                    <Input
                                        value={appsLicenses.android_play_store_url}
                                        onChange={(e) => setAppsLicenses({ ...appsLicenses, android_play_store_url: e.target.value })}
                                        className="mt-1"
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">Versión actual Android</Label>
                                    <Input
                                        value={appsLicenses.android_version}
                                        onChange={(e) => setAppsLicenses({ ...appsLicenses, android_version: e.target.value })}
                                        className="mt-1"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 rounded-xl border p-4">
                            <div>
                                <Label className="text-xs">Cupo base por plataforma</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    max={5}
                                    value={appsLicenses.base_slots_per_platform}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, base_slots_per_platform: Number(e.target.value) || 1 })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Tope máximo por plataforma</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    max={5}
                                    value={appsLicenses.max_slots_per_platform}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, max_slots_per_platform: Number(e.target.value) || 2 })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Precio +1 Windows (MXN)</Label>
                                <Input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    placeholder="Sin asignar (oculto)"
                                    value={appsLicenses.extra_windows_slot_price ?? ''}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, extra_windows_slot_price: e.target.value === '' ? null : Number(e.target.value) })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Precio +1 Android (MXN)</Label>
                                <Input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    placeholder="Sin asignar (oculto)"
                                    value={appsLicenses.extra_android_slot_price ?? ''}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, extra_android_slot_price: e.target.value === '' ? null : Number(e.target.value) })}
                                    className="mt-1"
                                />
                            </div>
                            <div>
                                <Label className="text-xs">Precio Pack Dual (MXN)</Label>
                                <Input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    placeholder="Sin asignar (oculto)"
                                    value={appsLicenses.extra_bundle_price ?? ''}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, extra_bundle_price: e.target.value === '' ? null : Number(e.target.value) })}
                                    className="mt-1"
                                />
                            </div>
                            <p className="text-[11px] text-neutral-500 md:col-span-2 lg:col-span-5">
                                Dejar un precio vacío o en 0 oculta esa opción de compra en el panel del alumno hasta que asignes un monto mayor a $0 MXN.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 rounded-xl border p-4 items-center">
                            <div>
                                <Label className="text-xs">Días de espera entre reemplazos</Label>
                                <Input
                                    type="number"
                                    min={0}
                                    max={365}
                                    value={appsLicenses.self_replace_cooldown_days}
                                    onChange={(e) => setAppsLicenses({ ...appsLicenses, self_replace_cooldown_days: Number(e.target.value) || 0 })}
                                    className="mt-1"
                                />
                            </div>
                            <div className="flex items-center justify-between gap-3 pt-4 md:pt-5">
                                <Label htmlFor="require_approved_enrollment" className="text-xs font-medium">
                                    Exigir curso aprobado para licencia base
                                </Label>
                                <Switch
                                    id="require_approved_enrollment"
                                    checked={appsLicenses.require_approved_enrollment}
                                    onCheckedChange={(checked) => setAppsLicenses({ ...appsLicenses, require_approved_enrollment: checked })}
                                />
                            </div>
                            <div className="flex items-center justify-between gap-3 pt-4 md:pt-5">
                                <Label htmlFor="show_dashboard_promo" className="text-xs font-medium">
                                    Mostrar promoción de apps en Dashboard Alumno
                                </Label>
                                <Switch
                                    id="show_dashboard_promo"
                                    checked={appsLicenses.show_dashboard_promo}
                                    onCheckedChange={(checked) => setAppsLicenses({ ...appsLicenses, show_dashboard_promo: checked })}
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
