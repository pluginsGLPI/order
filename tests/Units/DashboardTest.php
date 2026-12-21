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
use PluginOrderConfig;
use PluginOrderDashboard;
use PluginOrderOrder;

final class DashboardTest extends OrderTestCase
{
    public function testTheBillsBlockHidesTheOrdersWithoutTheOrderRight(): void
    {
        $this->login();

        $context = PluginOrderDashboard::getContext();
        $this->assertNotNull($context['orders']);
        $this->assertIsArray($context['bills']['not_billed']);

        // Bills only: no order number, supplier or amount of an order
        $_SESSION['glpiactiveprofile'][PluginOrderOrder::$rightname] = 0;
        $_SESSION['glpiactiveprofile'][PluginOrderBill::$rightname]  = READ;
        $context = PluginOrderDashboard::getContext();
        $this->assertNull($context['orders']);
        $this->assertNotNull($context['bills']);
        $this->assertNull($context['bills']['not_billed']);
    }

    public function testTheLateOrdersLinkExcludesTheStatesOfTheTile(): void
    {
        $this->login();

        $config = PluginOrderConfig::getConfig();
        $url    = urldecode(PluginOrderDashboard::getContext()['orders']['is_late_url']);

        foreach ([$config->getDeliveredState(), $config->getPaidState(), $config->getCanceledState()] as $states_id) {
            $this->assertMatchesRegularExpression(
                '/\[searchtype\]=notequals&criteria\[\d+\]\[value\]=' . (int) $states_id . '(&|$)/',
                $url,
            );
        }
    }
}
