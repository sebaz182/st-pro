import type { Option } from '.';

export type UserStatus = 'pending' | 'active' | 'inactive';

export interface RoleSummary {
    id: number;
    name: string;
}

export interface UserAbilities {
    update: boolean;
    deactivate: boolean;
    activate: boolean;
    resend_invitation: boolean;
    send_password_reset: boolean;
    delete: boolean;
}

export interface UserListItem {
    id: number;
    name: string;
    email: string;
    status: UserStatus;
    status_label: string;
    roles: RoleSummary[];
    is_technician: boolean;
    last_login_at: string | null;
    created_at: string | null;
    is_self: boolean;
    /** Never accepted the invitation (no password yet). */
    awaiting_invitation: boolean;
    /** The user has permissions the current user lacks (which ones is not exposed). */
    has_more_permissions: boolean;
    can: UserAbilities;
}

export interface UserDetail {
    id: number;
    name: string;
    email: string;
    /** Can be assigned as technician (work orders and appointments). */
    is_technician: boolean;
    status: UserStatus;
    status_label: string;
    role_ids: number[];
    roles: RoleSummary[];
    last_login_at: string | null;
    deactivated_at: string | null;
    created_at: string | null;
    updated_at: string | null;
    created_by: string | null;
    updated_by: string | null;
    is_self: boolean;
    /** Never accepted the invitation (no password yet). */
    awaiting_invitation: boolean;
}

/** Role that can be assigned from the user form. */
export interface AssignableRole {
    id: number;
    name: string;
    is_system: boolean;
    /** false when the role has permissions the current user does not have. */
    grantable: boolean;
}

export type UserSort = 'name' | 'email' | 'last_login_at' | 'created_at';
export type SortDirection = 'asc' | 'desc';

export interface UserFilters {
    search: string;
    status: UserStatus | null;
    role: number | null;
    sort: UserSort;
    direction: SortDirection;
}

export interface RoleListItem {
    id: number;
    name: string;
    is_system: boolean;
    users_count: number;
    permissions: string[];
    can: {
        update: boolean;
        delete: boolean;
    };
}

export interface RoleDetail {
    id: number;
    name: string;
    is_system: boolean;
    users_count: number;
    permissions: string[];
}

export interface PermissionItem {
    name: string;
    label: string;
    /** false when the current user does not have the permission (anti-escalation). */
    grantable: boolean;
}

export interface PermissionGroup {
    group: string;
    label: string;
    permissions: PermissionItem[];
}

export interface ActivityChange {
    field: string;
    label: string;
    old: unknown;
    new: unknown;
}

export interface ActivityContext {
    key: string;
    label: string;
    value: unknown;
}

export interface ActivityItem {
    id: number;
    log: string | null;
    log_label: string | null;
    event: string | null;
    event_label: string | null;
    description: string | null;
    created_at: string | null;
    causer: { id: number; name: string } | null;
    subject: {
        type: string | null;
        type_label: string;
        id: number | string | null;
        label: string | null;
        /** False when the row is no longer in the database. */
        exists: boolean;
        /** True when the subject was soft deleted (it still exists). */
        deleted: boolean;
    } | null;
    changes: ActivityChange[];
    context: ActivityContext[];
}

export interface ActivityFilters {
    log: string | null;
    causer: number | null;
    subject_type: string | null;
    event: string | null;
    from: string | null;
    to: string | null;
}

export type StatusOption = Option<UserStatus>;

export type UserAction = 'resend_invitation' | 'send_password_reset' | 'deactivate' | 'activate' | 'delete';

export interface UserActionTarget {
    id: number;
    name: string;
    email: string;
    /** Never accepted the invitation: activating sends a new one. */
    awaiting_invitation?: boolean;
}

// Type aliases (not interfaces) so they satisfy useForm's FormDataType constraint.
export type UserFormData = {
    name: string;
    email: string;
    roles: number[];
    /** Can be assigned as technician (work orders and appointments). */
    is_technician: boolean;
};

export type RoleFormData = {
    name: string;
    permissions: string[];
};
