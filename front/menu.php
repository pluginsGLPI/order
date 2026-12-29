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

/** @var array $CFG_GLPI */
global $CFG_GLPI;

Session::checkLoginUser();

Html::header(
    __s("Orders management", "order"),
    $_SERVER['PHP_SELF'],
    "management",
    "PluginOrderMenu",
);

//If there's only one possibility, do not display menu!
// Orders always come with their order lines, so they never are the only possibility.
if (!PluginOrderOrder::canView() && PluginOrderReference::canView() && !PluginOrderBill::canView()) {
    Html::redirect(Toolbox::getItemTypeSearchURL('PluginOrderReference'));
} elseif (!PluginOrderOrder::canView() && !PluginOrderReference::canView() && PluginOrderBill::canView()) {
    Html::redirect(Toolbox::getItemTypeSearchURL('PluginOrderBill'));
}

if (PluginOrderOrder::canView() || PluginOrderReference::canView()) {
    echo "<div class='center'>";
    echo "<table class='tab_cadre'>";
    echo "<tr><th colspan='2'>" . __s("Orders management", "order") . "</th></tr>";

    if (PluginOrderOrder::canView()) {
        echo "<tr class='tab_bg_1 center'>";
        echo "<td><i class='fa-2x " . PluginOrderOrder::getIcon() . "'></i></td>";
        echo "<td><a href='" . Toolbox::getItemTypeSearchURL('PluginOrderOrder') . "'>"
         . __s("Orders", "order") . "</a></td></tr>";
    }

    if (PluginOrderOrder_Item::canView()) {
        echo "<tr class='tab_bg_1 center'>";
        echo "<td><i class='fa-2x " . PluginOrderOrder_Item::getIcon() . "'></i></td>";
        echo "<td><a href='" . PluginOrderOrder_Item::getSearchURL() . "'>"
         . __s("Order lines", "order") . "</a></td></tr>";
    }

    if (PluginOrderReference::canView()) {
        echo "<tr class='tab_bg_1 center'>";
        echo "<td><i class='fa-2x " . PluginOrderReference::getIcon() . "'></i></td>";
        echo "<td><a href='" . Toolbox::getItemTypeSearchURL('PluginOrderReference') . "'>"
         . __s("Products references", "order") . "</a></td></tr>";
    }

    if (PluginOrderBill::canView()) {
        echo "<tr class='tab_bg_1 center'>";
        echo "<td><i class='fa-2x " . PluginOrderBill::getIcon() . "'></i></td>";
        echo "<td><a href='" . Toolbox::getItemTypeSearchURL('PluginOrderBill') . "'>"
         . __s("Bills", "order") . "</a></td></tr>";
    }

    echo "</table></div>";
} else {
    echo "<div class='center'><br><br><img src=\"" . $CFG_GLPI["root_doc"]
         . '/pics/warning.png" alt="warning"><br><br>';
    echo "<b>" . __s("Access denied") . "</b></div>";
}

Html::footer();
