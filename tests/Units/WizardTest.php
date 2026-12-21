<?php

/**
 * -------------------------------------------------------------------------
 * Order plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Order.
 *
 * Order is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Order is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Order. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2009-2023 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Order\Tests\Units;

use Computer;
use Entity;
use GlpiPlugin\Order\Tests\OrderTestCase;
use PluginOrderBill;
use PluginOrderOrder;
use PluginOrderOrder_Item;
use PluginOrderReference;
use PluginOrderReference_Supplier;
use PluginOrderWizard;

final class WizardTest extends OrderTestCase
{
    public function testOrderWizardCreatesTheOrderWithItsLines(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $reference = $this->createReference($supplier);
        $num_order = 'WIZ-' . $this->getUniqueString();

        $wizard    = new PluginOrderWizard();
        $orders_id = $wizard->createOrder([
            'name'         => 'Wizard order',
            'num_order'    => $num_order,
            'entities_id'  => $this->getTestRootEntity(true),
            'suppliers_id' => $supplier->getID(),
            'order_date'   => date('Y-m-d'),
            'lines'        => [
                ['reference_id' => $reference->getID(), 'quantity' => 2, 'price' => 50, 'discount' => 10],
            ],
        ]);

        $this->assertSame([], $wizard->errors);
        $this->assertIsInt($orders_id);

        $order = new PluginOrderOrder();
        $this->assertTrue($order->getFromDB($orders_id));
        $this->assertSame($num_order, $order->fields['num_order']);
        $this->assertSame($supplier->getID(), (int) $order->fields['suppliers_id']);
        $this->assertTrue($order->isDraft());

        // One line per item ordered, with the discount applied
        $lines = (new PluginOrderOrder_Item())->find(['plugin_order_orders_id' => $orders_id]);
        $this->assertCount(2, $lines);
        foreach ($lines as $line) {
            $this->assertSame($reference->getID(), (int) $line['plugin_order_references_id']);
            $this->assertEqualsWithDelta(45.0, (float) $line['price_discounted'], 0.001);
        }
    }

    public function testOrderWizardRefusesADuplicateNumberAndAReferenceNotSold(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $existing  = $this->createOrder();
        $reference = $this->createReference($this->createSupplier('Other supplier'));

        $wizard = new PluginOrderWizard();
        $this->assertFalse($wizard->createOrder([
            'name'         => 'Wizard order',
            'num_order'    => $existing->fields['num_order'],
            'entities_id'  => $existing->getEntityID(),
            'suppliers_id' => $supplier->getID(),
            'lines'        => [
                ['reference_id' => $reference->getID(), 'quantity' => 1, 'price' => 10],
            ],
        ]));
        $this->assertSame([
            'An order with the same number already exists',
            'A product reference is not sold by the supplier in this entity',
        ], $wizard->errors);
        $this->assertSame(2, $wizard->error_step);
    }

    public function testOrderWizardStopsOnAnEntityOutOfReach(): void
    {
        $this->login();
        $supplier = $this->createSupplier();
        $existing = $this->createOrder(['entities_id' => getItemByTypeName(Entity::class, '_test_child_2', true)]);

        $this->setEntity('_test_child_1', false);
        $wizard = new PluginOrderWizard();
        $this->assertFalse($wizard->createOrder([
            'num_order'    => $existing->fields['num_order'],
            'entities_id'  => $existing->getEntityID(),
            'suppliers_id' => $supplier->getID(),
        ]));

        // No other check on that entity: the number of its orders is not disclosed
        $this->assertSame(['You do not have access to this entity'], $wizard->errors);
        $this->assertSame(0, $wizard->error_step);
    }

    public function testReferenceWizardCreatesTheReferenceWithItsSuppliers(): void
    {
        $this->login();

        $first  = $this->createSupplier('First supplier');
        $second = $this->createSupplier('Second supplier');
        $name   = 'Wizard reference ' . $this->getUniqueString();

        $wizard        = new PluginOrderWizard();
        $references_id = $wizard->createReference([
            'itemtype'    => Computer::class,
            'name'        => $name,
            'entities_id' => $this->getTestRootEntity(true),
            'suppliers'   => [
                ['suppliers_id' => $first->getID(), 'code' => 'REF-1', 'price' => 10],
                ['suppliers_id' => $second->getID(), 'price' => 20],
                // The same supplier twice: its first price is kept
                ['suppliers_id' => $first->getID(), 'price' => 99],
            ],
        ]);

        $this->assertSame([], $wizard->errors);
        $this->assertIsInt($references_id);

        $reference = new PluginOrderReference();
        $this->assertTrue($reference->getFromDB($references_id));
        $this->assertSame($name, $reference->fields['name']);
        $this->assertSame(Computer::class, $reference->fields['itemtype']);

        $prices = array_column(
            (new PluginOrderReference_Supplier())->find(['plugin_order_references_id' => $references_id]),
            'price_taxfree',
            'suppliers_id',
        );
        $this->assertCount(2, $prices);
        $this->assertEqualsWithDelta(10.0, (float) $prices[$first->getID()], 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $prices[$second->getID()], 0.001);

        // The same name in the same entity is refused
        $wizard = new PluginOrderWizard();
        $this->assertFalse($wizard->createReference([
            'itemtype'    => Computer::class,
            'name'        => $name,
            'entities_id' => $this->getTestRootEntity(true),
        ]));
        $this->assertSame(['A reference with the same name still exists'], $wizard->errors);
    }

    public function testReferenceWizardStopsOnAnEntityOutOfReach(): void
    {
        $this->login();
        $existing = $this->createItem(PluginOrderReference::class, [
            'name'        => 'Wizard reference ' . $this->getUniqueString(),
            'entities_id' => getItemByTypeName(Entity::class, '_test_child_2', true),
            'itemtype'    => Computer::class,
        ]);

        $this->setEntity('_test_child_1', false);
        $wizard = new PluginOrderWizard();
        $this->assertFalse($wizard->createReference([
            'itemtype'    => Computer::class,
            'name'        => $existing->fields['name'],
            'entities_id' => $existing->getEntityID(),
        ]));

        // No other check on that entity: its references are not disclosed
        $this->assertSame(['You do not have access to this entity'], $wizard->errors);
    }

    public function testBillWizardBillsTheDeliveredItemsOfTheOrder(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $reference = $this->createReference($supplier);
        $order     = $this->createOrder(['suppliers_id' => $supplier->getID()]);
        $lines     = $this->addReferenceToOrder($order, $reference, 2);
        $this->assertCount(2, $lines);

        // Only the delivered line may be billed
        $delivered = (int) $lines[0]['id'];
        $waiting   = (int) $lines[1]['id'];
        $this->updateItem(PluginOrderOrder_Item::class, $delivered, ['states_id' => PluginOrderOrder::ORDER_DEVICE_DELIVRED]);

        $wizard   = new PluginOrderWizard();
        $bills_id = $wizard->createBill([
            'suppliers_id'           => $supplier->getID(),
            'plugin_order_orders_id' => $order->getID(),
            'number'                 => 'BILL-' . $this->getUniqueString(),
            'value'                  => '12,5',
            'lines'                  => [$delivered, $waiting],
        ]);

        $this->assertSame([], $wizard->errors);
        $this->assertIsInt($bills_id);

        $bill = new PluginOrderBill();
        $this->assertTrue($bill->getFromDB($bills_id));
        $this->assertSame($order->getEntityID(), (int) $bill->fields['entities_id']);
        $this->assertEqualsWithDelta(12.5, (float) $bill->fields['value'], 0.001);

        $order_item = new PluginOrderOrder_Item();
        $this->assertTrue($order_item->getFromDB($delivered));
        $this->assertSame($bills_id, (int) $order_item->fields['plugin_order_bills_id']);
        $this->assertTrue($order_item->getFromDB($waiting));
        $this->assertSame(0, (int) $order_item->fields['plugin_order_bills_id']);
    }

    public function testBillWizardRefusesTheOrderOfAnotherSupplier(): void
    {
        $this->login();

        $order  = $this->createOrder(['suppliers_id' => $this->createSupplier()->getID()]);
        $wizard = new PluginOrderWizard();
        $this->assertFalse($wizard->createBill([
            'suppliers_id'           => $this->createSupplier('Other supplier')->getID(),
            'plugin_order_orders_id' => $order->getID(),
            'number'                 => 'BILL-' . $this->getUniqueString(),
        ]));
        $this->assertSame(['The order may not be billed for this supplier'], $wizard->errors);
    }
}
