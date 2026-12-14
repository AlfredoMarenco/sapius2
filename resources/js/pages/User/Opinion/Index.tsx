import AppLayout from '@/layouts/app-layout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Star, MessageSquare, Send, CheckCircle2, AlertCircle } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';

interface Review {
    id: number;
    name: string;
    rating: number;
    comment: string;
    visible: number | boolean;
    created_at: string;
}

interface OpinionProps {
    reviews: Review[];
}

export default function Opinion({ reviews = [] }: OpinionProps) {
    const { props } = usePage<any>();
    const flash = props.flash as { success?: string | null; error?: string | null } | undefined;
    const [hoverRating, setHoverRating] = useState(0);
    const [sentSuccess, setSentSuccess] = useState(false);

    const { data, setData, post, processing, reset, errors } = useForm({
        name: '',
        rating: 5,
        comment: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setSentSuccess(false);
        post('/alumno/tu-opinion/store', {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSentSuccess(true);
            },
        });
    };

    const bannerMessage = flash?.success || (sentSuccess ? 'Â¡Gracias por tu opiniÃ³n! Tu testimonio ha sido enviado correctamente.' : null);

    return (
        <>
            <Head title="Tu OpiniÃ³n Nos Importa" />

            <div className="w-full py-6 px-4 sm:px-6 lg:px-8 space-y-8">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100">
                        Tu OpiniÃ³n es Muy Valiosa
                    </h1>
                    <p className="text-neutral-500 text-sm mt-1">
                        Comparte tu experiencia de estudio en Sapius para ayudarnos a mejorar dÃ­a a dÃ­a.
                    </p>
                </div>

                {bannerMessage && (
                    <div className="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 shadow-xs">
                        <CheckCircle2 className="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                        <div className="text-sm font-medium">{bannerMessage}</div>
                    </div>
                )}

                <div className="grid grid-cols-1 md:grid-cols-12 gap-8 items-start">
                    {/* Opinion Form */}
                    <div className="md:col-span-6 space-y-6">
                        <Card className="border-neutral-200/80 dark:border-neutral-800 shadow-sm">
                            <CardHeader>
                                <CardTitle className="text-xl font-bold">Deja tu Testimonio</CardTitle>
                                <CardDescription>Califica tu experiencia con nuestros contenidos y profesores</CardDescription>
                            </CardHeader>
                            <form onSubmit={handleSubmit}>
                                <CardContent className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="name">Tu Nombre o Alias</Label>
                                        <Input
                                            id="name"
                                            value={data.name}
                                            onChange={e => setData('name', e.target.value)}
                                            placeholder="Ej. Dr. Carlos Mendoza"
                                            required
                                        />
                                        {errors.name && <p className="text-xs text-red-500">{errors.name}</p>}
                                    </div>

                                    {/* Star Rating */}
                                    <div className="space-y-1.5">
                                        <Label>CalificaciÃ³n (Estrellas)</Label>
                                        <div className="flex items-center gap-1">
                                            {[1, 2, 3, 4, 5].map((star) => (
                                                <button
                                                    key={star}
                                                    type="button"
                                                    className="p-1 text-neutral-300 hover:text-yellow-400 focus:outline-none transition-colors"
                                                    onMouseEnter={() => setHoverRating(star)}
                                                    onMouseLeave={() => setHoverRating(0)}
                                                    onClick={() => setData('rating', star)}
                                                >
                                                    <Star
                                                        className={`w-7 h-7 ${(hoverRating || data.rating) >= star ? 'text-yellow-400 fill-yellow-400' : ''}`}
                                                    />
                                                </button>
                                            ))}
                                            <span className="ml-2 text-sm font-semibold text-neutral-600 dark:text-neutral-300">
                                                {data.rating} de 5
                                            </span>
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="comment">Tu Comentario o ReseÃ±a (MÃ­nimo 50 caracteres)</Label>
                                        <Textarea
                                            id="comment"
                                            rows={5}
                                            value={data.comment}
                                            onChange={e => setData('comment', e.target.value)}
                                            placeholder="Â¿QuÃ© te parecieron los simuladores, las clases y las explicaciones? CuÃ©ntanos..."
                                            required
                                        />
                                        {errors.comment && <p className="text-xs text-red-500">{errors.comment}</p>}
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium"
                                    >
                                        <Send className="w-4 h-4 mr-2" />
                                        {processing ? 'Enviando...' : 'Publicar mi opiniÃ³n'}
                                    </Button>
                                </CardContent>
                            </form>
                        </Card>
                    </div>

                    {/* Previous reviews */}
                    <div className="md:col-span-6 space-y-4">
                        <h2 className="text-lg font-bold text-neutral-900 dark:text-neutral-100">
                            Tus ReseÃ±as Enviadas
                        </h2>

                        {reviews.length === 0 ? (
                            <Card className="p-8 text-center text-neutral-400">
                                AÃºn no has enviado ninguna reseÃ±a. Â¡Nos encantarÃ­a conocer tu experiencia!
                            </Card>
                        ) : (
                            reviews.map((rev) => (
                                <Card key={rev.id} className="p-5 space-y-2 border-neutral-200/80 dark:border-neutral-800">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-1">
                                            {[1, 2, 3, 4, 5].map((s) => (
                                                <Star
                                                    key={s}
                                                    className={`w-4 h-4 ${rev.rating >= s ? 'text-yellow-400 fill-yellow-400' : 'text-neutral-300'}`}
                                                />
                                            ))}
                                        </div>
                                        <Badge variant={rev.visible ? "default" : "secondary"} className="text-xs">
                                            {rev.visible ? "Visible en Landing" : "Pendiente"}
                                        </Badge>
                                    </div>
                                    <p className="text-sm text-neutral-700 dark:text-neutral-300 italic">
                                        "{rev.comment}"
                                    </p>
                                    <p className="text-xs text-neutral-400">
                                        {new Date(rev.created_at).toLocaleDateString()}
                                    </p>
                                </Card>
                            ))
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

Opinion.layout = (page: any) => (
    <AppLayout breadcrumbs={[
        { title: 'Panel de Alumno', href: '/alumno' },
        { title: 'Tu OpiniÃ³n', href: '#' },
    ]}>
        {page}
    </AppLayout>
);
