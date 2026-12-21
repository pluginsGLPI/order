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
use PluginOrderConfig;
use PluginOrderSurveySupplier;

final class SurveySupplierTest extends OrderTestCase
{
    public function testNotationOfASupplierWithoutSurvey(): void
    {
        $this->login();
        $supplier = $this->createSupplier();

        // No survey: no division by zero
        $this->assertSame(0, (new PluginOrderSurveySupplier())->getNotation($supplier->getID(), 'answer1'));
    }

    public function testNotationAveragesTheSurveysOfTheSupplierOrders(): void
    {
        $this->login();
        $supplier = $this->createSupplier();
        $other    = $this->createSupplier('Other supplier');

        foreach ([[$supplier, 2], [$supplier, 4], [$other, 0]] as [$order_supplier, $mark]) {
            $order = $this->createOrder(['suppliers_id' => $order_supplier->getID()]);
            $this->createItem(PluginOrderSurveySupplier::class, [
                'plugin_order_orders_id' => $order->getID(),
                'suppliers_id'           => $order_supplier->getID(),
                'entities_id'            => $order->getEntityID(),
                'answer1'                => $mark,
                'comment'                => '<b>Late</b>',
            ]);
        }

        $survey = new PluginOrderSurveySupplier();
        $this->assertEquals(3, $survey->getNotation($supplier->getID(), 'answer1'));
        // Only the questions of the survey
        $this->assertSame(0, $survey->getNotation($supplier->getID(), 'id'));

        $config = new PluginOrderConfig();
        $this->assertTrue($config->update(['id' => 1, 'use_supplier_satisfaction' => 1]));
        PluginOrderConfig::getConfig(true);

        ob_start();
        PluginOrderSurveySupplier::showGlobalNotation($supplier->getID());
        $output = ob_get_clean();

        // The surveys of the supplier orders, their comment escaped
        $this->assertSame(2, substr_count($output, '&lt;b&gt;Late&lt;/b&gt;'));
        $this->assertStringNotContainsString('<b>Late</b>', $output);
    }
}
