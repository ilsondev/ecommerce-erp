import type { TenantPricingSettings } from '@/types';

export type ParsedPricingSettings = {
    taxRate: number;
    classicFeeRate: number;
    premiumFeeRate: number;
    freeShippingThreshold: number;
    fixedFeeBelowThreshold: number;
    freeShippingCost: number;
    defaultPackagingCost: number;
    defaultTargetMargin: number;
};

export type ScenarioBreakdown = {
    salePrice: number;
    costPrice: number;
    commissionRate: number;
    commissionAmount: number;
    shippingOrFixedFee: number;
    isFreeShipping: boolean;
    shippingRuleLabel: string;
    taxRate: number;
    taxAmount: number;
    packagingCost: number;
    netProfit: number;
    realMarginPercent: number;
    isInTrapZone: boolean;
    trapZoneThreshold: number;
    trapZoneUpperLimit: number;
};

export type SuggestedPriceResult = {
    status: 'ok' | 'unfeasible';
    unfeasibleReason?: string;
    totalPercentages: number;
    breakdown: ScenarioBreakdown | null;
    crossedThresholdWarning?: string | null;
};

export function parseNumber(
    value: string | number | null | undefined,
    fallback = 0,
): number {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : fallback;
    }

    if (!value) {
        return fallback;
    }

    const normalized = String(value).replace(',', '.').trim();
    const parsed = Number.parseFloat(normalized);

    return Number.isFinite(parsed) ? parsed : fallback;
}

export function parsePricingSettings(
    settings: TenantPricingSettings,
): ParsedPricingSettings {
    return {
        taxRate: parseNumber(settings.tax_rate, 4),
        classicFeeRate: parseNumber(settings.ml_classic_fee_rate, 12),
        premiumFeeRate: parseNumber(settings.ml_premium_fee_rate, 17),
        freeShippingThreshold: parseNumber(
            settings.ml_free_shipping_threshold,
            79,
        ),
        fixedFeeBelowThreshold: parseNumber(
            settings.ml_fixed_fee_below_threshold,
            6.5,
        ),
        freeShippingCost: parseNumber(settings.ml_free_shipping_cost, 21),
        defaultPackagingCost: parseNumber(settings.default_packaging_cost, 1.5),
        defaultTargetMargin: parseNumber(settings.default_target_margin, 15),
    };
}

