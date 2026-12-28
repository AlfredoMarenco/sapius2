import { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { Save, ArrowLeft, UserCircle } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { 
    Select, 
    SelectContent, 
    SelectItem, 
    SelectTrigger, 
    SelectValue 
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';

interface UserData {
    id: number;
    nombre: string;
    apellido: string;
    username: string;
    email: string;
    telefono?: string | null;
    folio?: string | null;
    universidad_procedencia?: string | null;
    especialidad?: string | null;
    rol_id: number | null;
    also_instructor?: boolean;
}

interface Role {
    id: number;
    name: string;
    slug: string;
}

interface YucatanUniversity {
    id: number;
    name: string;
    short_name: string;
    city: string;
}

interface Props {
    user: UserData;
    roles: Role[];
    yucatanUniversities?: YucatanUniversity[];
}

export default function EditUser({ user, roles, yucatanUniversities = [] }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        nombre: user.nombre || '',
        apellido: user.apellido || '',
        username: user.username || '',
        email: user.email || '',
        telefono: user.telefono || '',
        folio: user.folio || '',
        universidad_procedencia: user.universidad_procedencia || '',
        especialidad: user.especialidad || '',
        rol_id: user.rol_id ? String(user.rol_id) : '',
        also_instructor: Boolean(user.also_instructor),
    });

    const selectedRole = roles.find((r) => String(r.id) === data.rol_id);
    const isAdminRole = (selectedRole?.slug || selectedRole?.name || '').toLowerCase() === 'admin';

    const isPresetUni = yucatanUniversities.some(
        (u) => u.name === (user.universidad_procedencia || ''),
    );
    const [uniOption, setUniOption] = useState<string>(
        !user.universidad_procedencia
            ? ''
            : isPresetUni
              ? user.universidad_procedencia
              : '__other__',
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/admin/users/${user.id}`, {
            onSuccess: () => {
                toast.success('Usuario actualizado correctamente');
            }
        });
    };

    return (
        <>
            <Head title={`Editar Usuario - ${user.nombre}`} />

            <div className="py-8 px-4 sm:px-6 lg:px-8 w-full space-y-6">
                <div className="flex items-center gap-4 mb-6">
                    <Button asChild variant="outline" size="icon" className="h-10 w-10 rounded-full">
                        <Link href="/admin/users">
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100">
                            Editar Usuario
                        </h1>
                        <p className="text-sm text-neutral-500">
                            Modifica los datos personales y de acceso del usuario.
                        </p>
                    </div>
                </div>

                <form onSubmit={submit}>
                    <Card className="shadow-sm border-neutral-200/60 dark:border-neutral-800">
                        <CardHeader className="bg-neutral-50/50 dark:bg-neutral-900/50 border-b border-neutral-100 dark:border-neutral-800 pb-4">
                            <div className="flex items-center gap-3">
                                <div className="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center text-blue-600 dark:text-blue-400">
                                    <UserCircle className="h-5 w-5" />
                                </div>
                                <div>
                                    <CardTitle className="text-lg">Información de la Cuenta</CardTitle>
                                    <CardDescription>Actualiza el perfil y los roles de acceso.</CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-6 p-6">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div className="space-y-2">
                                    <Label htmlFor="nombre" className="font-semibold">Nombre</Label>
                                    <Input
                                        id="nombre"
                                        value={data.nombre}
                                        onChange={(e) => setData('nombre', e.target.value)}
                                        placeholder="Nombre del usuario"
                                        className={errors.nombre ? 'border-red-500' : ''}
                                    />
                                    {errors.nombre && <p className="text-sm text-red-500">{errors.nombre}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="apellido" className="font-semibold">Apellido</Label>
                                    <Input
                                        id="apellido"
                                        value={data.apellido}
                                        onChange={(e) => setData('apellido', e.target.value)}
                                        placeholder="Apellidos"
                                        className={errors.apellido ? 'border-red-500' : ''}
                                    />
                                    {errors.apellido && <p className="text-sm text-red-500">{errors.apellido}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="username" className="font-semibold">Usuario</Label>
                                    <Input
                                        id="username"
                                        value={data.username}
                                        onChange={(e) => setData('username', e.target.value)}
                                        placeholder="Nombre de usuario (nickname)"
                                        className={errors.username ? 'border-red-500' : ''}
                                    />
                                    {errors.username && <p className="text-sm text-red-500">{errors.username}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="email" className="font-semibold">Correo Electrónico</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="correo@ejemplo.com"
                                        className={errors.email ? 'border-red-500' : ''}
                                    />
                                    {errors.email && <p className="text-sm text-red-500">{errors.email}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="telefono" className="font-semibold">Teléfono</Label>
                                    <Input
                                        id="telefono"
                                        value={data.telefono}
                                        onChange={(e) => setData('telefono', e.target.value)}
                                        placeholder="10 dígitos"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="folio" className="font-semibold">Folio CENEVAL / Registro</Label>
                                    <Input
                                        id="folio"
                                        value={data.folio}
                                        onChange={(e) => setData('folio', e.target.value)}
                                        placeholder="Opcional"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="universidad_procedencia" className="font-semibold">Universidad de Procedencia</Label>
                                    {yucatanUniversities.length > 0 ? (
                                        <div className="space-y-2">
                                            <select
                                                id="universidad_procedencia"
                                                value={uniOption}
                                                onChange={(e) => {
                                                    const val = e.target.value;
                                                    setUniOption(val);
                                                    if (val === '__other__') {
                                                        if (isPresetUni) {
                                                            setData('universidad_procedencia', '');
                                                        }
                                                    } else {
                                                        setData('universidad_procedencia', val);
                                                    }
                                                }}
                                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                            >
                                                <option value="">Selecciona universidad...</option>
                                                {yucatanUniversities.map((u) => (
                                                    <option key={u.id} value={u.name}>
                                                        {u.name} ({u.city})
                                                    </option>
                                                ))}
                                                <option value="__other__">Otra universidad (fuera de Yucatán)</option>
                                            </select>
                                            {uniOption === '__other__' && (
                                                <Input
                                                    value={data.universidad_procedencia}
                                                    onChange={(e) => setData('universidad_procedencia', e.target.value)}
                                                    placeholder="Ej. UNAM, UANL..."
                                                />
                                            )}
                                        </div>
                                    ) : (
                                        <Input
                                            id="universidad_procedencia"
                                            value={data.universidad_procedencia}
                                            onChange={(e) => setData('universidad_procedencia', e.target.value)}
                                            placeholder="Ej. UNAM, UADY..."
                                        />
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="especialidad" className="font-semibold">Carrera / Especialidad</Label>
                                    <Input
                                        id="especialidad"
                                        value={data.especialidad}
                                        onChange={(e) => setData('especialidad', e.target.value)}
                                        placeholder="Ej. Nutrición, Medicina..."
                                    />
                                </div>
                                <div className="space-y-2 md:col-span-2">
                                    <Label htmlFor="rol_id" className="font-semibold">Rol del Sistema</Label>
                                    <Select 
                                        value={data.rol_id} 
                                        onValueChange={(val) => setData('rol_id', val)}
                                    >
                                        <SelectTrigger className={`w-full ${errors.rol_id ? 'border-red-500' : ''}`}>
                                            <SelectValue placeholder="Seleccione un rol" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((rol) => (
                                                <SelectItem key={rol.id} value={String(rol.id)}>
                                                    <span className="capitalize">{rol.name}</span> <span className="text-muted-foreground text-xs ml-1">({rol.slug})</span>
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {errors.rol_id && <p className="text-sm text-red-500">{errors.rol_id}</p>}
                                </div>
                                {isAdminRole && (
                                    <div className="md:col-span-2 flex items-center justify-between rounded-xl border border-indigo-200/70 bg-indigo-50/40 p-4 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                                        <div className="space-y-0.5 pr-4">
                                            <Label htmlFor="also_instructor" className="font-semibold text-sm">
                                                También imparte clases como Docente / Maestro
                                            </Label>
                                            <p className="text-xs text-muted-foreground">
                                                Permite que este administrador aparezca como docente en Cursos y Cohortes sin perder su rol de Administrador.
                                            </p>
                                        </div>
                                        <Switch
                                            id="also_instructor"
                                            checked={data.also_instructor}
                                            onCheckedChange={(checked) => setData('also_instructor', checked)}
                                        />
                                    </div>
                                )}
                            </div>
                        </CardContent>
                        <CardFooter className="bg-neutral-50/50 dark:bg-neutral-900/50 border-t border-neutral-100 dark:border-neutral-800 p-6 flex justify-end gap-3">
                            <Button type="button" variant="ghost" asChild>
                                <Link href="/admin/users">Cancelar</Link>
                            </Button>
                            <Button type="submit" disabled={processing} className="gap-2 bg-brand-navy hover:bg-brand-blue">
                                <Save className="w-4 h-4" />
                                Guardar Cambios
                            </Button>
                        </CardFooter>
                    </Card>
                </form>
            </div>
        </>
    );
}

EditUser.layout = (page: any) => <AppLayout breadcrumbs={[{ title: 'Usuarios', href: '/admin/users' }, { title: 'Editar Usuario', href: '#' }]}>{page}</AppLayout>;
