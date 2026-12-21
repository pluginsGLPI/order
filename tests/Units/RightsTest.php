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

use GlpiPlugin\Order\Tests\OrderTestCase;
use PluginOrderBill;
use PluginOrderOrder;
use PluginOrderOrder_Supplier;
use PluginOrderReference;
use PluginOrderReference_Supplier;
use PluginOrderSurveySupplier;

/**
 * Rights of the items, as their can() gives them: the purge right, the order or reference
 * right and the entity of each line.
 *
 * These tests do not call the front controllers (front/*.form.php). They only check the
 * can() results the controllers now rely on, which were already right before the fix: a safety
 * net against a change of the classes, not a test of the controllers.
 */
final class RightsTest extends OrderTestCase
{
    public function testOrderPurgeNeedsThePurgeRight(): void
    {
        $this->login();
        $order = $this->createOrder();

        $this->assertTrue($order->can($order->getID(), PURGE));

        // The delete right alone does not purge, it only restores
        $_SESSION['glpiactiveprofile'][PluginOrderOrder::$rightname] = READ | UPDATE | DELETE;
        $this->assertTrue($order->can($order->getID(), DELETE));
        $this->assertFalse($order->can($order->getID(), PURGE));
    }

    public function testBillPurgeNeedsThePurgeRight(): void
    {
        $this->login();
        $bill = $this->createItem(PluginOrderBill::class, [
            'name'        => 'Bill to purge',
            'number'      => 'INV-' . $this->getUniqueString(),
            'entities_id' => $this->getTestRootEntity(true),
        ]);

        $this->assertTrue($bill->can($bill->getID(), PURGE));

        $_SESSION['glpiactiveprofile'][PluginOrderBill::$rightname] = READ | UPDATE | DELETE;
        $this->assertTrue($bill->can($bill->getID(), DELETE));
        $this->assertFalse($bill->can($bill->getID(), PURGE));
    }

    public function testOrderSupplierDetailFollowsTheRightsOnItsOrder(): void
    {
        $this->login();
        $supplier = $this->createSupplier();
        $order    = $this->createOrder(['is_recursive' => 0]);
        $input    = [
            'plugin_order_orders_id' => $order->getID(),
            'suppliers_id'           => $supplier->getID(),
            'entities_id'            => $order->getEntityID(),
            'num_quote'              => 'Q-1',
        ];
        $detail = $this->createItem(PluginOrderOrder_Supplier::class, $input, ['num_quote']);

        $this->assertTrue($detail->can(-1, CREATE, $input));
        $this->assertTrue($detail->can($detail->getID(), UPDATE));
        $this->assertTrue($detail->can($detail->getID(), DELETE));

        // The order is out of the active entities: its lines may not be changed
        $this->setEntity('_test_child_1', false);
        $this->assertFalse($detail->can(-1, CREATE, $input));
        $this->assertFalse($detail->can($detail->getID(), UPDATE));
        $this->assertFalse($detail->can($detail->getID(), DELETE));
    }

    public function testOrderSupplierDetailNeedsTheOrderRight(): void
    {
        $this->login();
        $supplier = $this->createSupplier();
        $order    = $this->createOrder();
        $detail   = $this->createItem(PluginOrderOrder_Supplier::class, [
            'plugin_order_orders_id' => $order->getID(),
            'suppliers_id'           => $supplier->getID(),
            'entities_id'            => $order->getEntityID(),
        ]);

        $_SESSION['glpiactiveprofile'][PluginOrderOrder::$rightname] = READ;
        $this->assertFalse($detail->can($detail->getID(), UPDATE));
        $this->assertFalse($detail->can($detail->getID(), DELETE));
    }

    public function testReferenceSupplierFollowsTheRightsOnItsReference(): void
    {
        $this->login();
        $supplier  = $this->createSupplier();
        $reference = $this->createItem(PluginOrderReference::class, [
            'name'         => 'Reference_' . $this->getUniqueString(),
            'entities_id'  => $this->getTestRootEntity(true),
            'is_recursive' => 0,
            'itemtype'     => 'Computer',
        ]);
        $input = [
            'plugin_order_references_id' => $reference->getID(),
            'suppliers_id'               => $supplier->getID(),
            'entities_id'                => $reference->getEntityID(),
            'price_taxfree'              => 10,
        ];
        $reference_supplier = $this->createItem(PluginOrderReference_Supplier::class, $input);

        $this->assertTrue($reference_supplier->can($reference_supplier->getID(), UPDATE));

        $this->setEntity('_test_child_1', false);
        $this->assertFalse($reference_supplier->can(-1, CREATE, $input));
        $this->assertFalse($reference_supplier->can($reference_supplier->getID(), UPDATE));
        $this->assertFalse($reference_supplier->can($reference_supplier->getID(), DELETE));

        $this->setEntity('_test_root_entity', true);
        $_SESSION['glpiactiveprofile'][PluginOrderReference::$rightname] = READ;
        $this->assertFalse($reference_supplier->can($reference_supplier->getID(), UPDATE));
    }

    public function testSupplierSurveyFollowsTheRightsOnItsOrder(): void
    {
        $this->login();
        $supplier = $this->createSupplier();
        $order    = $this->createOrder(['is_recursive' => 0, 'suppliers_id' => $supplier->getID()]);
        $input    = [
            'plugin_order_orders_id' => $order->getID(),
            'suppliers_id'           => $supplier->getID(),
            'entities_id'            => $order->getEntityID(),
            'answer1'                => 3,
        ];
        $survey = $this->createItem(PluginOrderSurveySupplier::class, $input);

        $this->assertTrue($survey->can($survey->getID(), UPDATE));

        $this->setEntity('_test_child_1', false);
        $this->assertFalse($survey->can(-1, CREATE, $input));
        $this->assertFalse($survey->can($survey->getID(), UPDATE));
        $this->assertFalse($survey->can($survey->getID(), DELETE));
    }
}
