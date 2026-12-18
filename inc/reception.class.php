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

class PluginOrderReception extends CommonDBChild
{
    public static string $rightname          = 'plugin_order_order';

    public bool $dohistory                 = true;

    public static string $itemtype           = 'PluginOrderOrder';

    public static string $items_id           = 'plugin_order_orders_id';

    public static int $checkParentRights  = self::DONT_CHECK_ITEM_RIGHTS;


    public static function getTable($classname = null)
    {
        return "glpi_plugin_order_orders_items";
    }


    public static function getTypeName($nb = 0)
    {
        return __s("Delivery", "order");
    }

    public static function getIcon()
    {
        return 'ti ti-truck-delivery';
    }

    public function canUpdateItem(): bool
    {
        return Session::haveRight(PluginOrderOrder::$rightname, PluginOrderOrder::RIGHT_DELIVERY);
    }


    public function canViewItem(): bool
    {
        return Session::haveRight(PluginOrderOrder::$rightname, PluginOrderOrder::RIGHT_DELIVERY)
         && Session::haveRight(PluginOrderOrder::$rightname, READ);
    }


    public function getOrdersID()
    {
        return $this->fields["plugin_order_orders_id"];
    }


    public function getFromDBByOrder($plugin_order_orders_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $query = [
            'FROM' => self::getTable(),
            'WHERE' => ['plugin_order_orders_id' => $plugin_order_orders_id],
        ];
        $result = $DB->request($query);

        foreach ($result as $fields) {
            $this->fields = $fields;
            return is_array($this->fields) && count($this->fields);
        }

        return false;
    }


    public function checkThisItemStatus($detailID, $states_id)
    {
        $order_item = new PluginOrderOrder_Item();
        $order_item->getFromDB($detailID);
        return $order_item->fields["states_id"] == $states_id;
    }


    public function checkItemStatus($plugin_order_orders_id, $plugin_order_references_id, $states_id)
    {
        return countElementsInTable(
            "glpi_plugin_order_orders_items",
            [
                'plugin_order_orders_id' => $plugin_order_orders_id,
                'plugin_order_references_id' => $plugin_order_references_id,
                'states_id' => $states_id,
            ],
        );
    }


