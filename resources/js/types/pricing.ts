import type { PaginationLink } from './pagination';
export type PriceCategory = { value: string; label: string };
export type PublicPriceCategory = {
    id: string;
    name: string;
    category: string;
    items: {
        id: string;
        name: string;
        priceLabel: string;
        purchaseUrl?: string;
        validityLabel?: string | null;
    }[];
};
export type AdminPriceItem = {
    id: number;
    name: string;
    is_published: boolean;
    sort_order: number;
    revision: number;
    key?: string;
    plansCount?: number;
    servicesCount?: number;
    visibleItemsCount?: number;
    category?: string;
    categoryLabel?: string;
    categoryPublished?: boolean;
    price?: string;
    priceLabel?: string;
};
export type PricePagination = {
    current_page: number;
    from: number | null;
    data: AdminPriceItem[];
    total: number;
    links: PaginationLink[];
};
