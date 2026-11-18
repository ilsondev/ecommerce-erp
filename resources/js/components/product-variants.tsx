import { useForm, useHttp, usePage } from '@inertiajs/react';
import { Barcode, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { internalBarcode } from '@/routes/products';
import { update } from '@/routes/products/variants';
import type { Product, ProductVariant, DomainOption } from '@/types/products';

type VariantRow = {
    id: number | null;
    color_value_id: number | null;
    size_value_id: number | null;
    sku: string;
    color: string;
    size: string;
    barcode: string;
    price: string;
    is_active: boolean;
};

export default function ProductVariants({
    product,
    variants,
    canManage,
    colors: colorOptions,
    sizes: sizeOptions,
}: {
    product: Product;
    variants: ProductVariant[];
    canManage: boolean;
    colors: DomainOption[];
    sizes: DomainOption[];
}) {
    const { currentTenant } = usePage().props;
    const form = useForm<{
        variants: VariantRow[];
        stock_destination_index: string;
    }>({
        variants: variants.map((variant) => ({
            id: variant.id,
            color_value_id: variant.color_value_id,
            size_value_id: variant.size_value_id,
            sku: variant.sku,
            color: variant.color ?? '',
            size: variant.size ?? '',
            barcode: variant.barcode ?? '',
            price: variant.price ?? '',
            is_active: variant.is_active,
        })),
        stock_destination_index: '',
    });
    const generator = useHttp<Record<string, never>, { barcode: string }>({});
    const [colors, setColors] = useState('');
    const [sizes, setSizes] = useState('');
    const [error, setError] = useState('');
    const errors = form.errors as Record<string, string | undefined>;
    const fieldClass =
        'h-9 w-full min-w-24 rounded-md border border-input bg-transparent px-2 text-sm';

    function changeRow(index: number, patch: Partial<VariantRow>) {
        form.setData(
            'variants',
            form.data.variants.map((row, rowIndex) =>
                rowIndex === index ? { ...row, ...patch } : row,
            ),
        );
    }

    function generateGrid() {
        const parse = (value: string) => [
            ...new Set(
                value
                    .split(',')
                    .map((part) => part.trim())
                    .filter(Boolean),
            ),
        ];
        const colorValues = parse(colors);
        const sizeValues = parse(sizes);
        if (colorValues.length === 0 && sizeValues.length === 0) {
            setError('Informe cores ou tamanhos separados por vírgula.');
            return;
        }
        const rows = [...form.data.variants];
        const normalize = (value: string) =>
            value.trim().toLocaleLowerCase('pt-BR');
        for (const color of colorValues.length ? colorValues : ['']) {
            for (const size of sizeValues.length ? sizeValues : ['']) {
                if (
                    rows.some(
                        (row) =>
                            normalize(row.color) === normalize(color) &&
                            normalize(row.size) === normalize(size),
                    )
                )
                    continue;
                const suffix = [color, size]
                    .filter(Boolean)
                    .join('-')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-zA-Z0-9-]+/g, '-')
                    .toUpperCase();
                let sku = `${product.sku.slice(0, 60)}-${suffix.slice(0, 30)}`;
                if (rows.some((row) => normalize(row.sku) === normalize(sku)))
                    sku += `-${rows.length + 1}`;
                rows.push({
                    id: null,
                    color_value_id:
                        colorOptions.find(
                            (option) =>
                                normalize(option.name) === normalize(color),
                        )?.id ?? null,
                    size_value_id:
                        sizeOptions.find(
                            (option) =>
                                normalize(option.name) === normalize(size),
                        )?.id ?? null,
                    sku,
                    color,
                    size,
                    barcode: '',
                    price: '',
                    is_active: true,
                });
            }
        }
        if (rows.length > 200) {
            setError(
                'A grade pode ter até 200 combinações. Gere uma seleção menor.',
            );
            return;
        }
        form.setData('variants', rows);
        setError('');
    }

    async function generateBarcode(index: number) {
        if (!currentTenant) return;
        setError('');
        try {
            const response = await generator.post(
                internalBarcode.url(currentTenant.slug),
            );
            changeRow(index, { barcode: response.barcode });
        } catch {
            setError('Não foi possível gerar o EAN interno. Tente novamente.');
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(
            update.url({
                current_tenant: currentTenant?.slug,
                product: product.id,
            }),
            { preserveScroll: true },
        );
    }

    return (
        <section className="space-y-5 rounded-xl border bg-card p-6">
            <div>
                <h2 className="font-semibold">Grade de variações</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Um produto, com estoque e SKU por combinação. Use o nome
                    comercial da cor e selecione seu equivalente padronizado do
                    sistema. O preço em branco usa o preço padrão do produto.
                </p>
            </div>
            <form onSubmit={submit} className="space-y-5">
                <fieldset
                    disabled={
                        !canManage || form.processing || generator.processing
                    }
                    className="space-y-5"
                >
                    {canManage && (
                        <div className="grid items-end gap-3 rounded-lg bg-muted/30 p-4 sm:grid-cols-[1fr_1fr_auto]">
                            <div className="space-y-2">
                                <Label htmlFor="variant-colors">Cores</Label>
                                <Input
                                    id="variant-colors"
                                    value={colors}
                                    onChange={(event) =>
                                        setColors(event.target.value)
                                    }
                                    placeholder="Preto, Azul, Rosa"
                                    maxLength={1000}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="variant-sizes">Tamanhos</Label>
                                <Input
                                    id="variant-sizes"
                                    value={sizes}
                                    onChange={(event) =>
                                        setSizes(event.target.value)
                                    }
                                    placeholder="P, M, G, GG"
                                    maxLength={1000}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={generateGrid}
                            >
                                <Plus />
                                Gerar combinações
                            </Button>
                            <p className="text-xs text-muted-foreground sm:col-span-3">
                                Separe os valores por vírgula. Novas combinações
                                são adicionadas sem substituir as existentes.
                            </p>
                        </div>
                    )}
                    <InputError message={error || errors.variants} />
                    {(colorOptions.length === 0 ||
                        sizeOptions.length === 0) && (
                        <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                            As opções padronizadas dependem da importação dos
                            domínios oficiais e da categoria salva no produto.
                            Não é possível salvar uma cor ou tamanho sem seu
                            valor padronizado.
                        </p>
                    )}
                    {form.data.variants.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Produto sem grade. O estoque é controlado
                            diretamente no produto.
                        </p>
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <caption className="pb-3 text-left text-xs text-muted-foreground">
                                        {form.data.variants.length} combinações.
                                        Salve a grade antes de movimentar o
                                        estoque. EANs internos não devem ser
                                        enviados como GTIN oficial.
                                    </caption>
                                    <thead className="border-b text-muted-foreground">
                                        <tr>
                                            {[
                                                'Cor comercial / tamanho',
                                                'Valores padronizados',
                                                'SKU',
                                                'EAN/GTIN',
                                                'Preço (R$)',
                                                'Estoque',
                                                'Ativa',
                                            ].map((label) => (
                                                <th
                                                    key={label}
                                                    className="px-2 py-3 font-medium"
                                                >
                                                    {label}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {form.data.variants.map(
                                            (row, index) => (
                                                <tr
                                                    key={
                                                        row.id ?? `new-${index}`
                                                    }
                                                    className={
                                                        row.is_active
                                                            ? ''
                                                            : 'bg-muted/40'
                                                    }
                                                >
                                                    <td className="space-y-2 px-2 py-3">
                                                        <span className="block min-w-28 font-medium">
                                                            {[
                                                                row.color,
                                                                row.size,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' / ')}
                                                        </span>
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `variants.${index}.color`
                                                                ] ||
                                                                errors[
                                                                    `variants.${index}.size`
                                                                ] ||
                                                                errors[
                                                                    `variants.${index}.id`
                                                                ]
                                                            }
                                                        />
                                                    </td>
                                                    <td className="space-y-2 px-2 py-3">
                                                        {row.color && (
                                                            <>
                                                                <select
                                                                    className={
                                                                        fieldClass
                                                                    }
                                                                    aria-label={`Cor padronizada ${row.color} ${row.size}`}
                                                                    value={
                                                                        row.color_value_id ??
                                                                        ''
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        changeRow(
                                                                            index,
                                                                            {
                                                                                color_value_id:
                                                                                    Number(
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                    ) ||
                                                                                    null,
                                                                            },
                                                                        )
                                                                    }
                                                                    required={
                                                                        row.is_active
                                                                    }
                                                                >
                                                                    <option value="">
                                                                        Selecione
                                                                        a cor
                                                                    </option>
                                                                    {colorOptions.map(
                                                                        (
                                                                            option,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    option.id
                                                                                }
                                                                                value={
                                                                                    option.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    option.name
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                                <InputError
                                                                    message={
                                                                        errors[
                                                                            `variants.${index}.color_value_id`
                                                                        ]
                                                                    }
                                                                />
                                                            </>
                                                        )}
                                                        {row.size && (
                                                            <>
                                                                <select
                                                                    className={
                                                                        fieldClass
                                                                    }
                                                                    aria-label={`Tamanho padronizado ${row.color} ${row.size}`}
                                                                    value={
                                                                        row.size_value_id ??
                                                                        ''
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        changeRow(
                                                                            index,
                                                                            {
                                                                                size_value_id:
                                                                                    Number(
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                    ) ||
                                                                                    null,
                                                                            },
                                                                        )
                                                                    }
                                                                    required={
                                                                        row.is_active
                                                                    }
                                                                >
                                                                    <option value="">
                                                                        Selecione
                                                                        o
                                                                        tamanho
                                                                    </option>
                                                                    {sizeOptions.map(
                                                                        (
                                                                            option,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    option.id
                                                                                }
                                                                                value={
                                                                                    option.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    option.name
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                                <InputError
                                                                    message={
                                                                        errors[
                                                                            `variants.${index}.size_value_id`
                                                                        ]
                                                                    }
                                                                />
                                                            </>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-3">
                                                        <input
                                                            aria-label={`SKU ${row.color} ${row.size}`}
                                                            className={
                                                                fieldClass
                                                            }
                                                            value={row.sku}
                                                            maxLength={100}
                                                            required={
                                                                row.is_active
                                                            }
                                                            onChange={(event) =>
                                                                changeRow(
                                                                    index,
                                                                    {
                                                                        sku: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `variants.${index}.sku`
                                                                ]
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-2 py-3">
                                                        <div className="flex min-w-48 gap-1">
                                                            <input
                                                                aria-label={`EAN ${row.color} ${row.size}`}
                                                                className={
                                                                    fieldClass
                                                                }
                                                                value={
                                                                    row.barcode
                                                                }
                                                                maxLength={14}
                                                                inputMode="numeric"
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    changeRow(
                                                                        index,
                                                                        {
                                                                            barcode:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                            {canManage && (
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label={`Gerar EAN interno ${row.color} ${row.size}`}
                                                                    title="Gerar EAN apenas para uso interno"
                                                                    onClick={() => {
                                                                        void generateBarcode(
                                                                            index,
                                                                        );
                                                                    }}
                                                                >
                                                                    <Barcode />
                                                                </Button>
                                                            )}
                                                        </div>
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `variants.${index}.barcode`
                                                                ]
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-2 py-3">
                                                        <input
                                                            aria-label={`Preço ${row.color} ${row.size}`}
                                                            className={
                                                                fieldClass
                                                            }
                                                            type="number"
                                                            min="0"
                                                            max="9999999999.99"
                                                            step="0.01"
                                                            value={row.price}
                                                            placeholder={
                                                                product.price
                                                            }
                                                            onChange={(event) =>
                                                                changeRow(
                                                                    index,
                                                                    {
                                                                        price: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `variants.${index}.price`
                                                                ]
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-2 py-3 tabular-nums">
                                                        {variants.find(
                                                            (variant) =>
                                                                variant.id ===
                                                                row.id,
                                                        )?.stock_quantity ?? 0}
                                                    </td>
                                                    <td className="px-2 py-3">
                                                        <div className="flex items-center gap-3">
                                                            <input
                                                                type="checkbox"
                                                                aria-label={`Variação ativa ${row.color} ${row.size}`}
                                                                checked={
                                                                    row.is_active
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    changeRow(
                                                                        index,
                                                                        {
                                                                            is_active:
                                                                                event
                                                                                    .target
                                                                                    .checked,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                            {row.id === null &&
                                                                canManage && (
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        aria-label={`Remover combinação ${row.color} ${row.size}`}
                                                                        onClick={() => {
                                                                            form.setData(
                                                                                'variants',
                                                                                form.data.variants.filter(
                                                                                    (
                                                                                        _,
                                                                                        rowIndex,
                                                                                    ) =>
                                                                                        rowIndex !==
                                                                                        index,
                                                                                ),
                                                                            );
                                                                            form.setData(
                                                                                'stock_destination_index',
                                                                                '',
                                                                            );
                                                                        }}
                                                                    >
                                                                        <Trash2 />
                                                                    </Button>
                                                                )}
                                                        </div>
                                                        <InputError
                                                            message={
                                                                errors[
                                                                    `variants.${index}.is_active`
                                                                ]
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            {variants.length === 0 &&
                                product.stock_quantity > 0 && (
                                    <div className="space-y-2 rounded-lg border p-4">
                                        <Label htmlFor="stock-destination">
                                            Em qual variação estão as{' '}
                                            {product.stock_quantity} unidades
                                            atuais?
                                        </Label>
                                        <select
                                            id="stock-destination"
                                            className={fieldClass}
                                            value={
                                                form.data
                                                    .stock_destination_index
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'stock_destination_index',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        >
                                            <option value="">
                                                Selecione uma combinação
                                            </option>
                                            {form.data.variants.map(
                                                (row, index) =>
                                                    row.is_active && (
                                                        <option
                                                            key={index}
                                                            value={index}
                                                        >
                                                            {[
                                                                row.color,
                                                                row.size,
                                                                row.sku,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' / ')}
                                                        </option>
                                                    ),
                                            )}
                                        </select>
                                        <p className="text-xs text-muted-foreground">
                                            O total será preservado. Se o saldo
                                            estiver dividido entre combinações,
                                            ajuste as quantidades no estoque
                                            depois de salvar a grade.
                                        </p>
                                        <InputError
                                            message={
                                                errors.stock_destination_index
                                            }
                                        />
                                    </div>
                                )}
                            {canManage && (
                                <>
                                    <p className="text-xs text-muted-foreground">
                                        Variações salvas são preservadas no
                                        histórico. Para deixar de vendê-las,
                                        zere o saldo e desmarque Ativa. Para
                                        trocar cor ou tamanho, adicione uma nova
                                        combinação.
                                    </p>
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {form.processing
                                            ? 'Salvando…'
                                            : 'Salvar grade'}
                                    </Button>
                                </>
                            )}
                        </>
                    )}
                </fieldset>
            </form>
        </section>
    );
}
