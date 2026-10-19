<?php

/*
 * Permission catalogue and default role templates.
 * Permissions are fixed in code; roles (bundles of permissions) are stored per school.
 */
return [
    'catalog' => [
        'school.settings' => ['School settings', 'Edit school profile, branding and policies'],
        'access.manage' => ['Manage access', 'Invite users, assign roles and deactivate memberships'],
        'academics.view' => ['View academic structure', 'See sessions, terms, classes and arms'],
        'academics.manage' => ['Manage academic structure', 'Create and edit sessions, terms, classes, arms, subjects and departments'],
        'students.view' => ['View students', 'Browse and open student profiles'],
        'students.create' => ['Register students', 'Add new students'],
        'students.update' => ['Edit students', 'Edit student profiles'],
        'students.status' => ['Promote and transfer students', 'Promote, transfer and change student status'],
        'students.import' => ['Import students', 'Upload CSV files to add students in bulk'],
        'students.export' => ['Export students', 'Download student lists'],
        'guardians.view' => ['View guardians', 'See the guardian directory and links'],
        'guardians.manage' => ['Manage guardians', 'Create guardians and link them to students'],
        'guardians.exceed_limit' => ['Exceed guardian limit', 'Add a guardian beyond the school limit, with a recorded reason'],
        'staff.view' => ['View staff', 'Browse and open staff profiles'],
        'staff.manage' => ['Manage staff', 'Create and edit staff, employment history and assignments'],
        'staff.documents' => ['Staff documents', 'View and upload private staff documents'],
        'staff.export' => ['Export staff', 'Download staff lists'],
        'custom_fields.manage' => ['Manage custom fields', 'Configure extra student and staff profile fields'],
        'reports.view' => ['View reports', 'Open reports'],
        'audit.view' => ['View audit log', 'See the school audit trail'],
    ],

    'roles' => [
        'administrator' => [
            'name' => 'Administrator',
            'description' => 'Full control of the school workspace.',
            'permissions' => '*',
        ],
        'registrar' => [
            'name' => 'Registrar',
            'description' => 'Manages students and guardians.',
            'permissions' => [
                'academics.view', 'students.view', 'students.create', 'students.update', 'students.status',
                'students.import', 'students.export', 'guardians.view', 'guardians.manage', 'reports.view',
            ],
        ],
        'hr_manager' => [
            'name' => 'HR / Staff manager',
            'description' => 'Manages staff records and documents.',
            'permissions' => ['academics.view', 'staff.view', 'staff.manage', 'staff.documents', 'staff.export', 'reports.view'],
        ],
        'teacher' => [
            'name' => 'Teacher',
            'description' => 'Read access to students, guardians and classes.',
            'permissions' => ['academics.view', 'students.view', 'guardians.view'],
        ],
        'viewer' => [
            'name' => 'Viewer',
            'description' => 'Read-only access to key records.',
            'permissions' => ['academics.view', 'students.view', 'guardians.view', 'staff.view', 'reports.view'],
        ],
    ],

    'defaults' => [
        'guardian_limit' => 4, // null means unlimited
    ],
];