    public function deleteDelivery($detailID)
    {
        /** @var DBmysql $DB */
        global $DB;

        $detail = new PluginOrderOrder_Item();
        $detail->getFromDB($detailID);

        if ($detail->fields["itemtype"] == 'SoftwareLicense') {
            $iterator = $detail->queryRef(
                $_POST["plugin_order_orders_id"],
                $detail->fields["plugin_order_references_id"],
                $detail->fields["price_taxfree"],
                $detail->fields["discount"],
                PluginOrderOrder::ORDER_DEVICE_DELIVRED,
            );
            $nb = count($iterator);

            if ($nb !== 0) {
                foreach ($iterator as $data) {
                    $detailID = $data['id'];
                    $detail->update([
                        "id"                             => $detailID,
                        "delivery_date"                  => 'NULL',
                        "states_id"                      => PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED,
                        "delivery_number"                => "",
                        "plugin_order_deliverystates_id" => 0,
                        "delivery_comment"               => "",
                    ]);
                }
            }
        } else {
            $detail->update([
                "id"                             => $detailID,
                "date"                           => 0,
                "states_id"                      => PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED,
                "delivery_number"                => "",
                "plugin_order_deliverystates_id" => 0,
                "delivery_comment"               => "",
            ]);
        }
    }


    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }


    public function showForm($ID, $options = [])
    {
        $this->initForm($ID, $options);

        $order_order = new PluginOrderOrder();
        $order_order->getFromDB($this->getOrdersID());

        $order_reference = new PluginOrderReference();
        $order_reference->getFromDB($this->fields["plugin_order_references_id"]);

        $canedit = $order_order->can($this->getOrdersID(), UPDATE)
                 && !$order_order->canUpdateOrder()
                 && !$order_order->isCanceled();

        if ($this->fields['itemtype'] == 'PluginOrderReferenceFree') {
            $reference_html = htmlescape($order_reference->fields["name"] ?? '');
        } else {
            $reference_html = $order_reference->getReceptionReferenceLink([
                'id'   => $this->fields["plugin_order_references_id"],
                'name' => $order_reference->fields["name"] ?? '',
            ]);
        }

        $options['candel'] = false;

        TemplateRenderer::getInstance()->display('@order/reception_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'orders_id'      => (int) $this->getOrdersID(),
            'reference_html' => $reference_html,
            'canedit'        => $canedit,
            'delivery_date'  => Html::convDate($this->fields["delivery_date"]),
            'deliverystate'  => Dropdown::getDropdownName(
                "glpi_plugin_order_deliverystates",
                (int) $this->fields["plugin_order_deliverystates_id"],
            ),
            'bill_editable'  => Session::haveRight(PluginOrderBill::$rightname, UPDATE),
            'bill_visible'   => Session::haveRight(PluginOrderBill::$rightname, READ),
            'bill'           => Dropdown::getDropdownName(
                "glpi_plugin_order_bills",
                (int) $this->fields["plugin_order_bills_id"],
            ),
        ]);

        return true;
    }


    public function showOrderReception($orders_id)
    {
        $order_order = new PluginOrderOrder();
        $order_item  = new PluginOrderOrder_Item();
        $reference   = new PluginOrderReference();
        $order_order->getFromDB($orders_id);

        Session::initNavigateListItems(
            static::class,
            __s("Order", "order") . " = " . $order_order->fields["name"],
        );

        $canedit = self::canCreate()
                 && !$order_order->canUpdateOrder()
                 && !$order_order->isCanceled();

        $numref = 0;
        foreach (['glpi_plugin_order_references', 'glpi_plugin_order_referencefrees'] as $table) {
            $result = $order_item->queryDetail($orders_id, $table);
            $numref += count($result);
            foreach ($result as $data_ref) {
                $this->showOrderReceptionItem(
                    $data_ref,
                    count($result),
                    $canedit,
                    $reference,
                    $order_item,
                    $orders_id,
                    $order_order,
                    $table,
                );
            }
        }

        if ($numref === 0) {
            TemplateRenderer::getInstance()->display('@order/reception_items.html.twig', [
                'numref' => 0,
            ]);
        }
    }

    public function showOrderReceptionItem($data_ref, $numref, $canedit, $reference, $order_item, $orders_id, $order_order, $table)
    {
        /** @var DBmysql $DB */
        global $DB;

        if (!$numref) {
            TemplateRenderer::getInstance()->display('@order/reception_items.html.twig', [
                'numref' => 0,
            ]);

            return;
        }

        $references_id = $data_ref["id"];
        $typeRef       = $data_ref["itemtype"];
        $is_free       = $table == 'glpi_plugin_order_referencefrees';
        $candeliver    = $order_order->canDeliver();
        $canmassive    = $candeliver
                       && $this->checkItemStatus(
                           $orders_id,
                           $references_id,
                           PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED,
                       );

        $item = getItemForItemtype($typeRef);
        $rand = mt_rand();

        $criteria = [
            'SELECT' => [
                'items.id AS IDD',
                'ref.id AS id',
                'ref.templates_id',
                'items.states_id',
                'items.entities_id',
                'items.comment',
                'items.plugin_order_deliverystates_id',
                'items.delivery_date',
                'items.delivery_number',
                'ref.name',
                'ref.itemtype',
                'items.items_id',
            ],
            'FROM' => 'glpi_plugin_order_orders_items AS items',
            'INNER JOIN' => [
                $table . ' AS ref' => [
                    'ON' => [
                        'items' => 'plugin_order_references_id',
                        'ref' => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'items.plugin_order_orders_id' => $orders_id,
                'items.plugin_order_references_id' => $references_id,
                'items.discount' => ['LIKE', $data_ref["discount"]],
                'items.price_taxfree' => ['LIKE', $data_ref["price_taxfree"]],
            ],
            'ORDER' => 'ref.name',
        ];

        if ($typeRef == 'SoftwareLicense') {
            $criteria['GROUPBY'] = 'ref.name';
        }

        $link                = Toolbox::getItemTypeFormURL(static::class);
        $entity_names        = [];
        $deliverystate_names = [];
        $rows                = [];
        foreach ($DB->request($criteria) as $data) {
            $detailID = (int) $data["IDD"];
            Session::addToNavigateListItems(static::class, $detailID);

            $delivered = $data["states_id"] == PluginOrderOrder::ORDER_DEVICE_DELIVRED;
            $entity_names[$data["entities_id"]] ??= Dropdown::getDropdownName(getTableForItemType(Entity::class), (int) $data["entities_id"]);
            $deliverystate_names[$data["plugin_order_deliverystates_id"]] ??= Dropdown::getDropdownName(
                "glpi_plugin_order_deliverystates",
                (int) $data["plugin_order_deliverystates_id"],
            );

            $rows[] = [
                'id'             => $detailID,
                'checkable'      => $candeliver && ($typeRef == 'SoftwareLicense' || $data["states_id"] == PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED),
                'tooltip'        => Html::showToolTip((string) $data['comment'], ['display' => false]),
                'reference'      => $is_free ? htmlescape((string) $data['name']) : $reference->getReceptionReferenceLink($data),
                'status'         => self::getReceptionStatusLabel((int) $data["states_id"]),
                'url'            => $canedit && $delivered ? $link . '?id=' . $detailID : null,
                'entity'         => $entity_names[$data["entities_id"]],
                'delivery_date'  => Html::convDate($data["delivery_date"]),
                'delivery_number' => (string) ($data["delivery_number"] ?? ''),
                'deliverystate'  => $deliverystate_names[$data["plugin_order_deliverystates_id"]],
                'hidden'         => [
                    'id'                         => $detailID,
                    'name'                       => $data["name"],
                    'plugin_order_references_id' => $data["id"],
                    'itemtype'                   => $data["itemtype"],
                    'templates_id'               => $data["templates_id"],
                    'states_id'                  => $data["states_id"],
                ],
            ];
        }

        $container = 'mass' . self::class . $rand;

        TemplateRenderer::getInstance()->display('@order/reception_items.html.twig', [
            'numref'         => (int) $numref,
            'rand'           => $rand,
            'item_type_name' => $item !== false ? $item->getTypeName() : (string) $typeRef,
            'manufacturer'   => Dropdown::getDropdownName("glpi_manufacturers", (int) $data_ref["manufacturers_id"]),
            'reference_html' => $is_free ? htmlescape((string) $data_ref['name']) : $reference->getReceptionReferenceLink($data_ref),
            'delivered'      => $order_item->getDeliveredQuantity(
                $orders_id,
                $references_id,
                $data_ref["price_taxfree"],
                $data_ref["discount"],
            ),
            'total'          => $order_item->getTotalQuantityByRefAndDiscount(
                $orders_id,
                $references_id,
                $data_ref["price_taxfree"],
                $data_ref["discount"],
            ),
            'show_id'        => $typeRef != 'SoftwareLicense',
            'candeliver'     => $candeliver,
            'canmassive'     => $canmassive && $rows !== [],
            'container'      => $container,
            'massive_params' => [
                'container'   => $container,
                'item'        => $order_order,
                'rand'        => $rand,
                'extraparams' => [
                    'massive_action_fields'      => [
                        'plugin_order_orders_id',
                        'plugin_order_references_id',
                    ],
                    'plugin_order_orders_id'     => $orders_id,
                    'plugin_order_references_id' => $references_id,
                ],
            ],
            'rows'           => $rows,
            'bulk'           => $this->getBulkReceptionContext($order_order, $orders_id, $references_id, $typeRef),
        ]);
    }

    /**
     * Context of the bulk reception form of a reference of an order, null when it is not offered
     *
     * @param PluginOrderOrder $order_order   Order object
     * @param int              $orders_id     Order ID
     * @param int              $references_id Reference ID
     * @param string           $typeRef       Reference type
     *
     * @return array<string, mixed>|null
     */
    private function getBulkReceptionContext($order_order, $orders_id, $references_id, $typeRef): ?array
    {
        if (!$order_order->canDeliver() || $typeRef == 'SoftwareLicense') {
            return null;
        }

        $nb = $this->checkItemStatus($orders_id, $references_id, PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED);
        if (!$nb) {
            return null;
        }

        return self::getBulkReceptionFields((int) $orders_id, (int) $references_id, (int) $nb);
    }

    /**
     * Fields of the bulk reception form (front/reception.form.php, bulk_reception)
     *
     * @return array<string, mixed>
     */
    public static function getBulkReceptionFields(int $orders_id, int $references_id, int $nb): array
    {
        $config = PluginOrderConfig::getConfig();

        return [
            'form_url'      => Toolbox::getItemTypeFormURL(self::class),
            'orders_id'     => $orders_id,
            'references_id' => $references_id,
            'nb'            => $nb,
            'today'         => date("Y-m-d"),
            'ask_generate'  => $config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK,
            'generate'      => $config->canGenerateAsset(),
            'generated'     => [
                'name'        => $config->fields['generated_name'],
                'serial'      => $config->fields['generated_serial'],
                'otherserial' => $config->fields['generated_otherserial'],
            ],
            'rand'          => mt_rand(),
        ];
    }

    public function getForbiddenStandardMassiveAction()
    {
        $forbidden   = parent::getForbiddenStandardMassiveAction();
        $forbidden[] = 'update';
        $forbidden[] = 'purge';
        $forbidden[] = 'ObjectLock:unlock';
        return $forbidden;
    }


    public function getSpecificMassiveActions($checkitem = null)
    {
        $actions = parent::getSpecificMassiveActions($checkitem);

        //remove native transfer action
        unset($actions[MassiveAction::class . MassiveAction::CLASS_ACTION_SEPARATOR . 'add_transfer_list']);
        $sep     = self::class . MassiveAction::CLASS_ACTION_SEPARATOR;

        $actions[$sep . 'reception'] = __s("Take item delivery", "order");
        $actions[$sep . 'transfer_order_item'] = _x('button', 'Add to transfer list');

        return $actions;
    }


    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        $reception = new self();
        match ($ma->getAction()) {
            'reception' => $reception->showReceptionForm($ma->POST),
            'transfer_order_item' => $reception->showTransferForm($ma->POST),
            default => parent::showMassiveActionsSubForm($ma),
        };

        return parent::showMassiveActionsSubForm($ma);
    }


    public static function processMassiveActionsForOneItemtype(
        MassiveAction $ma,
        CommonDBTM $item,
        array $ids,
    ) {

        $reception  = new PluginOrderReception();
        switch ($ma->getAction()) {
            case 'transfer_order_item':
                foreach ($ids as $id) {
                    $order_item = new PluginOrderOrder_Item();
                    $input = [
                        'id' => $id,
                        'entities_id' => $ma->getInput()['entities_id'],
                    ];

                    if ($order_item->update($input)) {
                        $ma->itemDone(self::class, $id, MassiveAction::ACTION_OK);
                    } else {
                        $ma->itemDone(self::class, $id, MassiveAction::ACTION_KO);
                        $ma->addMessage($item->getErrorMessage(ERROR_ON_ACTION));
                    }
                }

                break;

            case 'reception':
                $reception->updateReceptionStatus($ma);
                break;
        }

        parent::processMassiveActionsForOneItemtype($ma, $item, $ids);
    }


    public function showTransferForm($params = [])
    {
        $plugin_order_orders_id = $params['plugin_order_orders_id'];
        $order = new PluginOrderOrder();
        $order->getFromDB($plugin_order_orders_id);

        echo "<label class='order_ma'>" . __s("Destination entity", "order") . "</label>";
        Entity::Dropdown([
            'name'        => "entities_id",
            'entity'      => $order->fields['entities_id'],
            'entity_sons' => $order->fields['is_recursive'],
        ]);
        echo "<br/><br/>";
    }


    public function showReceptionForm($params = [])
    {
        $config = PluginOrderConfig::getConfig();

        TemplateRenderer::getInstance()->display('@order/reception_massive_form.html.twig', [
            'today'        => date("Y-m-d"),
            'ask_generate' => $config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK,
            'generate'     => [
                PluginOrderConfig::CONFIG_NEVER => __('No'),
                PluginOrderConfig::CONFIG_YES   => __('Yes'),
            ],
            'generated'    => [
                'name'        => $config->fields['generated_name'],
                'serial'      => $config->fields['generated_serial'],
                'otherserial' => $config->fields['generated_otherserial'],
            ],
        ]);
    }

    public function getReceptionStatus($ID)
    {
        $detail = new PluginOrderOrder_Item();
        $detail->getFromDB($ID);

        return self::getReceptionStatusLabel((int) $detail->fields["states_id"]);
    }


    public static function getReceptionStatusLabel(int $states_id): string
    {
        return match ($states_id) {
            PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED => __s("Waiting for delivery", "order"),
            PluginOrderOrder::ORDER_DEVICE_DELIVRED => __s("Taken delivery", "order"),
            default => "",
        };
    }


    public function updateBulkReceptionStatus($params)
    {
        /** @var DBmysql $DB */
        global $DB;

        $criteria = [
            'SELECT' => ['id', 'itemtype', 'entities_id'],
            'FROM' => 'glpi_plugin_order_orders_items',
            'WHERE' => [
                'plugin_order_orders_id' => $params["plugin_order_orders_id"],
                'plugin_order_references_id' => $params["plugin_order_references_id"],
                'states_id' => 0,
            ],
        ];

        $result  = $DB->request($criteria);
        $nb      = count($result);

        if ($nb < $params['number_reception']) {
            Session::addMessageAfterRedirect(__s("Not enough items to deliver", "order"), true, ERROR);
        } else {
            $i = 0;
            foreach ($result as $row) {
                if ($i >= $params['number_reception']) {
                    break;
                }

                $this->receptionOneItem(
                    $row['id'],
                    $params['plugin_order_orders_id'],
                    $params["delivery_date"],
                    $params["delivery_number"],
                    $params["plugin_order_deliverystates_id"],
                );

                // Automatic generate asset
                $options = [
                    "itemtype"                   => $row["itemtype"],
                    "items_id"                   => $row["id"],
                    "entities_id"                => $_SESSION['glpiactive_entity'],
                    "plugin_order_orders_id"     => $params['plugin_order_orders_id'],
                    "plugin_order_references_id" => $params["plugin_order_references_id"],
                ];

                $config = PluginOrderConfig::getConfig();
                if ($config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK) {
                    $options['manual_generate'] = $params['manual_generate'];
                    if ($params['manual_generate'] == 1) {
                        $options['name']            = $params['generated_name'];
                        $options['serial']          = $params['generated_serial'];
                        $options['otherserial']     = $params['generated_otherserial'];
                        $options['generate_assets'] = $params['generate_assets'];
                    }
                }

                self::generateAsset($options);
                $i++;
            }

            self::updateDelivryStatus($params['plugin_order_orders_id']);
        }
    }


    public function receptionOneItem($detailID, $orders_id, $delivery_date, $delivery_nb, $state_id)
    {
        $detail = new PluginOrderOrder_Item();
        $detail->update([
            "id"                             => $detailID,
            "delivery_date"                  => $delivery_date,
            "states_id"                      => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
            "delivery_number"                => $delivery_nb,
            "plugin_order_deliverystates_id" => $state_id,
        ]);

        Session::addMessageAfterRedirect(__s("Item successfully taken delivery", "order"), true);
    }


    public function receptionAllItem($detailID, $ref_id, $orders_id, $delivery_date, $delivery_nb, $state_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $detail = new PluginOrderOrder_Item();
        $detail->getFromDB($detailID);

        $result = $detail->queryRef(
            $_POST["plugin_order_orders_id"],
            $ref_id,
            $detail->fields["price_taxfree"],
            $detail->fields["discount"],
            PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED,
        );
        $nb = count($result);

        if ($nb !== 0) {
            foreach ($result as $row) {
                $detailID = $row['id'];
                $detail->update([
                    "id"                             => $detailID,
                    "delivery_date"                  => $delivery_date,
                    "states_id"                      => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
                    "delivery_number"                => $delivery_nb,
                    "plugin_order_deliverystates_id" => $state_id,
                ]);
            }
        }

        Session::addMessageAfterRedirect(__s("Item successfully taken delivery", "order"), true);
    }


    public function updateReceptionStatus($params)
    {
        /** @var DBmysql $DB */
        global $DB;

        $detail                 = new PluginOrderOrder_Item();
        $plugin_order_orders_id = 0;
        $ma                     = false;
        $params2                = [];

        // from MassiveAction process, we get ma object, so convert it into array
        if (is_object($params)) {
            $ma      = $params;
            $params2 = [
                'items' => $ma->getItems(),
                'POST' => $ma->getInput(),
            ];
        }

        if (isset($params2['items'][self::class])) {
            $additional_data_ite = $DB->request([
                'SELECT' => [
                    'glpi_plugin_order_orders_items.id',
                    'glpi_plugin_order_references.id AS plugin_order_references_id',
                    'glpi_plugin_order_references.itemtype',
                ],
                'FROM' => [
                    'glpi_plugin_order_orders_items',
                ],
                'LEFT JOIN' => [
                    'glpi_plugin_order_references' => [
                        'FKEY' => [
                            'glpi_plugin_order_orders_items' => 'plugin_order_references_id',
                            'glpi_plugin_order_references'   => 'id',
                        ],
                    ],
                ],
                'WHERE' => [
                    'glpi_plugin_order_orders_items.id' => array_keys($params2['items'][self::class]),
                ],
            ]);
            $additional_data = [];
            foreach ($additional_data_ite as $add_values) {
                $additional_data[$add_values['id']] = $add_values;
            }

            foreach ($params2['items'][self::class] as $key => $val) {
                if ($val < 1) {
                    continue;
                }

                $add_data = $additional_data[$key];
                if ($add_data["itemtype"] == 'SoftwareLicense') {
                    $this->receptionAllItem(
                        $key,
                        $add_data["plugin_order_references_id"],
                        $params2['POST']["plugin_order_orders_id"],
                        $params2['POST']["delivery_date"],
                        $params2['POST']["delivery_number"],
                        $params2['POST']["plugin_order_deliverystates_id"],
                    );
                    $plugin_order_orders_id = $params2['POST']["plugin_order_orders_id"];
                    if ($ma !== false) {
                        $ma->itemDone(self::class, $key, MassiveAction::ACTION_OK);
                    }
                } elseif ($detail->getFromDB($key)) {
                    if (!$plugin_order_orders_id) {
                        $plugin_order_orders_id = $detail->fields["plugin_order_orders_id"];
                    }

                    if ($detail->fields["states_id"] == PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED) {
                        $this->receptionOneItem(
                            $key,
                            $plugin_order_orders_id,
                            $params2['POST']["delivery_date"],
                            $params2['POST']["delivery_number"],
                            $params2['POST']["plugin_order_deliverystates_id"],
                        );
                        if ($ma !== false) {
                            $ma->itemDone(self::class, $key, MassiveAction::ACTION_OK);
                        }
                    } else {
                        Session::addMessageAfterRedirect(__s("Item already taken delivery", "order"), true, ERROR);
                        if ($ma !== false) {
                            $ma->itemDone(self::class, $key, MassiveAction::ACTION_KO);
                        }
                    }

                    // Automatic generate asset
                    $options = [
                        "itemtype"                   => $add_data["itemtype"],
                        "items_id"                   => $key,
                        'entities_id'                => $detail->getEntityID(),
                        "plugin_order_orders_id"     => $detail->fields["plugin_order_orders_id"],
                        "plugin_order_references_id" => $add_data["plugin_order_references_id"],
                    ];
                    $config = PluginOrderConfig::getConfig(true);
                    if ($config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK) {
                        $options['manual_generate'] = $params2['POST']['manual_generate'];
                        if ($params2['POST']['manual_generate'] == 1) {
                            $options['name']            = $params2['POST']['generated_name'];
                            $options['serial']          = $params2['POST']['generated_serial'];
                            $options['otherserial']     = $params2['POST']['generated_otherserial'];
                        }
                    }

                    self::generateAsset($options);
                }
            }

            self::updateDelivryStatus($plugin_order_orders_id);
        } else {
            Session::addMessageAfterRedirect(__s("No item selected", "order"), false, ERROR);
        }
    }


    public static function updateDelivryStatus($orders_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $config = PluginOrderConfig::getConfig();
        $order  = new PluginOrderOrder();

        $order->getFromDB($orders_id);

        $criteria = [
            'SELECT' => 'states_id',
            'FROM' => 'glpi_plugin_order_orders_items',
            'WHERE' => [
                'plugin_order_orders_id' => $orders_id,
            ],
        ];
        $result = $DB->request($criteria);
        $number = count($result);

        $delivery_status = 0;
        $is_delivered    = 1; //Except order to be totally delivered
        if ($number !== 0) {
            foreach ($result as $data) {
                if ($data["states_id"] == PluginOrderOrder::ORDER_DEVICE_DELIVRED) {
                    $delivery_status = 1;
                } else {
                    $is_delivered    = 0;
                }
            }
        }

        //Are all items delivered ?
        if ($is_delivered && !$order->isDelivered()) {
            $order->updateOrderStatus($orders_id, $config->getDeliveredState());
            //At least one item is delivered
        } elseif ($delivery_status !== 0) {
            $order->updateOrderStatus(
                $orders_id,
                $config->getPartiallyDeliveredState(),
            );
        }
    }


    public function prepareInputForUpdate($input)
    {
        if (isset($input['states_id']) && !$input['states_id']) {
            $input['delivery_date']                  = null;
            $input['delivery_number']                = '';
            $input['plugin_order_deliverystates_id'] = 0;
        }

        return $input;
    }


    public function post_updateItem($history = 1)
    {
        self::updateDelivryStatus($this->fields['plugin_order_orders_id']);
    }


    public function post_purgeItem()
    {
        self::updateDelivryStatus($this->fields['plugin_order_orders_id']);
    }


    /**
    *
    * @param $options
    *
    * @return void
    */
    public static function generateAsset($options = [])
    {
        // No asset should be generated for PluginOrderOther and PluginOrderReferenceFree items.
        if (
            array_key_exists('itemtype', $options)
            && (in_array($options['itemtype'], [PluginOrderOther::class, PluginOrderReferenceFree::class]))
        ) {
            return;
        }

        // Retrieve configuration for generate assets feature
        $config = PluginOrderConfig::getConfig();
        if (
            $config->canGenerateAsset() == PluginOrderConfig::CONFIG_YES
            || ($config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK
              && $options['manual_generate'] == 1)
        ) {
            // Automatic generate assets on delivery
            $rand = mt_rand();
            $item = [
                "name"                   => $config->getGeneratedAssetName() . $rand,
                "serial"                 => $config->getGeneratedAssetSerial() . $rand,
                "otherserial"            => $config->getGeneratedAssetOtherserial() . $rand,
                "entities_id"            => $options['entities_id'],
                "locations_id"           => '0',
                "groups_id"              => '0',
                "states_id"              => '0',
                "itemtype"               => $options["itemtype"],
                "id"                     => $options["items_id"],
                "plugin_order_orders_id" => $options["plugin_order_orders_id"],
            ];

            if (
                $config->canGenerateAsset() == PluginOrderConfig::CONFIG_ASK
                && ($options['manual_generate'] == 1)
            ) {
                $item['name']        = $options['name'] . $rand;
                $item['serial']      = $options['serial'] . $rand;
                $item['otherserial'] = $options['otherserial'] . $rand;
            }

            $options_gen = [
                "plugin_order_orders_id"     => $options["plugin_order_orders_id"],
                "plugin_order_references_id" => $options["plugin_order_references_id"],
                "id"                         => [$item],
                'itemtype'                   => $options['itemtype'],
            ];

            if ($config->canGenerateTicket()) {
                $options_gen["generate_ticket"] = [
                    "entities_id"        => $options['entities_id'],
                    "tickettemplates_id" => $config->fields['tickettemplates_id_delivery'],
                ];
            }

            $link = new PluginOrderLink();
            $link->generateNewItem($options_gen);
        }
    }


    public static function countForOrder(PluginOrderOrder $item)
    {
        return countElementsInTable(
            'glpi_plugin_order_orders_items',
            ['plugin_order_orders_id' => $item->getID()],
        );
    }


    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            $item instanceof PluginOrderOrder
            && PluginOrderOrder::canView()
            && $item->getState() > PluginOrderOrderState::WAITING_FOR_APPROVAL
        ) {
            return self::createTabEntry(
                __("Item delivered", "order"),
                self::countForOrder($item),
                null,
                self::getIcon(),
            );
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof PluginOrderOrder) {
            $reception = new self();
            $reception->showOrderReception($item->getID());
        }

        return true;
    }


    public function rawSearchOptions()
    {
        return [[
            'id'            => '2',
            'table'         => static::getTable(),
            'field'         => 'delivery_number',
            'name'          => __s('Delivery form'),
            'autocomplete'  => true,
        ]];
    }
}
