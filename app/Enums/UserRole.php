<?php

namespace App\Enums;

/**
 * Roles of an employee (rsg-mng, 2026-11-20). One person may hold several at once and then has the
 * rights of all of them together, so always ask "has role" (User::hasRole), never "is role". What a
 * role may do is listed in config/permissions.php.
 */
enum UserRole: string
{
    /** IT settings: users, 1C, devices. Sees everything; business decisions need a business role. */
    case Admin = 'admin';

    /** Sees all orders and reports and gives the top business approvals. */
    case Director = 'director';

    /** Owns orders and customers and decides: approves, cancels, changes responsible people. */
    case Manager = 'manager';

    /** Routine work on orders and customers: enters, sends, prints. */
    case Operator = 'operator';

    case Cashier = 'cashier';

    /** Maker: prepares and sends agreements, issues invoices, records payments (Spec 06 DEC-2). */
    case Accountant = 'accountant';

    /** Checker: approves payments, voids and refunds, closes periods (Spec 06 DEC-2). */
    case Financist = 'financist';

    /** Moves goods and registers serial numbers; never touches money (Spec 06 21.2). */
    case WarehouseOperator = 'warehouse_operator';

    case Delivery = 'delivery';

    case ImportManager = 'import_manager';

    case ExportManager = 'export_manager';

    /** Service team (Spec 09): equipment register and repair tickets; no money, no sales. */
    case ServiceEngineer = 'service_engineer';

    case ProjectManager = 'project_manager';

    public function label(): string
    {
        return __('users.roles.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
