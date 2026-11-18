import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import ProductForm from '@/components/product-form';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/products';
import type { TenantPricingSettings } from '@/types';
import type { DomainOption } from '@/types/products';

export default function CreateProduct({
    categories,
    pricingSettings,
}: {
    categories: DomainOption[];
    pricingSettings: TenantPricingSettings;
}) {
    const { currentTenant } = usePage().props;
    return (
        <>
            <Head title="Novo produto" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-8">
                <Button variant="ghost" asChild className="w-fit">
                    <Link href={index(currentTenant?.slug)}>
                        <ArrowLeft /> Produtos
                    </Link>
                </Button>
                <Heading
                    title="Novo produto"
                    description="Cadastre seu produto, simule a precificação para o Mercado Livre e depois monte a grade de cores/tamanhos, imagens e estoque."
                />
                <div className="rounded-xl border bg-card p-6">
                    <ProductForm
                        categories={categories}
                        pricingSettings={pricingSettings}
                    />
                </div>
            </div>
        </>
    );
}

CreateProduct.layout = (props: {
    currentTenant?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        { title: 'Produtos', href: index(props.currentTenant?.slug) },
        { title: 'Novo produto', href: '' },
    ],
});
