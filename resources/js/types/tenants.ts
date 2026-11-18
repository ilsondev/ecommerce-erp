export type TenantRole = 'owner' | 'admin' | 'member';

export type Tenant = {
    id: number;
    name: string;
    slug: string;
    isPersonal: boolean;
    role?: TenantRole;
    roleLabel?: string;
    isCurrent?: boolean;
};

export type TenantMember = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    role: TenantRole;
    role_label: string;
};

export type TenantInvitation = {
    code: string;
    email: string;
    role: TenantRole;
    role_label: string;
    created_at: string;
};

export type TenantInvitationContext = {
    code: string;
    tenantName: string;
};

export type DashboardInvitation = {
    code: string;
    inviterName: string;
    tenant: {
        name: string;
        slug: string;
    };
};

export type TenantPermissions = {
    canUpdateTenant: boolean;
    canDeleteTenant: boolean;
    canAddMember: boolean;
    canUpdateMember: boolean;
    canRemoveMember: boolean;
    canCreateInvitation: boolean;
    canCancelInvitation: boolean;
};

export type RoleOption = {
    value: TenantRole;
    label: string;
};

export type TenantPricingSettings = {
    tax_rate: string;
    ml_classic_fee_rate: string;
    ml_premium_fee_rate: string;
    ml_free_shipping_threshold: string;
    ml_fixed_fee_below_threshold: string;
    ml_free_shipping_cost: string;
    default_packaging_cost: string;
    default_target_margin: string;
};
