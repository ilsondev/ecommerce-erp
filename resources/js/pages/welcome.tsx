import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Boxes, Package, Store } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

export default function Welcome() {
    const { auth, currentTenant, name } = usePage().props;

    return (
        <>
            <Head title={name} />
            <div className="min-h-svh bg-background text-foreground">
                <header className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-6">
                    <Link href={home()} className="flex items-center">
                        <AppLogo />
                    </Link>
                    {auth.user && currentTenant ? (
                        <Button asChild>
                            <Link href={dashboard(currentTenant.slug)}>
                                Acessar minha operação <ArrowRight />
                            </Link>
                        </Button>
                    ) : (
                        <Button variant="outline" asChild>
                            <Link href={login()}>Entrar</Link>
                        </Button>
                    )}
                </header>
                <main className="mx-auto max-w-6xl px-6 py-20 md:py-28">
                    <div className="max-w-3xl space-y-6">
                        <p className="text-sm font-medium text-violet-700 dark:text-violet-400">
                            GESTÃO PARA O SEU COMÉRCIO
                        </p>
                        <h1 className="text-4xl leading-tight font-semibold tracking-tight md:text-6xl">
                            Sua operação organizada. Seu comércio pronto para
                            crescer.
                        </h1>
                        <p className="max-w-2xl text-lg text-muted-foreground">
                            O RoxCommerce reúne catálogo, imagens e controle de
                            estoque em um só lugar, com uma base preparada para
                            conectar seus marketplaces.
                        </p>
                        {!auth.user && (
                            <Button size="lg" asChild>
                                <Link href={register()}>
                                    Criar minha conta <ArrowRight />
                                </Link>
                            </Button>
                        )}
                    </div>
                    <div className="mt-20 grid gap-6 md:grid-cols-3">
                        <div className="space-y-3 rounded-xl border p-6">
                            <Package className="size-6 text-violet-600 dark:text-violet-400" />
                            <h2 className="font-semibold">
                                Catálogo centralizado
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Organize seus produtos, preços, SKUs e imagens
                                da sua operação.
                            </p>
                        </div>
                        <div className="space-y-3 rounded-xl border p-6">
                            <Boxes className="size-6 text-violet-600 dark:text-violet-400" />
                            <h2 className="font-semibold">
                                Estoque com histórico
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Acompanhe entradas, saídas e o saldo disponível
                                de cada produto.
                            </p>
                        </div>
                        <div className="space-y-3 rounded-xl border p-6">
                            <Store className="size-6 text-violet-600 dark:text-violet-400" />
                            <h2 className="font-semibold">
                                Pronto para evoluir
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Uma estrutura preparada para integrar
                                marketplaces, começando pelo Mercado Livre.
                            </p>
                        </div>
                    </div>
                </main>
            </div>
        </>
    );
}
