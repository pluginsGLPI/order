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
use Glpi\Exception\Http\BadRequestHttpException;

/*
 * Wizards creating an order, a product reference or a bill (PluginOrderWizard): shown on GET,
 * created on POST, shown again with the posted values when a check fails.
 */

Session::checkCentralAccess();

$type = (string) ($_REQUEST['type'] ?? '');
if (!in_array($type, PluginOrderWizard::TYPES, true)) {
    throw new BadRequestHttpException();
}

if (!PluginOrderWizard::canUse($type)) {
    throw new AccessDeniedHttpException();
}

$wizard = new PluginOrderWizard();
$posted = isset($_POST['create']);

if ($posted) {
    $created = match ($type) {
        'order'     => $wizard->createOrder($_POST),
        'reference' => $wizard->createReference($_POST),
        'bill'      => $wizard->createBill($_POST),
    };

    if ($created !== false) {
        if ($type === 'reference' && !empty($_POST['again'])) {
            Session::addMessageAfterRedirect(__s('Product reference created', 'order'));
            Html::redirect(PluginOrderWizard::getWizardURL('reference', [
                'again'    => 1,
                'itemtype' => (string) $_POST['itemtype'],
            ]));
        }

        Html::redirect(match ($type) {
            'order'     => PluginOrderOrder::getFormURLWithID($created),
            'reference' => PluginOrderReference::getFormURLWithID($created),
            'bill'      => PluginOrderBill::getFormURLWithID($created),
        });
    }

    foreach ($wizard->errors as $error) {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
}

[$title, $sector_option] = match ($type) {
    'order'     => [__('New order', 'order'), 'order'],
    'reference' => [__('New product reference', 'order'), 'references'],
    'bill'      => [__('New bill', 'order'), 'bill'],
};

Html::header($title, $_SERVER['PHP_SELF'], 'management', 'PluginOrderMenu', $sector_option);

$context = match ($type) {
    'order'     => $wizard->getOrderContext(
        (int) ($_GET['templates_id'] ?? 0),
        $posted ? $_POST : null,
        $posted ? array_values(array_filter((array) ($_POST['lines'] ?? []), is_array(...))) : null,
    ),
    'reference' => $wizard->getReferenceContext(
        $posted ? $_POST : null,
        $posted ? array_values(array_filter((array) ($_POST['suppliers'] ?? []), is_array(...))) : null,
    ),
    'bill'      => $wizard->getBillContext(
        (int) ($_POST['plugin_order_orders_id'] ?? $_GET['plugin_order_orders_id'] ?? 0),
        $posted ? $_POST : null,
    ),
};

TemplateRenderer::getInstance()->display('@order/wizard_' . $type . '.html.twig', $context);

Html::footer();
