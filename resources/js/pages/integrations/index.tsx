import { Head, router, usePage } from '@inertiajs/react';
import { Link2, Unplug } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { destroy, index } from '@/routes/integrations';
import { connect } from '@/routes/integrations/mercado-livre';

type Props = {
    connection: {
        id: number;
        nickname: string | null;
        external_user_id: string;
        status: string;
        connected_at: string | null;
    } | null;
    canManage: boolean;
    configured: boolean;
};

export default function Integrations({
    connection,
    canManage,
    configured,
}: Props) {
    const { currentTenant, errors } = usePage().props;
    const connected = connection?.status === 'connected';
    return (
        <>
            <Head title="Integrações" />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-8">
                <Heading
                    title="Integrações"
                    description="Conecte os marketplaces da sua operação."
                />
                <section className="space-y-5 rounded-xl border bg-card p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold">Mercado Livre</h2>
                        <span className="rounded-full bg-muted px-3 py-1 text-sm">
                            {connected
                                ? 'Conectado'
                                : connection?.status ===
                                    'reauthorization_required'
                                  ? 'Autorize novamente'
                                  : 'Não conectado'}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Autorize o RoxCommerce a acessar sua conta para preparar
                        a sincronização dos produtos.
                    </p>
                    {connected && (
                        <p className="text-sm">
                            Conta:{' '}
                            <strong>
                                {connection.nickname ??
                                    connection.external_user_id}
                            </strong>
                        </p>
                    )}
                    {!configured && (
                        <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                            A conexão está sendo preparada pelo administrador do
                            RoxCommerce.
                        </p>
                    )}
                    <InputError message={errors.connection} />
                    {canManage && (
                        <div className="flex flex-wrap gap-3">
                            <Button
                                disabled={!configured}
                                onClick={() =>
                                    router.post(
                                        connect.url(currentTenant?.slug),
                                    )
                                }
                            >
                                <Link2 />
                                {connected
                                    ? 'Reconectar conta'
                                    : 'Conectar conta do Mercado Livre'}
                            </Button>
                            {connection &&
                                connection.status !== 'disconnected' && (
                                    <Button
                                        variant="outline"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'Desconectar esta conta do RoxCommerce? O histórico será preservado.',
                                                )
                                            )
                                                router.delete(
                                                    destroy.url({
                                                        current_tenant:
                                                            currentTenant?.slug,
                                                        connection:
                                                            connection.id,
                                                    }),
                                                );
                                        }}
                                    >
                                        <Unplug />
                                        Desconectar
                                    </Button>
                                )}
                        </div>
                    )}
                    <p className="text-xs text-muted-foreground">
                        A autorização é feita no próprio Mercado Livre. O
                        RoxCommerce não solicita sua senha.
                    </p>
                </section>
            </div>
        </>
    );
}

Integrations.layout = (props: { currentTenant?: { slug: string } | null }) => ({
    breadcrumbs: [
        { title: 'Integrações', href: index(props.currentTenant?.slug) },
    ],
});
