import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Calculator,
    Check,
    ChevronDown,
    ChevronUp,
    Settings2,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    calculateScenarioBreakdown,
    calculateSuggestedScenario,
    parseNumber,
    parsePricingSettings,
} from '@/lib/mercado-livre-pricing';
import type { ScenarioBreakdown } from '@/lib/mercado-livre-pricing';
import { edit as editTenant } from '@/routes/tenants';
import type { TenantPricingSettings } from '@/types';

const currencyFormatter = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

function formatBrl(value: number): string {
    return currencyFormatter.format(value);
}

function formatPct(value: number): string {
    return `${value.toFixed(2).replace('.', ',')}%`;
}

type Props = {
    pricingSettings: TenantPricingSettings;
    costPrice: string;
    shippingCost: string;
    packagingCost: string;
    currentSalePrice: string;
    disabled?: boolean;
    onCostPriceChange: (value: string) => void;
    onShippingCostChange: (value: string) => void;
    onPackagingCostChange: (value: string) => void;
    onApplyPrice: (price: string) => void;
};

export default function MercadoLivrePricingSimulator({
    pricingSettings,
    costPrice,
    shippingCost,
    packagingCost,
    currentSalePrice,
    disabled = false,
    onCostPriceChange,
    onShippingCostChange,
    onPackagingCostChange,
    onApplyPrice,
}: Props) {
    const { currentTenant } = usePage().props;
    const parsedDefaults = parsePricingSettings(pricingSettings);

    const [targetMargin, setTargetMargin] = useState<string>(
        pricingSettings.default_target_margin ?? '15.00',
    );
    const [manualPrice, setManualPrice] = useState<string>(
        currentSalePrice || '119.90',
    );
    const [showAdvanced, setShowAdvanced] = useState<boolean>(
        Boolean(shippingCost || packagingCost),
    );
    const [appliedColumn, setAppliedColumn] = useState<string | null>(null);

    const numericCostPrice = Math.max(0, parseNumber(costPrice, 0));
    const numericTargetMargin = Math.max(
        0,
        parseNumber(targetMargin, parsedDefaults.defaultTargetMargin),
    );
    const numericShippingCost =
        shippingCost.trim() !== ''
            ? Math.max(0, parseNumber(shippingCost, 0))
            : parsedDefaults.freeShippingCost;
    const numericPackagingCost =
        packagingCost.trim() !== ''
            ? Math.max(0, parseNumber(packagingCost, 0))
            : parsedDefaults.defaultPackagingCost;
    const numericManualPrice = Math.max(0, parseNumber(manualPrice, 0));

    const baseParams = {
        costPrice: numericCostPrice,
        packagingCost: numericPackagingCost,
        freeShippingCost: numericShippingCost,
        fixedFeeBelowThreshold: parsedDefaults.fixedFeeBelowThreshold,
        freeShippingThreshold: parsedDefaults.freeShippingThreshold,
        taxRate: parsedDefaults.taxRate,
        targetMarginRate: numericTargetMargin,
    };

    const classicResult = calculateSuggestedScenario({
        ...baseParams,
        commissionRate: parsedDefaults.classicFeeRate,
    });

    const premiumResult = calculateSuggestedScenario({
        ...baseParams,
        commissionRate: parsedDefaults.premiumFeeRate,
    });

    const manualClassicBreakdown = calculateScenarioBreakdown({
        ...baseParams,
        salePrice: numericManualPrice,
        commissionRate: parsedDefaults.classicFeeRate,
    });

    const manualPremiumBreakdown = calculateScenarioBreakdown({
        ...baseParams,
        salePrice: numericManualPrice,
        commissionRate: parsedDefaults.premiumFeeRate,
    });

    function handleApplyPrice(price: number, columnKey: string) {
        const formatted = price.toFixed(2);
        onApplyPrice(formatted);
        setAppliedColumn(columnKey);
        window.setTimeout(() => {
            setAppliedColumn((prev) => (prev === columnKey ? null : prev));
        }, 2000);
    }

    const trapZoneWarnings: string[] = [];
    if (classicResult.breakdown?.isInTrapZone) {
        trapZoneWarnings.push(
            `O preço sugerido no Clássico (${formatBrl(classicResult.breakdown.salePrice)}) caiu na zona de armadilha (entre ${formatBrl(classicResult.breakdown.trapZoneThreshold)} e ${formatBrl(classicResult.breakdown.trapZoneUpperLimit)}), onde o frete grátis obrigatório passa a incidir.`,
        );
    }
    if (premiumResult.breakdown?.isInTrapZone) {
        trapZoneWarnings.push(
            `O preço sugerido no Premium (${formatBrl(premiumResult.breakdown.salePrice)}) caiu na zona de armadilha (entre ${formatBrl(premiumResult.breakdown.trapZoneThreshold)} e ${formatBrl(premiumResult.breakdown.trapZoneUpperLimit)}), onde o frete grátis obrigatório passa a incidir.`,
        );
    }
    if (manualClassicBreakdown.isInTrapZone && numericManualPrice > 0) {
        trapZoneWarnings.push(
            `O preço manual simulado (${formatBrl(numericManualPrice)}) está na zona de armadilha (entre ${formatBrl(manualClassicBreakdown.trapZoneThreshold)} e ${formatBrl(manualClassicBreakdown.trapZoneUpperLimit)}). A partir de ${formatBrl(manualClassicBreakdown.trapZoneThreshold)} você paga o Frete Grátis (${formatBrl(numericShippingCost)}) em vez da Taxa Fixa (${formatBrl(parsedDefaults.fixedFeeBelowThreshold)}), o que corrói drasticamente a margem líquida.`,
        );
    }

    const thresholdCrossWarnings = [
        classicResult.crossedThresholdWarning
            ? `Clássico: ${classicResult.crossedThresholdWarning}`
            : null,
        premiumResult.crossedThresholdWarning
            ? `Premium: ${premiumResult.crossedThresholdWarning}`
            : null,
    ].filter(Boolean) as string[];

    return (
        <div
            data-test="ml-pricing-simulator"
            className="space-y-5 rounded-xl border bg-muted/20 p-4 sm:p-5"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <Calculator className="size-4 text-primary" />
                        <h3 className="text-sm font-semibold sm:text-base">
                            Simulador de Precificação e Margem — Mercado Livre
                        </h3>
                        <Badge variant="secondary" className="text-xs">
                            Cálculo Reverso por Divisor
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Simule o preço ideal com base no custo, impostos (
                        {formatPct(parsedDefaults.taxRate)}), comissões ML (
                        {formatPct(parsedDefaults.classicFeeRate)} Clássico /{' '}
                        {formatPct(parsedDefaults.premiumFeeRate)} Premium) e
                        regra de frete de{' '}
                        {formatBrl(parsedDefaults.freeShippingThreshold)}.
                    </p>
                </div>

                {currentTenant && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        asChild
                        className="h-8 text-xs"
                    >
                        <Link href={editTenant(currentTenant.slug)}>
                            <Settings2 className="size-3.5" />
                            Regras do Tenant
                        </Link>
                    </Button>
                )}
            </div>

            {/* Primary Simulation Inputs */}
            <div className="grid gap-4 rounded-lg border bg-card p-4 sm:grid-cols-2 lg:grid-cols-3">
                <div className="grid gap-2">
                    <Label htmlFor="sim-cost-price">
                        Preço de Custo na Simulação (R$)
                    </Label>
                    <Input
                        id="sim-cost-price"
                        data-test="sim-cost-price-input"
                        type="number"
                        min="0"
                        max="9999999999.99"
                        step="0.01"
                        placeholder="0,00"
                        value={costPrice}
                        disabled={disabled}
                        onChange={(event) =>
                            onCostPriceChange(event.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        Sincronizado em tempo real com o custo do produto.
                    </p>
                </div>

                <div className="grid gap-2 sm:col-span-1 lg:col-span-2">
                    <div className="flex items-center justify-between gap-2">
                        <Label htmlFor="sim-target-margin">
                            Margem Líquida Desejada (%)
                        </Label>
                        <span className="text-xs font-semibold tabular-nums">
                            {formatPct(numericTargetMargin)}
                        </span>
                    </div>
                    <div className="flex items-center gap-3">
                        <input
                            id="sim-target-margin-slider"
                            type="range"
                            min="0"
                            max="60"
                            step="0.5"
                            value={Math.min(60, numericTargetMargin)}
                            onChange={(event) =>
                                setTargetMargin(event.target.value)
                            }
                            aria-label="Slider de margem líquida desejada"
                            className="h-2 flex-1 cursor-pointer appearance-none rounded-lg bg-muted accent-primary"
                        />
                        <Input
                            id="sim-target-margin"
                            data-test="sim-target-margin-input"
                            type="number"
                            min="0"
                            max="99.99"
                            step="0.1"
                            value={targetMargin}
                            onChange={(event) =>
                                setTargetMargin(event.target.value)
                            }
                            className="w-24 tabular-nums"
                        />
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                        <span>
                            Padrão do tenant:{' '}
                            {formatPct(parsedDefaults.defaultTargetMargin)}
                        </span>
                        <div className="flex gap-1.5">
                            {[10, 15, 20, 25, 30].map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() =>
                                        setTargetMargin(preset.toFixed(2))
                                    }
                                    className="rounded border px-1.5 py-0.5 text-[11px] font-medium hover:bg-muted"
                                >
                                    {preset}%
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Advanced Collapsible Toggle */}
                <div className="border-t pt-3 sm:col-span-2 lg:col-span-3">
                    <button
                        type="button"
                        onClick={() => setShowAdvanced((prev) => !prev)}
                        className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                    >
                        {showAdvanced ? (
                            <ChevronUp className="size-3.5" />
                        ) : (
                            <ChevronDown className="size-3.5" />
                        )}
                        Ajuste fino de Frete Grátis e Embalagem para este
                        produto (opcional)
                    </button>

                    {showAdvanced && (
                        <div className="mt-3 grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label
                                    htmlFor="product-shipping-cost"
                                    className="text-xs"
                                >
                                    Custo de Frete Grátis específico do produto
                                    (R$)
                                </Label>
                                <Input
                                    id="product-shipping-cost"
                                    data-test="product-shipping-cost-input"
                                    type="number"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    disabled={disabled}
                                    placeholder={`Padrão do tenant: ${parsedDefaults.freeShippingCost.toFixed(2)}`}
                                    value={shippingCost}
                                    onChange={(event) =>
                                        onShippingCostChange(event.target.value)
                                    }
                                />
                                <p className="text-[11px] text-muted-foreground">
                                    Usado quando o preço é ≥{' '}
                                    {formatBrl(
                                        parsedDefaults.freeShippingThreshold,
                                    )}
                                    . Em branco usa{' '}
                                    {formatBrl(parsedDefaults.freeShippingCost)}
                                    .
                                </p>
                            </div>

                            <div className="grid gap-1.5">
                                <Label
                                    htmlFor="product-packaging-cost"
                                    className="text-xs"
                                >
                                    Custo de Embalagem / Insumos específico (R$)
                                </Label>
                                <Input
                                    id="product-packaging-cost"
                                    data-test="product-packaging-cost-input"
                                    type="number"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    disabled={disabled}
                                    placeholder={`Padrão do tenant: ${parsedDefaults.defaultPackagingCost.toFixed(2)}`}
                                    value={packagingCost}
                                    onChange={(event) =>
                                        onPackagingCostChange(
                                            event.target.value,
                                        )
                                    }
                                />
                                <p className="text-[11px] text-muted-foreground">
                                    Caixa, fita, etiqueta deste item. Em branco
                                    usa{' '}
                                    {formatBrl(
                                        parsedDefaults.defaultPackagingCost,
                                    )}
                                    .
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Unfeasibility Alerts */}
            {(classicResult.status === 'unfeasible' ||
                premiumResult.status === 'unfeasible') && (
                <div
                    role="alert"
                    data-test="pricing-unfeasible-alert"
                    className="flex items-start gap-3 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-950/40 dark:text-red-200"
                >
                    <AlertTriangle className="mt-0.5 size-5 shrink-0 text-red-600 dark:text-red-400" />
                    <div className="space-y-1">
                        <p className="font-semibold">
                            Margem ou soma de taxas matematicamente inviável (≥
                            100%)
                        </p>
                        {classicResult.unfeasibleReason && (
                            <p className="text-xs">
                                <strong>Anúncio Clássico:</strong>{' '}
                                {classicResult.unfeasibleReason}
                            </p>
                        )}
                        {premiumResult.unfeasibleReason && (
                            <p className="text-xs">
                                <strong>Anúncio Premium:</strong>{' '}
                                {premiumResult.unfeasibleReason}
                            </p>
                        )}
                    </div>
                </div>
            )}

            {/* Trap Zone / Barrier R$ 79.00 Alerts */}
            {(trapZoneWarnings.length > 0 ||
                thresholdCrossWarnings.length > 0) && (
                <div
                    role="status"
                    data-test="pricing-trap-zone-alert"
                    className="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                    <div className="space-y-1">
                        <p className="font-semibold">
                            Atenção à Regra da Barreira de{' '}
                            {formatBrl(parsedDefaults.freeShippingThreshold)}{' '}
                            (Mercado Envios)
                        </p>
                        {trapZoneWarnings.map((warning, index) => (
                            <p key={`trap-${index}`}>{warning}</p>
                        ))}
                        {thresholdCrossWarnings.map((warning, index) => (
                            <p key={`cross-${index}`}>{warning}</p>
                        ))}
                    </div>
                </div>
            )}

            {/* Comparative Scenarios Table */}
            <div className="overflow-x-auto rounded-lg border bg-card">
                <table className="w-full min-w-[680px] text-left text-sm">
                    <thead className="border-b bg-muted/40 text-xs tracking-wider text-muted-foreground uppercase">
                        <tr>
                            <th className="px-4 py-3 font-semibold">
                                Composição do Preço
                            </th>
                            <th className="px-4 py-3 font-semibold">
                                <div className="flex items-center gap-1.5">
                                    <span>1. Anúncio Clássico</span>
                                    <Badge
                                        variant="outline"
                                        className="font-mono text-[10px]"
                                    >
                                        {formatPct(
                                            parsedDefaults.classicFeeRate,
                                        )}
                                    </Badge>
                                </div>
                                <span className="block text-[11px] font-normal text-muted-foreground normal-case">
                                    Sugerido p/ margem de{' '}
                                    {formatPct(numericTargetMargin)}
                                </span>
                            </th>
                            <th className="px-4 py-3 font-semibold">
                                <div className="flex items-center gap-1.5">
                                    <span>2. Anúncio Premium</span>
                                    <Badge
                                        variant="outline"
                                        className="font-mono text-[10px]"
                                    >
                                        {formatPct(
                                            parsedDefaults.premiumFeeRate,
                                        )}
                                    </Badge>
                                </div>
                                <span className="block text-[11px] font-normal text-muted-foreground normal-case">
                                    Sugerido p/ margem de{' '}
                                    {formatPct(numericTargetMargin)}
                                </span>
                            </th>
                            <th className="bg-primary/5 px-4 py-3 font-semibold">
                                <div className="flex items-center gap-1.5">
                                    <Sparkles className="size-3.5 text-primary" />
                                    <span>3. Simulação Personalizada</span>
                                </div>
                                <span className="block text-[11px] font-normal text-muted-foreground normal-case">
                                    Teste qualquer preço manual (Clássico vs
                                    Premium)
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y text-sm">
                        {/* Row 1: Preço de Venda Final */}
                        <tr className="bg-muted/15 font-medium">
                            <td className="px-4 py-3">
                                Preço de Venda Final (R$)
                            </td>
                            <td
                                className="px-4 py-3 text-base font-bold tabular-nums"
                                data-test="classic-suggested-price"
                            >
                                {classicResult.breakdown ? (
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span>
                                            {formatBrl(
                                                classicResult.breakdown
                                                    .salePrice,
                                            )}
                                        </span>
                                        {classicResult.breakdown
                                            .isInTrapZone && (
                                            <Badge
                                                variant="outline"
                                                className="border-amber-400 bg-amber-100/60 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                            >
                                                Zona R${' '}
                                                {
                                                    parsedDefaults.freeShippingThreshold
                                                }
                                            </Badge>
                                        )}
                                    </div>
                                ) : (
                                    <span className="text-xs font-normal text-red-600 dark:text-red-400">
                                        Inviável
                                    </span>
                                )}
                            </td>
                            <td
                                className="px-4 py-3 text-base font-bold tabular-nums"
                                data-test="premium-suggested-price"
                            >
                                {premiumResult.breakdown ? (
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span>
                                            {formatBrl(
                                                premiumResult.breakdown
                                                    .salePrice,
                                            )}
                                        </span>
                                        {premiumResult.breakdown
                                            .isInTrapZone && (
                                            <Badge
                                                variant="outline"
                                                className="border-amber-400 bg-amber-100/60 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                            >
                                                Zona R${' '}
                                                {
                                                    parsedDefaults.freeShippingThreshold
                                                }
                                            </Badge>
                                        )}
                                    </div>
                                ) : (
                                    <span className="text-xs font-normal text-red-600 dark:text-red-400">
                                        Inviável
                                    </span>
                                )}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5">
                                <div className="flex items-center gap-2">
                                    <Label
                                        htmlFor="manual-sim-price"
                                        className="sr-only"
                                    >
                                        Preço Manual (R$)
                                    </Label>
                                    <Input
                                        id="manual-sim-price"
                                        data-test="manual-sim-price-input"
                                        type="number"
                                        min="0"
                                        max="9999999999.99"
                                        step="0.01"
                                        value={manualPrice}
                                        onChange={(event) =>
                                            setManualPrice(event.target.value)
                                        }
                                        className="h-9 max-w-40 bg-background font-semibold tabular-nums"
                                        placeholder="Ex: 119.90"
                                    />
                                    {manualClassicBreakdown.isInTrapZone &&
                                        numericManualPrice > 0 && (
                                            <Badge
                                                variant="outline"
                                                className="border-amber-400 bg-amber-100/60 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                            >
                                                Armadilha
                                            </Badge>
                                        )}
                                </div>
                            </td>
                        </tr>

                        {/* Row 2: (-) Preço de Custo */}
                        <tr>
                            <td className="px-4 py-2.5 text-muted-foreground">
                                (-) Preço de Custo do Produto
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericCostPrice)}
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericCostPrice)}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericCostPrice)}
                            </td>
                        </tr>

                        {/* Row 3: (-) Comissão Mercado Livre */}
                        <tr>
                            <td className="px-4 py-2.5 text-muted-foreground">
                                (-) Comissão Mercado Livre
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                {classicResult.breakdown ? (
                                    <>
                                        -{' '}
                                        {formatBrl(
                                            classicResult.breakdown
                                                .commissionAmount,
                                        )}{' '}
                                        <span className="text-xs">
                                            (
                                            {formatPct(
                                                classicResult.breakdown
                                                    .commissionRate,
                                            )}
                                            )
                                        </span>
                                    </>
                                ) : (
                                    '—'
                                )}
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                {premiumResult.breakdown ? (
                                    <>
                                        -{' '}
                                        {formatBrl(
                                            premiumResult.breakdown
                                                .commissionAmount,
                                        )}{' '}
                                        <span className="text-xs">
                                            (
                                            {formatPct(
                                                premiumResult.breakdown
                                                    .commissionRate,
                                            )}
                                            )
                                        </span>
                                    </>
                                ) : (
                                    '—'
                                )}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5 text-xs text-muted-foreground tabular-nums">
                                <div>
                                    Clássico (
                                    {formatPct(parsedDefaults.classicFeeRate)}):{' '}
                                    <strong>
                                        -{' '}
                                        {formatBrl(
                                            manualClassicBreakdown.commissionAmount,
                                        )}
                                    </strong>
                                </div>
                                <div>
                                    Premium (
                                    {formatPct(parsedDefaults.premiumFeeRate)}):{' '}
                                    <strong>
                                        -{' '}
                                        {formatBrl(
                                            manualPremiumBreakdown.commissionAmount,
                                        )}
                                    </strong>
                                </div>
                            </td>
                        </tr>

                        {/* Row 4: (-) Frete Grátis ou Taxa Fixa ML */}
                        <tr>
                            <td className="px-4 py-2.5 text-muted-foreground">
                                (-) Frete Grátis ou Taxa Fixa ML
                            </td>
                            <td className="px-4 py-2.5 tabular-nums">
                                {classicResult.breakdown ? (
                                    <div className="space-y-0.5">
                                        <span className="text-muted-foreground">
                                            -{' '}
                                            {formatBrl(
                                                classicResult.breakdown
                                                    .shippingOrFixedFee,
                                            )}
                                        </span>
                                        <span className="block text-[11px] text-muted-foreground">
                                            {
                                                classicResult.breakdown
                                                    .shippingRuleLabel
                                            }
                                        </span>
                                    </div>
                                ) : (
                                    '—'
                                )}
                            </td>
                            <td className="px-4 py-2.5 tabular-nums">
                                {premiumResult.breakdown ? (
                                    <div className="space-y-0.5">
                                        <span className="text-muted-foreground">
                                            -{' '}
                                            {formatBrl(
                                                premiumResult.breakdown
                                                    .shippingOrFixedFee,
                                            )}
                                        </span>
                                        <span className="block text-[11px] text-muted-foreground">
                                            {
                                                premiumResult.breakdown
                                                    .shippingRuleLabel
                                            }
                                        </span>
                                    </div>
                                ) : (
                                    '—'
                                )}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5 tabular-nums">
                                <div className="space-y-0.5">
                                    <span className="text-muted-foreground">
                                        -{' '}
                                        {formatBrl(
                                            manualClassicBreakdown.shippingOrFixedFee,
                                        )}
                                    </span>
                                    <span className="block text-[11px] text-muted-foreground">
                                        {
                                            manualClassicBreakdown.shippingRuleLabel
                                        }
                                    </span>
                                </div>
                            </td>
                        </tr>

                        {/* Row 5: (-) Imposto / Alíquota Tenant */}
                        <tr>
                            <td className="px-4 py-2.5 text-muted-foreground">
                                (-) Imposto / Alíquota Tenant (
                                {formatPct(parsedDefaults.taxRate)})
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                {classicResult.breakdown
                                    ? `- ${formatBrl(classicResult.breakdown.taxAmount)}`
                                    : '—'}
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                {premiumResult.breakdown
                                    ? `- ${formatBrl(premiumResult.breakdown.taxAmount)}`
                                    : '—'}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(manualClassicBreakdown.taxAmount)}
                            </td>
                        </tr>

                        {/* Row 6: (-) Embalagem / Outros */}
                        <tr>
                            <td className="px-4 py-2.5 text-muted-foreground">
                                (-) Embalagem / Outros
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericPackagingCost)}
                            </td>
                            <td className="px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericPackagingCost)}
                            </td>
                            <td className="bg-primary/5 px-4 py-2.5 text-muted-foreground tabular-nums">
                                - {formatBrl(numericPackagingCost)}
                            </td>
                        </tr>

                        {/* Row 7: (=) Lucro Líquido Real (R$) */}
                        <tr className="bg-muted/20 font-semibold">
                            <td className="px-4 py-3">
                                (=) Lucro Líquido Real (R$)
                            </td>
                            <td
                                className="px-4 py-3 tabular-nums"
                                data-test="classic-net-profit"
                            >
                                <ProfitBadge
                                    breakdown={classicResult.breakdown}
                                />
                            </td>
                            <td
                                className="px-4 py-3 tabular-nums"
                                data-test="premium-net-profit"
                            >
                                <ProfitBadge
                                    breakdown={premiumResult.breakdown}
                                />
                            </td>
                            <td
                                className="bg-primary/5 px-4 py-3 tabular-nums"
                                data-test="manual-net-profit"
                            >
                                <div className="space-y-1 text-xs">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground">
                                            Clássico:
                                        </span>
                                        <ProfitValue
                                            value={
                                                manualClassicBreakdown.netProfit
                                            }
                                        />
                                    </div>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground">
                                            Premium:
                                        </span>
                                        <ProfitValue
                                            value={
                                                manualPremiumBreakdown.netProfit
                                            }
                                        />
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {/* Row 8: (=) Margem Líquida Real (%) */}
                        <tr className="bg-muted/20 font-semibold">
                            <td className="px-4 py-3">
                                (=) Margem Líquida Real (%)
                            </td>
                            <td
                                className="px-4 py-3 tabular-nums"
                                data-test="classic-real-margin"
                            >
                                <MarginBadge
                                    breakdown={classicResult.breakdown}
                                />
                            </td>
                            <td
                                className="px-4 py-3 tabular-nums"
                                data-test="premium-real-margin"
                            >
                                <MarginBadge
                                    breakdown={premiumResult.breakdown}
                                />
                            </td>
                            <td
                                className="bg-primary/5 px-4 py-3 tabular-nums"
                                data-test="manual-real-margin"
                            >
                                <div className="space-y-1 text-xs">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground">
                                            Clássico:
                                        </span>
                                        <MarginValue
                                            value={
                                                manualClassicBreakdown.realMarginPercent
                                            }
                                        />
                                    </div>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground">
                                            Premium:
                                        </span>
                                        <MarginValue
                                            value={
                                                manualPremiumBreakdown.realMarginPercent
                                            }
                                        />
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {/* Row 9: Quick Action Buttons */}
                        {!disabled && (
                            <tr>
                                <td className="px-4 py-3 text-xs font-medium text-muted-foreground">
                                    Ação rápida
                                </td>
                                <td className="px-4 py-3">
                                    <Button
                                        type="button"
                                        variant={
                                            appliedColumn === 'classic'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        size="sm"
                                        data-test="apply-classic-price-button"
                                        disabled={!classicResult.breakdown}
                                        onClick={() => {
                                            if (classicResult.breakdown) {
                                                handleApplyPrice(
                                                    classicResult.breakdown
                                                        .salePrice,
                                                    'classic',
                                                );
                                            }
                                        }}
                                        className="w-full text-xs"
                                    >
                                        {appliedColumn === 'classic' ? (
                                            <>
                                                <Check className="size-3.5" />
                                                Preço aplicado!
                                            </>
                                        ) : (
                                            'Aplicar este preço ao produto'
                                        )}
                                    </Button>
                                </td>
                                <td className="px-4 py-3">
                                    <Button
                                        type="button"
                                        variant={
                                            appliedColumn === 'premium'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        size="sm"
                                        data-test="apply-premium-price-button"
                                        disabled={!premiumResult.breakdown}
                                        onClick={() => {
                                            if (premiumResult.breakdown) {
                                                handleApplyPrice(
                                                    premiumResult.breakdown
                                                        .salePrice,
                                                    'premium',
                                                );
                                            }
                                        }}
                                        className="w-full text-xs"
                                    >
                                        {appliedColumn === 'premium' ? (
                                            <>
                                                <Check className="size-3.5" />
                                                Preço aplicado!
                                            </>
                                        ) : (
                                            'Aplicar este preço ao produto'
                                        )}
                                    </Button>
                                </td>
                                <td className="bg-primary/5 px-4 py-3">
                                    <Button
                                        type="button"
                                        variant={
                                            appliedColumn === 'manual'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        size="sm"
                                        data-test="apply-manual-price-button"
                                        disabled={numericManualPrice <= 0}
                                        onClick={() =>
                                            handleApplyPrice(
                                                numericManualPrice,
                                                'manual',
                                            )
                                        }
                                        className="w-full text-xs"
                                    >
                                        {appliedColumn === 'manual' ? (
                                            <>
                                                <Check className="size-3.5" />
                                                Preço aplicado!
                                            </>
                                        ) : (
                                            'Aplicar este preço ao produto'
                                        )}
                                    </Button>
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function ProfitValue({ value }: { value: number }) {
    const isPositive = value >= 0;
    return (
        <span
            className={
                isPositive
                    ? 'font-semibold text-emerald-700 dark:text-emerald-400'
                    : 'font-semibold text-red-600 dark:text-red-400'
            }
        >
            {formatBrl(value)}
        </span>
    );
}

function ProfitBadge({ breakdown }: { breakdown: ScenarioBreakdown | null }) {
    if (!breakdown) {
        return <span className="text-muted-foreground">—</span>;
    }

    return <ProfitValue value={breakdown.netProfit} />;
}

function MarginValue({ value }: { value: number }) {
    const isPositive = value >= 0;
    return (
        <span
            className={
                isPositive
                    ? 'font-semibold text-emerald-700 dark:text-emerald-400'
                    : 'font-semibold text-red-600 dark:text-red-400'
            }
        >
            {formatPct(value)}
        </span>
    );
}

function MarginBadge({ breakdown }: { breakdown: ScenarioBreakdown | null }) {
    if (!breakdown) {
        return <span className="text-muted-foreground">—</span>;
    }

    return <MarginValue value={breakdown.realMarginPercent} />;
}
