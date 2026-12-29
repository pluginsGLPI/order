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
 * @copyright Copyright (C) 2009-2026 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Order\Tests\Units;

use Computer;
use GlpiPlugin\Order\Tests\OrderTestCase;
use PluginOrderBill;
use PluginOrderConfig;
use PluginOrderMenu;
use PluginOrderOrder;
use PluginOrderOrder_Item;
use PluginOrderOrder_Supplier;
use PluginOrderOrderState;
use PluginOrderReception;
use PluginOrderReference;
use PluginOrderReference_Supplier;
use Search;

final class OrderItemTest extends OrderTestCase
{
    public function testSearchOptionLabelsAreNotEscaped(): void
    {
        $this->login();

        // GLPI escapes the labels when it renders them, so they must stay raw.
        $itemtypes = [
            Computer::class,
            PluginOrderBill::class,
            PluginOrderConfig::class,
            PluginOrderOrder::class,
            PluginOrderOrder_Item::class,
            PluginOrderOrder_Supplier::class,
            PluginOrderReception::class,
            PluginOrderReference::class,
            PluginOrderReference_Supplier::class,
        ];
        foreach ($itemtypes as $itemtype) {
            foreach (Search::getOptions($itemtype) as $id => $option) {
                if (isset($option['name'])) {
                    $this->assertSame(
                        html_entity_decode($option['name'], ENT_QUOTES),
                        $option['name'],
                        sprintf('Search option %s of %s has an escaped label.', $id, $itemtype),
                    );
                }
            }
        }

        $this->assertSame(
            "Manufacturer's product reference",
            Search::getOptions(PluginOrderOrder_Item::class)[7]['name'],
        );
    }

    public function testGetClassesIncludesNativeGlpiAssets(): void
    {
        $this->login();

        $classes = PluginOrderOrder_Item::getClasses(true);

        // Order lines can natively point to these core GLPI asset types.
        $this->assertContains(Computer::class, $classes);
        $this->assertContains('Monitor', $classes);
        $this->assertContains('NetworkEquipment', $classes);
        $this->assertContains('Printer', $classes);
        $this->assertContains('SoftwareLicense', $classes);
    }

    public function testAddDetailsCreatesOneLinePerQuantity(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $order     = $this->createOrder();
        $reference = $this->createReference($supplier, Computer::class, 250);

        $lines = $this->addReferenceToOrder($order, $reference, 3, 250, 10);

        $this->assertCount(3, $lines);
        foreach ($lines as $line) {
            $this->assertSame($order->getID(), (int) $line['plugin_order_orders_id']);
            $this->assertSame($reference->getID(), (int) $line['plugin_order_references_id']);
            $this->assertSame(Computer::class, $line['itemtype']);
            // 250 - 10% discount = 225
            $this->assertEqualsWithDelta(225.0, (float) $line['price_discounted'], 0.001);
        }
    }

    public function testGetAllPricesSumsOrderLines(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $order     = $this->createOrder();
        $reference = $this->createReference($supplier, Computer::class, 100);

        $this->addReferenceToOrder($order, $reference, 2, 100, 0);

        $order_item = new PluginOrderOrder_Item();
        $prices     = $order_item->getAllPrices($order->getID());

        $this->assertEqualsWithDelta(200.0, (float) $prices['priceHT'], 0.001);
    }

    public function testDeletingOrderItemDoesNotDeleteTheOrder(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $order     = $this->createOrder();
        $reference = $this->createReference($supplier, Computer::class, 100);
        $lines     = $this->addReferenceToOrder($order, $reference, 1, 100, 0);

        $order_item = new PluginOrderOrder_Item();
        $this->assertTrue($order_item->delete(['id' => $lines[0]['id']], true));

        $this->assertCount(
            0,
            $order_item->find(['id' => $lines[0]['id']]),
        );
        $this->assertTrue($order->getFromDB($order->getID()));
    }

    public function testSearchWithAllColumnsDisplayed(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $order     = $this->createOrder();
        $reference = $this->createReference($supplier, Computer::class, 100);
        $reference = $this->updateItem(PluginOrderReference::class, $reference->getID(), [
            'manufacturers_reference' => 'MFR-REF-42',
        ]);
        $this->addReferenceToOrder($order, $reference, 1, 100, 0);

        $options = array_filter(
            array_keys(Search::getOptions(PluginOrderOrder_Item::class)),
            'is_int',
        );

        $data = Search::getDatas(PluginOrderOrder_Item::class, [
            'criteria' => [[
                'field'      => 7,
                'searchtype' => 'contains',
                'value'      => 'MFR-REF-42',
            ],
            ],
        ], $options);

        $this->assertSame(1, $data['data']['totalcount']);
        $row = $data['data']['rows'][0];
        $this->assertSame($reference->fields['name'], $row['PluginOrderOrder_Item_6'][0]['name']);
        $this->assertSame('MFR-REF-42', $row['PluginOrderOrder_Item_7'][0]['name']);
    }

    public function testSearchDisplaysAndFiltersOnOrderColumns(): void
    {
        $this->login();

        $supplier  = $this->createSupplier();
        $reference = $this->createReference($supplier, Computer::class, 100);

        $order = $this->createOrder([
            'suppliers_id' => $supplier->getID(),
            'order_date'   => '2026-11-20',
        ]);
        $this->addReferenceToOrder($order, $reference, 2, 100, 0);

        // Lines of another order must not match the order number criterion.
        $other_order = $this->createOrder();
        $this->addReferenceToOrder($other_order, $reference, 1, 100, 0);

        $state = $this->createItem(PluginOrderOrderState::class, [
            'name' => 'Order state ' . $this->getUniqueString(),
        ]);
        $order = $this->updateItem(PluginOrderOrder::class, $order->getID(), [
            'plugin_order_orderstates_id' => $state->getID(),
        ]);

        $data = Search::getDatas(PluginOrderOrder_Item::class, [
            'criteria' => [[
                'field'      => 100,
                'searchtype' => 'contains',
                'value'      => $order->fields['num_order'],
            ],
            ],
        ], [9, 100, 101, 102, 103, 104]);

        $this->assertSame(2, $data['data']['totalcount']);
        foreach ($data['data']['rows'] as $row) {
            $this->assertSame($order->fields['num_order'], $row['PluginOrderOrder_Item_100'][0]['name']);
            $this->assertSame($order->fields['name'], $row['PluginOrderOrder_Item_101'][0]['name']);
            $this->assertSame('2026-11-20', $row['PluginOrderOrder_Item_102'][0]['name']);
            $this->assertSame($state->fields['name'], $row['PluginOrderOrder_Item_103'][0]['name']);
            $this->assertSame($supplier->fields['name'], $row['PluginOrderOrder_Item_104'][0]['name']);
            $this->assertSame(
                PluginOrderReception::getReceptionStatusLabel(PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED),
                $row['PluginOrderOrder_Item_9']['displayname'],
            );
        }
    }

    public function testOrderLinesAreInTheMenu(): void
    {
        $this->login();

        $menu = PluginOrderMenu::getMenuContent();

        $this->assertArrayHasKey('orderitem', $menu['options']);
        $this->assertSame(
            PluginOrderOrder_Item::getSearchURL(false),
            $menu['options']['orderitem']['page'],
        );
    }
}