export function roundCurrency(value: number): number {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

/**
 * Compute detailed breakdown for any given final sale price.
 */
export function calculateScenarioBreakdown(params: {
    salePrice: number;
    costPrice: number;
    packagingCost: number;
    freeShippingCost: number;
    fixedFeeBelowThreshold: number;
    freeShippingThreshold: number;
    commissionRate: number;
    taxRate: number;
}): ScenarioBreakdown {
    const salePrice = Math.max(0, roundCurrency(params.salePrice));
    const costPrice = Math.max(0, params.costPrice);
    const packagingCost = Math.max(0, params.packagingCost);
    const threshold = Math.max(0, params.freeShippingThreshold);
    const isFreeShipping = salePrice >= threshold;

    const shippingOrFixedFee = isFreeShipping
        ? Math.max(0, params.freeShippingCost)
        : Math.max(0, params.fixedFeeBelowThreshold);

    const shippingRuleLabel = isFreeShipping
        ? `Frete Grátis (≥ R$ ${threshold.toFixed(2).replace('.', ',')})`
        : `Taxa Fixa (< R$ ${threshold.toFixed(2).replace('.', ',')})`;

    const commissionAmount = roundCurrency(
        salePrice * (params.commissionRate / 100),
    );
    const taxAmount = roundCurrency(salePrice * (params.taxRate / 100));

    const netProfit = roundCurrency(
        salePrice -
            costPrice -
            commissionAmount -
            shippingOrFixedFee -
            taxAmount -
            packagingCost,
    );

    const realMarginPercent =
        salePrice > 0 ? roundCurrency((netProfit / salePrice) * 100) : 0;

    const trapZoneUpperLimit = roundCurrency(threshold + 10);
    const isInTrapZone =
        salePrice >= threshold && salePrice <= trapZoneUpperLimit;

    return {
        salePrice,
        costPrice,
        commissionRate: params.commissionRate,
        commissionAmount,
        shippingOrFixedFee,
        isFreeShipping,
        shippingRuleLabel,
        taxRate: params.taxRate,
        taxAmount,
        packagingCost,
        netProfit,
        realMarginPercent,
        isInTrapZone,
        trapZoneThreshold: threshold,
        trapZoneUpperLimit,
    };
}

/**
 * Compute suggested sale price using reverse divisor formula:
 * Custo_Fixo_Total = Preco_Custo + Custo_Embalagem + (Frete_Gratis ou Taxa_Fixa_ML)
 * Percentuais_Totais = (Comissao_ML% + Aliquota_Imposto% + Margem_Desejada%) / 100
 * Preco_Venda_Sugerido = Custo_Fixo_Total / (1 - Percentuais_Totais)
 */
export function calculateSuggestedScenario(params: {
    costPrice: number;
    packagingCost: number;
    freeShippingCost: number;
    fixedFeeBelowThreshold: number;
    freeShippingThreshold: number;
    commissionRate: number;
    taxRate: number;
    targetMarginRate: number;
}): SuggestedPriceResult {
    const totalPercentages =
        params.commissionRate + params.taxRate + params.targetMarginRate;

    if (totalPercentages >= 100) {
        return {
            status: 'unfeasible',
            unfeasibleReason: `A soma das taxas (${params.commissionRate.toFixed(2)}% comissão + ${params.taxRate.toFixed(2)}% imposto + ${params.targetMarginRate.toFixed(2)}% margem = ${totalPercentages.toFixed(2)}%) atinge ou ultrapassa 100%, tornando o cálculo matematicamente inviável. Reduza a margem desejada ou revise as alíquotas.`,
            totalPercentages,
            breakdown: null,
        };
    }

    const divisor = 1 - totalPercentages / 100;
    const threshold = Math.max(0, params.freeShippingThreshold);

    // 1. Try below-threshold rule (Taxa Fixa ML)
    const fixedCostBelow =
        Math.max(0, params.costPrice) +
        Math.max(0, params.packagingCost) +
        Math.max(0, params.fixedFeeBelowThreshold);
    const rawPriceBelow = fixedCostBelow / divisor;
    const priceBelow = roundCurrency(rawPriceBelow);

    if (priceBelow < threshold) {
        return {
            status: 'ok',
            totalPercentages,
            breakdown: calculateScenarioBreakdown({
                ...params,
                salePrice: priceBelow,
            }),
            crossedThresholdWarning: null,
        };
    }

    // 2. Price crossed >= threshold, so Mercado Envios applies Free Shipping instead of Fixed Fee
    const fixedCostAbove =
        Math.max(0, params.costPrice) +
        Math.max(0, params.packagingCost) +
        Math.max(0, params.freeShippingCost);
    const rawPriceAbove = fixedCostAbove / divisor;
    const priceAbove = Math.max(threshold, roundCurrency(rawPriceAbove));

    const crossedThresholdWarning =
        rawPriceBelow >= threshold && rawPriceBelow < threshold + 15
            ? `O preço com taxa fixa (R$ ${priceBelow.toFixed(2).replace('.', ',')}) cruzou a barreira de R$ ${threshold.toFixed(2).replace('.', ',')}. O cálculo foi reajustado automaticamente com o custo de Frete Grátis para proteger sua margem de ${params.targetMarginRate.toFixed(1).replace('.', ',')}%.`
            : null;

    return {
        status: 'ok',
        totalPercentages,
        breakdown: calculateScenarioBreakdown({
            ...params,
            salePrice: priceAbove,
        }),
        crossedThresholdWarning,
    };
}
