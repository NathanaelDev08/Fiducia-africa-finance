import { usePage } from '@inertiajs/react';
import type { PageProps } from '@/types';

export interface ModulePermissions {
    canView: boolean;
    canCreate: boolean;
    canEdit: boolean;
    canDelete: boolean;
}

interface SharedProps extends PageProps {
    auth: PageProps['auth'] & { isSuperAdmin?: boolean };
    modulePermissions?: Record<string, {
        can_view: boolean;
        can_create: boolean;
        can_edit: boolean;
        can_delete: boolean;
    }>;
}

export default function useModulePermissions(moduleCode: string): ModulePermissions {
    const { auth, modulePermissions } = usePage<SharedProps>().props;
    const isSuperAdmin = auth?.isSuperAdmin ?? false;
    const granted = modulePermissions?.[moduleCode];
    const canView = isSuperAdmin || Boolean(granted?.can_view);

    return {
        canView,
        canCreate: canView && (isSuperAdmin || Boolean(granted?.can_create)),
        canEdit: canView && (isSuperAdmin || Boolean(granted?.can_edit)),
        canDelete: canView && (isSuperAdmin || Boolean(granted?.can_delete)),
    };
}
