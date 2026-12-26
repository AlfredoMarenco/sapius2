import { Form, Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { GuidedTour } from '@/components/GuidedTour';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import RecaptchaWidget from '@/components/recaptcha-widget';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';
import AuthLayout from '@/layouts/auth-layout';

export default function Register() {
    const { recaptcha_site_key } = usePage<any>().props;
    const [captchaToken, setCaptchaToken] = useState<string>('');
    const [captchaResetKey, setCaptchaResetKey] = useState(0);

    return (
        <>
            <Head title="Registro de Alumno" />

            <div className="mb-7 text-center space-y-1.5">
                <div className="flex justify-center pb-1">
                    <GuidedTour
                        storageKey="sapius_tour_register"
                        variant="outline"
                        autoStart={false}
                        steps={[
                            {
                                title: 'Crea tu cuenta Sapius',
                                description: 'Completa este registro en menos de un minuto para explorar cursos, guías y simuladores.',
                            },
                            {
                                selector: '[data-tour="register-personal"]',
                                title: 'Datos personales y usuario',
                                description: 'Usa tu nombre real, ya que aparecerá en tus constancias, expediente y clases en vivo.',
                            },
                            {
                                selector: '[data-tour="register-password"]',
                                title: 'Crea una contraseña segura',
                                description: 'Elige una contraseña de al menos 8 caracteres y confírmala para proteger tu acceso.',
                            },
                            {
                                selector: '[data-test="register-user-button"]',
                                title: 'Finalizar registro',
                                description: 'Acepta los términos y privacidad y pulsa "Crear Mi Cuenta" para ingresar.',
                            },
                        ]}
                    />
                </div>
                <h2 className="font-display text-2xl sm:text-3xl font-extrabold text-[#101E33] tracking-tight">
                    Crear cuenta
                </h2>
                <p className="text-xs sm:text-sm font-medium text-[#101E33]/75">
                    Regístrate para acceder a tus cursos y simuladores
                </p>
            </div>

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                onFinish={() => {
                    setCaptchaToken('');
                    setCaptchaResetKey((k) => k + 1);
                }}
                disableWhileProcessing
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="g-recaptcha-response" value={captchaToken} />

                        <div className="grid gap-4">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3" data-tour="register-personal">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="first_name" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Nombre</Label>
                                    <Input
                                        id="first_name"
                                        type="text"
                                        required
                                        autoFocus
                                        tabIndex={1}
                                        autoComplete="given-name"
                                        name="first_name"
                                        placeholder="Tu nombre"
                                        className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                    />
                                    <InputError message={errors.first_name || errors.name} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="last_name" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Apellidos</Label>
                                    <Input
                                        id="last_name"
                                        type="text"
                                        required
                                        tabIndex={2}
                                        autoComplete="family-name"
                                        name="last_name"
                                        placeholder="Tus apellidos"
                                        className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                    />
                                    <InputError message={errors.last_name} />
                                </div>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="username" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Nombre de Usuario</Label>
                                <Input
                                    id="username"
                                    type="text"
                                    required
                                    tabIndex={3}
                                    autoComplete="username"
                                    name="username"
                                    placeholder="Ej: juan.perez"
                                    className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                />
                                <InputError message={errors.username} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="email" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Correo Electrónico</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    tabIndex={4}
                                    autoComplete="email"
                                    name="email"
                                    placeholder="correo@ejemplo.com"
                                    className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3" data-tour="register-password">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="password" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Contraseña</Label>
                                    <PasswordInput
                                        id="password"
                                        required
                                        tabIndex={5}
                                        autoComplete="new-password"
                                        name="password"
                                        placeholder="••••••••"
                                        className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="password_confirmation" className="text-[10px] font-black uppercase tracking-widest text-brand-navy/60 ml-1">Confirmar</Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        required
                                        tabIndex={6}
                                        autoComplete="new-password"
                                        name="password_confirmation"
                                        placeholder="••••••••"
                                        className="h-12 border-2 rounded-2xl px-4 font-medium focus-visible:ring-brand-navy focus-visible:border-brand-navy"
                                    />
                                    <InputError message={errors.password_confirmation} />
                                </div>
                            </div>

                            {recaptcha_site_key && (
                                <RecaptchaWidget
                                    siteKey={recaptcha_site_key}
                                    onVerify={(token) => setCaptchaToken(token)}
                                    onExpired={() => setCaptchaToken('')}
                                    resetKey={captchaResetKey}
                                    errorMessage={(errors as any)['g-recaptcha-response']}
                                />
                            )}

                            <label className="flex items-start gap-2.5 text-xs text-[#101E33]/80 cursor-pointer select-none pt-1">
                                <input
                                    type="checkbox"
                                    name="terms_accepted"
                                    required
                                    className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-navy focus:ring-brand-navy"
                                />
                                <span className="leading-relaxed">
                                    Acepto los{' '}
                                    <a
                                        href="/terms/conditions"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-bold text-brand-navy underline underline-offset-2 hover:text-[#FF6B52]"
                                    >
                                        Términos y Condiciones
                                    </a>{' '}
                                    y la{' '}
                                    <a
                                        href="/privacidad"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-bold text-brand-navy underline underline-offset-2 hover:text-[#FF6B52]"
                                    >
                                        Política de Privacidad
                                    </a>{' '}
                                    de Sapius.
                                </span>
                            </label>

                            <Button
                                type="submit"
                                className="mt-2 h-14 rounded-2xl bg-brand-navy hover:bg-brand-navy/90 font-black uppercase tracking-widest text-xs shadow-xl shadow-brand-navy/20"
                                tabIndex={7}
                                disabled={processing}
                                data-test="register-user-button"
                            >
                                {processing ? <Spinner className="mr-2" /> : null}
                                Crear Mi Cuenta
                            </Button>
                        </div>

                        <div className="text-center mt-2">
                            <p className="text-[10px] font-bold text-muted-foreground uppercase tracking-widest">
                                ¿Ya tienes una cuenta?{' '}
                                <TextLink href={login()} tabIndex={8} className="text-brand-blue font-black hover:underline ml-1">
                                    Inicia sesión aquí
                                </TextLink>
                            </p>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = (page: any) => (
    <AuthLayout 
        title="Registro Sapius" 
        description="Plataforma de Alta Especialidad Médica"
        children={page} 
    />
);
