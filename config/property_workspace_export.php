<?php

/*
| Declarative ownership map for future agency workspace exports.
|
| Every exportable row must be selected by its direct workspace owner column
| or by an explicit parent relationship. `depends_on` is topological: parent
| tables must be exported before their children. This is a manifest, not yet an
| export executor; keep `complete` false until every property table is either
| registered here or explicitly classified as platform_global/excluded.
*/

return [
    'version' => 1,
    'complete' => false,
    'tables' => [
        // Workspace identity and staff. Landlord user records remain linked by
        // their IDs; they are not copied from the global users table by default.
        'users' => [
            'layer' => 'workspace',
            'scope' => ['type' => 'workspace_owner_and_staff'],
            'depends_on' => [],
        ],
        'employees' => [
            'layer' => 'workspace',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users'],
        ],

        // Portfolio roots and direct children.
        'properties' => [
            'layer' => 'assets',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users'],
        ],
        'property_units' => [
            'layer' => 'assets',
            'scope' => ['type' => 'parent_ids', 'column' => 'property_id', 'parent' => 'properties'],
            'depends_on' => ['properties'],
        ],
        'property_landlord' => [
            'layer' => 'assets',
            'scope' => ['type' => 'parent_ids', 'column' => 'property_id', 'parent' => 'properties'],
            'depends_on' => ['properties', 'users'],
        ],
        'pm_tenants' => [
            'layer' => 'residents',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users'],
        ],
        'pm_vendors' => [
            'layer' => 'service',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users'],
        ],
        'pm_maintenance_requests' => [
            'layer' => 'service',
            'scope' => ['type' => 'parent_ids', 'column' => 'property_unit_id', 'parent' => 'property_units'],
            'depends_on' => ['property_units', 'users'],
        ],
        'pm_maintenance_jobs' => [
            'layer' => 'service',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_maintenance_request_id', 'parent' => 'pm_maintenance_requests'],
            'depends_on' => ['pm_maintenance_requests', 'pm_vendors'],
        ],
        'pm_landlord_ledger_entries' => [
            'layer' => 'finance',
            'scope' => ['type' => 'parent_ids', 'column' => 'property_id', 'parent' => 'properties'],
            'depends_on' => ['properties', 'users'],
        ],
        'pm_tenant_deposits' => [
            'layer' => 'finance',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users', 'pm_tenants'],
        ],
        'pm_leases' => [
            'layer' => 'residents',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_tenant_id', 'parent' => 'pm_tenants'],
            'depends_on' => ['pm_tenants'],
        ],
        'pm_lease_unit' => [
            'layer' => 'residents',
            'scope' => [
                'type' => 'all_parent_ids',
                'parents' => [
                    ['column' => 'pm_lease_id', 'parent' => 'pm_leases'],
                    ['column' => 'property_unit_id', 'parent' => 'property_units'],
                ],
            ],
            'depends_on' => ['pm_leases', 'property_units'],
        ],

        // Rent collection and accounting dependencies.
        'pm_invoices' => [
            'layer' => 'finance',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users', 'pm_leases', 'pm_tenants', 'property_units'],
        ],
        'pm_payments' => [
            'layer' => 'finance',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users', 'pm_tenants'],
        ],
        'pm_payment_allocations' => [
            'layer' => 'finance',
            'scope' => [
                'type' => 'all_parent_ids',
                'parents' => [
                    ['column' => 'pm_payment_id', 'parent' => 'pm_payments'],
                    ['column' => 'pm_invoice_id', 'parent' => 'pm_invoices'],
                ],
            ],
            'depends_on' => ['pm_payments', 'pm_invoices'],
        ],
        'pm_invoice_items' => [
            'layer' => 'finance',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_invoice_id', 'parent' => 'pm_invoices'],
            'depends_on' => ['pm_invoices'],
        ],
        'pm_invoice_events' => [
            'layer' => 'finance',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_invoice_id', 'parent' => 'pm_invoices'],
            'depends_on' => ['pm_invoices'],
        ],
        'pm_invoice_penalty_applications' => [
            'layer' => 'finance',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_invoice_id', 'parent' => 'pm_invoices'],
            'depends_on' => ['pm_invoices'],
        ],
        'accounting_journal_batches' => [
            'layer' => 'finance',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['users'],
        ],
        'accounting_journal_lines' => [
            'layer' => 'finance',
            'scope' => ['type' => 'owner_column', 'column' => 'agent_user_id'],
            'depends_on' => ['accounting_journal_batches'],
        ],

        // Keep storage metadata in the table manifest and copy the referenced
        // files separately into the workspace-specific export bundle.
        'pm_lease_documents' => [
            'layer' => 'files',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_lease_id', 'parent' => 'pm_leases'],
            'depends_on' => ['pm_leases'],
            'files' => ['path_column' => 'path'],
        ],
        'pm_maintenance_request_files' => [
            'layer' => 'files',
            'scope' => ['type' => 'parent_ids', 'column' => 'pm_maintenance_request_id', 'parent' => 'pm_maintenance_requests'],
            'depends_on' => ['pm_maintenance_requests'],
            'files' => ['path_column' => 'path'],
        ],
    ],
    'classifications' => [
        // Add each remaining property or shared table explicitly as one of:
        // `platform_global` or `excluded` before marking this manifest complete.
    ],
];
