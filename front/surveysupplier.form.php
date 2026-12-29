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

$PluginOrderSurveySupplier = new PluginOrderSurveySupplier();

if (isset($_POST["add"])) {
    $input = $_POST;
    if ((int) ($input["plugin_order_orders_id"] ?? 0) > 0 && $PluginOrderSurveySupplier->can(-1, CREATE, $input)) {
        $PluginOrderSurveySupplier->add($input);
    }

    Html::redirect($_SERVER['HTTP_REFERER']);
} elseif (isset($_POST["delete"])) {
    foreach (array_keys($_POST["check"] ?? []) as $ID) {
        if ($PluginOrderSurveySupplier->can((int) $ID, DELETE)) {
            $PluginOrderSurveySupplier->delete(["id" => (int) $ID], false, false);
        }
    }

    Html::redirect($_SERVER['HTTP_REFERER']);
} elseif (isset($_POST["update"])) {
    $input = $_POST;
    if ($PluginOrderSurveySupplier->can((int) ($input["id"] ?? 0), UPDATE, $input)) {
        $PluginOrderSurveySupplier->update($input);
    }

    Html::redirect($_SERVER['HTTP_REFERER']);
} else {
    $PluginOrderSurveySupplier->checkGlobal(READ);
    Html::header(
        __s("Orders management", "order"),
        $_SERVER['PHP_SELF'],
        "management",
        "PluginOrderMenu",
        "order",
    );
    $PluginOrderSurveySupplier->display($_GET);
    Html::footer();
}
