<?php

/*
 * Platform administration: roles, permissions, school lifecycle and platform-wide settings.
 * Platform roles are separate from school roles; a school role can never carry a platform permission.
 */
return [
    'permissions' => [
        'dashboard.view' => 'View the platform dashboard',
        'schools.view' => 'View the school directory and school details',
        'schools.create' => 'Create schools',
        'schools.edit' => 'Edit school details',
        'schools.lifecycle' => 'Activate, suspend and restore schools',
        'schools.archive' => 'Archive schools',
        'members.manage' => 'Manage school memberships and administrators',
        'recovery.perform' => 'Perform audited access recovery',
        'support.access' => 'Open a time-limited, read-only support session in a school',
        'support.manage' => 'Work support requests',
        'announcements.manage' => 'Manage announcements',
        'reports.view' => 'View usage reports',
        'reports.export' => 'Export platform reports',
        'audit.view' => 'View the platform audit log',
        'settings.manage' => 'Manage platform settings',
        'platform_users.manage' => 'Manage platform users and roles',
        'health.view' => 'View platform health and backup records',
        'backups.record' => 'Record backups',
    ],

    'roles' => [
        'owner' => ['name' => 'Platform owner', 'description' => 'Full control, including platform users and settings.', 'permissions' => '*'],
        'operations' => [
            'name' => 'Operations administrator', 'description' => 'Runs schools day to day; cannot change platform users or settings.',
            'permissions' => ['dashboard.view', 'schools.view', 'schools.create', 'schools.edit', 'schools.lifecycle', 'schools.archive', 'members.manage', 'recovery.perform',
                'support.access', 'support.manage', 'announcements.manage', 'reports.view', 'reports.export', 'audit.view', 'health.view', 'backups.record'],
        ],
        'support' => [
            'name' => 'Support agent', 'description' => 'Handles support requests; read-only school inspection through audited sessions.',
            'permissions' => ['dashboard.view', 'schools.view', 'support.access', 'support.manage', 'reports.view', 'health.view'],
        ],
        'auditor' => [
            'name' => 'Read-only auditor', 'description' => 'Can view everything below; cannot change anything.',
            'permissions' => ['dashboard.view', 'schools.view', 'reports.view', 'reports.export', 'audit.view', 'health.view'],
        ],
    ],

    // Allowed lifecycle transitions: from => [to, ...]
    'lifecycle' => [
        'pending_setup' => ['active', 'archived'],
        'active' => ['suspended', 'archived'],
        'suspended' => ['active', 'archived'],
        'archived' => ['active'],
    ],

    'school_types' => [
        'nursery' => 'Nursery', 'primary' => 'Primary', 'secondary' => 'Secondary',
        'nursery_primary' => 'Nursery & Primary', 'primary_secondary' => 'Primary & Secondary', 'all_through' => 'Nursery to Secondary',
    ],
    'education_levels' => ['Nursery', 'Primary', 'Junior Secondary', 'Senior Secondary'],

    // What a time-limited support session may read inside a school (never writes, files or exports).
    'support_access_permissions' => ['academics.view', 'students.view', 'guardians.view', 'staff.view', 'reports.view'],

    // Platform-wide settings that the application genuinely uses.
    'settings' => [
        'platform_name' => ['label' => 'Platform name', 'type' => 'string', 'default' => null, 'rules' => ['required', 'string', 'max:80'], 'help' => 'Shown in page titles and the sidebar footer of every school. Applies immediately.'],
        'support_email' => ['label' => 'Support email', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'email', 'max:190'], 'help' => 'Shown to schools on the Help page. Applies immediately.'],
        'support_phone' => ['label' => 'Support phone', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:40'], 'help' => 'Shown to schools on the Help page. Applies immediately.'],
        'default_guardian_limit' => ['label' => 'Default guardian limit for new schools', 'type' => 'int', 'default' => 4, 'rules' => ['required', 'integer', 'between:0,20'], 'help' => '0 = unlimited. Used when a school is created; existing schools keep their own setting and are not changed.'],
        'upload_limit_mb' => ['label' => 'Maximum upload size (MB)', 'type' => 'int', 'default' => 5, 'rules' => ['required', 'integer', 'between:1,20'], 'help' => 'Applies to staff documents and custom-field files, immediately. Must not exceed the server\'s PHP upload_max_filesize.'],
        'invitation_expiry_hours' => ['label' => 'Invitation link lifetime (hours)', 'type' => 'int', 'default' => 72, 'rules' => ['required', 'integer', 'between:1,168'], 'help' => 'Applies to links issued after the change.'],
        'session_lifetime_minutes' => ['label' => 'Idle session lifetime (minutes)', 'type' => 'int', 'default' => 120, 'rules' => ['required', 'integer', 'between:15,1440'], 'help' => 'Applies to sessions started after the change.'],
        'audit_retention_days' => ['label' => 'Audit log retention (days)', 'type' => 'int', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:3650'], 'help' => '0 = keep forever. Records older than this are removed only when `php artisan audit:prune` is run.'],
        'maintenance_notice' => ['label' => 'Maintenance notice', 'type' => 'text', 'default' => null, 'rules' => ['nullable', 'string', 'max:500'], 'help' => 'If set, shown as a banner on every school page and on the sign-in page. This does not block access.'],
    ],
];
