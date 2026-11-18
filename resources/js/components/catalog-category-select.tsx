import { useHttp, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { categories as categoryRoute } from '@/routes/catalog';
import type { DomainOption } from '@/types/products';

export default function CatalogCategorySelect({
    value,
    options,
    onChange,
}: {
    value: string;
    options: DomainOption[];
    onChange: (value: string) => void;
}) {
    const { currentTenant } = usePage().props;
    const [choices, setChoices] = useState(options);
    const [search, setSearch] = useState('');
    const [error, setError] = useState('');
    const request = useHttp<
        Record<string, never>,
        { categories: DomainOption[] }
    >({});
    async function findCategories() {
        setError('');
        try {
            const result = await request.get(
                categoryRoute.url(currentTenant?.slug, {
                    query: { search, selected: value || undefined },
                }),
            );
            setChoices(result.categories);
        } catch {
            setError('Não foi possível buscar as categorias. Tente novamente.');
        }
    }
    return (
        <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="catalog-category">Categoria do produto</Label>
            <div className="flex gap-2">
                <Input
                    aria-label="Buscar categoria do catálogo"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Busque por legging, top, shorts…"
                    maxLength={100}
                />
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        void findCategories();
                    }}
                    disabled={request.processing}
                >
                    {request.processing ? 'Buscando…' : 'Buscar'}
                </Button>
            </div>
            <select
                id="catalog-category"
                className="h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">Sem categoria — cadastro em preparação</option>
                {choices.map((category) => (
                    <option key={category.id} value={category.id}>
                        {category.name}
                    </option>
                ))}
            </select>
            <p className="text-xs text-muted-foreground">
                Categorias do catálogo central do RoxCommerce. A integração usa
                os vínculos oficiais de cada marketplace.
            </p>
            {choices.length === 0 && (
                <p className="text-xs text-muted-foreground">
                    Nenhuma categoria disponível. A importação do catálogo
                    oficial precisa ser concluída.
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
