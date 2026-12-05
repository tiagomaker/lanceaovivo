export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

/** One page of a panel list (App\Support\Listing). */
export type Pagination = {
    current: number;
    last: number;
    total: number;
    from: number | null;
    to: number | null;
    per_page: number;
};
