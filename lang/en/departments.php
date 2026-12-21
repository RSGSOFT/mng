<?php

return [

    'title' => 'Departments',
    'intro' => 'Departments group employees. Each employee is in exactly one department. A department gives no rights: rights come only from roles.',
    'new' => 'New department',
    'create' => 'Create department',
    'back' => 'Back to departments',
    'details' => 'Department details',
    'search_placeholder' => 'Search name or code',
    'empty' => 'No departments match your filters.',

    'code' => 'Code',
    'code_hint' => 'Lowercase letters, digits, "-" and "_".',
    'name_in' => 'Name (:language)',
    'names_hint' => 'Standard departments have built-in names in every language; fill these fields only to override them.',
    'parent' => 'Parent department',
    'no_parent' => 'None (top level)',
    'sort_order' => 'Sort order',
    'is_active' => 'Active (new employees can be put here)',
    'members_count' => 'Members',

    'members' => 'Employees',
    'members_hint' => 'Adding an employee who is in another department moves them here.',
    'no_members' => 'This department has no employees yet.',
    'member' => 'Employee',
    'choose_user' => 'Choose an employee...',
    'without' => 'no department',
    'add_member' => 'Move here',

    'created' => 'Department :name created.',
    'updated' => 'Department :name updated.',
    'member_added' => ':name is now in this department.',

    'errors' => [
        'portal_user' => 'Portal users cannot be members of internal departments.',
    ],

    'scopes' => [
        'own' => 'Own records',
        'linked' => 'Linked records',
        'all' => 'All records',
    ],

    'names' => [
        'sales' => 'Sales',
        'purchase' => 'Purchase',
        'logistics' => 'Import & Transportation',
        'finance' => 'Accounting & Finance',
        'management' => 'Management',
        'it' => 'Admin & IT',
        'support' => 'Support',
        'warehouse' => 'Warehouse',
        'service' => 'Service',
    ],

];
