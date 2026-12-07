export type User = {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'employee' | 'customer';
    avatar?: string;
    email_verified_at: string | null;
};

export type Auth = {
    user: User | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
