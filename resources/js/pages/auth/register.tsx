import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { slugify } from '@/lib/tenancy';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RegisterForm {
    [key: string]: string;
    name: string;
    store_name: string;
    store_slug: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export default function Register({ centralDomain }: { centralDomain: string }) {
    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        store_name: '',
        store_slug: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const [slugTouched, setSlugTouched] = useState(false);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const handleStoreName = (value: string) => {
        setData({
            ...data,
            store_name: value,
            store_slug: slugTouched ? data.store_slug : slugify(value),
        });
    };

    const handleSlug = (value: string) => {
        setSlugTouched(true);
        setData('store_slug', slugify(value));
    };

    return (
        <AuthLayout
            title="Crea tu tienda"
            description="Empieza con 14 días de prueba. No necesitas tarjeta."
        >
            <Head title="Crear cuenta" />
            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Tu nombre</Label>
                        <Input
                            id="name"
                            type="text"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            disabled={processing}
                            placeholder="Nombre y apellido"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="store_name">Nombre de la tienda</Label>
                        <Input
                            id="store_name"
                            type="text"
                            required
                            tabIndex={2}
                            autoComplete="organization"
                            value={data.store_name}
                            onChange={(e) => handleStoreName(e.target.value)}
                            disabled={processing}
                            placeholder="Mi Tienda"
                        />
                        <InputError message={errors.store_name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="store_slug">Subdominio</Label>
                        <div className="flex items-center gap-2">
                            <Input
                                id="store_slug"
                                type="text"
                                required
                                tabIndex={3}
                                autoComplete="off"
                                spellCheck={false}
                                value={data.store_slug}
                                onChange={(e) => handleSlug(e.target.value)}
                                disabled={processing}
                                placeholder="mi-tienda"
                                className="flex-1"
                            />
                            <span className="text-muted-foreground text-sm whitespace-nowrap">.{centralDomain}</span>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Tu tienda será {data.store_slug || 'tu-tienda'}.{centralDomain}
                        </p>
                        <InputError message={errors.store_slug} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Correo electrónico</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            tabIndex={4}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            disabled={processing}
                            placeholder="tu@correo.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Contraseña</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={5}
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            disabled={processing}
                            placeholder="Mínimo 8 caracteres"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Confirmar contraseña</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            tabIndex={6}
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            disabled={processing}
                            placeholder="Repite la contraseña"
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>

                    <Button type="submit" className="mt-2 w-full" tabIndex={7} disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Crear cuenta y tienda
                    </Button>
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    ¿Ya tienes cuenta?{' '}
                    <TextLink href={route('login')} tabIndex={8}>
                        Inicia sesión
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
