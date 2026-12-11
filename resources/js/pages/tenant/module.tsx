import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import TenantLayout from '@/layouts/tenant-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Construction } from 'lucide-react';

interface ModuleProps {
    title: string;
    description: string;
}

export default function TenantModule({ title, description }: ModuleProps) {
    const page = usePage();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Panel',
            href: '/app',
        },
        {
            title,
            href: page.url,
        },
    ];

    return (
        <TenantLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="flex flex-1 items-center justify-center p-4">
                <Card className="w-full max-w-xl">
                    <CardHeader>
                        <div className="bg-muted mb-2 flex size-11 items-center justify-center rounded-lg border">
                            <Construction className="size-5" />
                        </div>
                        <CardTitle>{title}</CardTitle>
                        <CardDescription>{description}</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <p className="text-muted-foreground text-sm">
                            Este módulo se construye en la siguiente tanda de la Fase 2. La navegación y el aislamiento por
                            tienda ya están listos.
                        </p>
                        <Button asChild variant="outline" className="w-fit">
                            <Link href="/app">
                                <ArrowLeft className="size-4" />
                                Volver al panel
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </TenantLayout>
    );
}
