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

Session::checkLoginUser();

$_GET["id"] ??= "";

$_GET["withtemplate"] ??= "";

$_GET["plugin_order_orders_id"] ??= "";

$supplier = new PluginOrderOrder_Supplier();
$order    = new PluginOrderOrder();

if (isset($_POST["add"])) {
    $input = $_POST;
    if ((int) ($input["plugin_order_orders_id"] ?? 0) > 0 && $supplier->can(-1, CREATE, $input) && $supplier->add($input)) {
        $new_value = __s("Add") . " ";
        if ($_POST["num_quote"]) {
            $new_value .= __s("Quote number", "order") . " " . $_POST["num_quote"];
        }

        if ($_POST["num_order"]) {
            $new_value .= " - " . __s("Order number") . " : " . $_POST["num_order"];
        }

        $order->addHistory('PluginOrderOrder', "", $new_value, $_POST["plugin_order_orders_id"]);
    }

    Html::back();
} elseif (isset($_POST["delete"])) {
    foreach (array_keys($_POST["check"] ?? []) as $ID) {
        if (!$supplier->can((int) $ID, DELETE)) {
            continue;
        }

        $orders_id = $supplier->fields["plugin_order_orders_id"];
        if ($supplier->delete(["id" => (int) $ID], false, false)) {
            $new_value = __s("Delete", "order") . " " . __s("Supplier Detail", "order") . " : " . (int) $ID;
            $order->addHistory('PluginOrderOrder', "", $new_value, $orders_id);
        }
    }

    Html::back();
} elseif (isset($_POST["update"])) {
    $input = $_POST;
    if ($supplier->can((int) ($input["id"] ?? 0), UPDATE, $input)) {
        $supplier->update($input);
    }

    Html::back();
} else {
    Html::header(__s("Orders management", "order"), '', "plugins", "order", "order");
    $supplier->showForm(
        $_GET["id"],
        ['plugin_order_orders_id' => $_GET["plugin_order_orders_id"]],
    );
    Html::footer();
}
