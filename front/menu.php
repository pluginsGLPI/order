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
use Glpi\Exception\Http\AccessDeniedHttpException;

Session::checkLoginUser();

// The lists of the plugin the user may view, each card in its own colour
$entries = [];
foreach (
    [
        PluginOrderOrder::class     => [__('Orders', 'order'), 'blue'],
        PluginOrderReference::class => [__('Products references', 'order'), 'green'],
        PluginOrderBill::class      => [__('Bills', 'order'), 'orange'],
    ] as $itemtype => [$label, $color]
) {
    if ($itemtype::canView()) {
        $entries[] = [
            'label' => $label,
            'icon'  => $itemtype::getIcon(),
            'url'   => $itemtype::getSearchURL(),
            'color' => $color,
        ];
    }
}

if ($entries === []) {
    throw new AccessDeniedHttpException();
}

// If there's only one possibility, do not display menu!
if (count($entries) === 1) {
    Html::redirect($entries[0]['url']);
}

Html::header(
    __s("Orders management", "order"),
    $_SERVER['PHP_SELF'],
    "management",
    "PluginOrderMenu",
);

TemplateRenderer::getInstance()->display('@order/menu.html.twig', [
    'entries' => $entries,
]);

Html::footer();
