export type Permission =
    | 'narrate'
    | 'manage_games'
    | 'manage_teams'
    | 'manage_users';

export type Ability = Permission | 'view_games' | 'manage_channels';

export type PermissionOption = {
    key: Permission;
    label: string;
    description: string;
};

export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    is_master: boolean;
    channel_id: number | null;
    permissions: Permission[] | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    can: Record<Ability, boolean>;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
