import type { CheckoutOrder } from './checkout';
import type { PaginationLink } from './pagination';

export type AdminCustomer = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    verified: boolean;
    suspended: boolean;
    createdAt: string | null;
    membershipsCount: number;
    ordersCount: number;
    showUrl: string;
    saleUrl: string;
};

export type AdminCustomerOrder = CheckoutOrder & {
    holderName: string;
    purchaserName: string;
    holderPhone: string;
    purchaserPhone: string;
    holderHasAccount: boolean;
    purchaserHasAccount: boolean;
    handlingUrl: string;
};

export type CustomerPagination<T> = {
    data: T[];
    links: PaginationLink[];
    total: number;
};
