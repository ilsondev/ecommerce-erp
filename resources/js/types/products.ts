export type Product = {
    id: number;
    sku: string;
    name: string;
    description: string | null;
    barcode: string | null;
    barcode_is_internal: boolean;
    catalog_category_id?: number | null;
    brand: string | null;
    price: string;
    cost_price?: string | null;
    shipping_cost?: string | null;
    packaging_cost?: string | null;
    stock_quantity: number;
    deleted_at?: string | null;
};

export type ProductImage = {
    id: number;
    name: string;
    status: 'pending' | 'processing' | 'ready' | 'failed';
    error: string | null;
    url: string | null;
};

export type StockMovement = {
    variant: string | null;
    variant_balance_after: number | null;
    id: number;
    quantity: number;
    balance_after: number;
    reason: string;
    user: string;
    created_at: string;
};

export type PaginatedProducts = {
    data: Product[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type DomainOption = { id: number; name: string };

export type ProductVariant = {
    color_value_id: number | null;
    size_value_id: number | null;
    id: number;
    sku: string;
    color: string | null;
    size: string | null;
    barcode: string | null;
    barcode_is_internal: boolean;
    price: string | null;
    stock_quantity: number;
    is_active: boolean;
};
