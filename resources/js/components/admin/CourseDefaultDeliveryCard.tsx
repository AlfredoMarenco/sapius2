import { Package } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export interface PackagePresetOption {
    id: number;
    name: string;
}

export interface CourseDefaultDeliveryData {
    default_modality: 'synchronous' | 'asynchronous';
    is_in_review: boolean;
    default_includes_physical_material: boolean;
    default_package_preset_id: string;
    allowed_delivery_modes: 'both' | 'home_only' | 'classroom_only';
    default_shipping_payment_mode: 'included' | 'student_pays' | 'capped';
    default_shipping_max_covered_amount: string;
    default_physical_material_notes: string;
}

interface CourseDefaultDeliveryCardProps {
    packagePresets: PackagePresetOption[];
    data: CourseDefaultDeliveryData;
    setData: <K extends keyof CourseDefaultDeliveryData>(key: K, value: CourseDefaultDeliveryData[K]) => void;
}

export function CourseDefaultDeliveryCard({
    packagePresets,
    data,
    setData,
}: CourseDefaultDeliveryCardProps) {
    return (
        <Card className="rounded-xl border border-neutral-200 shadow-xs dark:border-neutral-800">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-sm font-semibold">
                    <Package className="h-4 w-4 text-blue-600" />
                    Configuración por defecto (al programar generaciones)
                </CardTitle>
                <CardDescription className="text-xs">
                    Estos valores se heredarán automáticamente al crear una nueva cohorte de este curso.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="space-y-1.5">
                    <Label className="text-xs font-medium">Modalidad por defecto</Label>
                    <Select
                        value={data.default_modality}
                        onValueChange={(val: 'synchronous' | 'asynchronous') => setData('default_modality', val)}
                    >
                        <SelectTrigger className="h-9 text-xs">
                            <SelectValue placeholder="Selecciona modalidad" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="synchronous">Sincrónica (En vivo)</SelectItem>
                            <SelectItem value="asynchronous">Asincrónica (Grabado)</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div className="flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50/50 p-3 dark:border-amber-900/40 dark:bg-amber-950/20">
                    <div className="space-y-0.5 pr-2">
                        <Label className="text-xs font-semibold text-amber-900 dark:text-amber-200">
                            Modo Revisión (Solo alumnos inscritos)
                        </Label>
                        <p className="text-[11px] text-amber-800/80 dark:text-amber-300/80">
                            Oculta el curso del catálogo público y checkout; solo visible para alumnos inscritos manualmente.
                        </p>
                    </div>
                    <Switch
                        checked={data.is_in_review}
                        onCheckedChange={(checked) => setData('is_in_review', checked)}
                    />
                </div>

                <div className="flex items-center justify-between rounded-lg border border-neutral-200 p-3 dark:border-neutral-800">
                    <div className="space-y-0.5">
                        <Label className="text-xs font-medium">Incluye material físico</Label>
                        <p className="text-[11px] text-neutral-500">
                            Habilita logística de envío a domicilio o entrega en aula.
                        </p>
                    </div>
                    <Switch
                        checked={data.default_includes_physical_material}
                        onCheckedChange={(checked) => setData('default_includes_physical_material', checked)}
                    />
                </div>

                {data.default_includes_physical_material && (
                    <div className="space-y-3 rounded-lg bg-neutral-50 p-3 dark:bg-neutral-900/50">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-medium">Kit / Paquete por defecto</Label>
                            <Select
                                value={data.default_package_preset_id || 'none'}
                                onValueChange={(val) => setData('default_package_preset_id', val === 'none' ? '' : val)}
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Sin kit predefinido" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Sin kit predefinido</SelectItem>
                                    {packagePresets.map((preset) => (
                                        <SelectItem key={preset.id} value={preset.id.toString()}>
                                            {preset.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-medium">Modalidades de entrega permitidas</Label>
                            <Select
                                value={data.allowed_delivery_modes}
                                onValueChange={(val: 'both' | 'home_only' | 'classroom_only') =>
                                    setData('allowed_delivery_modes', val)
                                }
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="both">Domicilio y Aula física</SelectItem>
                                    <SelectItem value="home_only">Solo envío a domicilio</SelectItem>
                                    <SelectItem value="classroom_only">Solo entrega en aula física</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-medium">Esquema de pago de envío</Label>
                            <Select
                                value={data.default_shipping_payment_mode}
                                onValueChange={(val: 'included' | 'student_pays' | 'capped') =>
                                    setData('default_shipping_payment_mode', val)
                                }
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="included">Incluido en el curso</SelectItem>
                                    <SelectItem value="student_pays">El alumno paga el envío</SelectItem>
                                    <SelectItem value="capped">Subsidio con tope máximo</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {data.default_shipping_payment_mode === 'capped' && (
                            <div className="space-y-1.5">
                                <Label className="text-xs font-medium">Monto máximo cubierto (MXN)</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={data.default_shipping_max_covered_amount}
                                    onChange={(e) => setData('default_shipping_max_covered_amount', e.target.value)}
                                    placeholder="Ej. 150.00"
                                    className="h-9 text-xs"
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label className="text-xs font-medium">Notas del material físico</Label>
                            <Textarea
                                value={data.default_physical_material_notes}
                                onChange={(e) => setData('default_physical_material_notes', e.target.value)}
                                placeholder="Instrucciones o contenido del kit..."
                                rows={2}
                                className="text-xs"
                            />
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
