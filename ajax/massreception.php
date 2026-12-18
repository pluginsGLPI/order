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

header("Content-Type: text/html; charset=UTF-8");

Html::header_nocache();

Session::checkLoginUser();
Session::checkRight(PluginOrderOrder::$rightname, READ);
(new PluginOrderOrder())->check($_POST['plugin_order_orders_id'], READ);

$orders_id     = (int) $_POST['plugin_order_orders_id'];
$references_id = (int) $_POST['plugin_order_references_id'];
$nb            = (new PluginOrderReception())->checkItemStatus(
    $orders_id,
    $references_id,
    PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED,
);

TemplateRenderer::getInstance()->display(
    '@order/reception_bulk_form.html.twig',
    PluginOrderReception::getBulkReceptionFields($orders_id, $references_id, (int) $nb),
);
