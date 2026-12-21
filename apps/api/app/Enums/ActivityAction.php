<?php

namespace App\Enums;

enum ActivityAction: string
{
    case EmployeeRolesUpdated = 'employee.roles.updated';
    case InventoryMovementRecorded = 'inventory.movement.recorded';
    case InventoryThresholdUpdated = 'inventory.threshold.updated';
    case OrderStatusUpdated = 'order.status.updated';
    case PosSaleRecorded = 'pos.sale.recorded';
    case CashRegisterShiftOpened = 'cash_register.shift.opened';
    case CashRegisterShiftClosed = 'cash_register.shift.closed';
    case CashRegisterMovementRecorded = 'cash_register.movement.recorded';
    case CatalogOfferCreated = 'catalog.offer.created';
    case CatalogOfferUpdated = 'catalog.offer.updated';
}
