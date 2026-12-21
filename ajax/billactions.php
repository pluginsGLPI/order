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

use Glpi\Application\View\TemplateRenderer;

Session::checkRight(PluginOrderBill::$rightname, READ);

header("Content-Type: text/html; charset=UTF-8");

Html::header_nocache();

if (isset($_POST["action"])) {
    $orders_id  = null;
    $bills_html = null;
    if ($_POST["action"] === "bill") {
        $orders_id  = (int) $_POST["plugin_order_orders_id"];
        $bills_html = PluginOrderBill::dropdown([
            'condition' => ['plugin_order_orders_id' => $orders_id],
            'display'   => false,
        ]);
    }

    TemplateRenderer::getInstance()->display('@order/bill_actions.html.twig', [
        'orders_id'  => $orders_id,
        'bills_html' => $bills_html,
        'state_html' => PluginOrderBillState::dropdown(['comments' => true, 'display' => false]),
    ]);
}
