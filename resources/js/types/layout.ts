import type { BreadcrumbItem, NavGroup, NavItem } from './navigation';
export type PanelLayoutProps = {
    breadcrumbs?: BreadcrumbItem[];
    navigation?: NavItem[];
    navigationGroups?: NavGroup[];
};
